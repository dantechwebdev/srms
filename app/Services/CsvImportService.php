<?php

namespace App\Services;

use App\DTO\CreateStudentDTO;
use App\DTO\CreateTeacherDTO;
use App\DTO\SaveResultsDTO;
use App\Enums\Gender;
use App\Models\ExamSession;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Support\LevelModule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Bulk CSV import for students, teachers and results.
 *
 * Two-phase by design: preview() parses + validates without writing, then
 * import() re-validates the submitted rows server-side (the preview payload
 * round-trips through the browser, so it is never trusted) and writes only
 * the valid rows inside one transaction. Invalid rows are reported per row
 * (row number, field, message) and skipped — never a partial crash.
 *
 * Creation mirrors the single-record flows exactly: students go through
 * StudentService, teachers through TeacherService::createWithCredentials
 * (portal account + one-time temporary password), results through
 * ResultService::saveResults (upsert + grading + class guard).
 */
class CsvImportService
{
    public const MAX_ROWS = 2000;

    public const ENTITIES = ['students', 'teachers', 'results'];

    /** Column headers per entity, in template order. */
    public const COLUMNS = [
        'students' => [
            'first_name', 'last_name', 'middle_name', 'date_of_birth', 'gender',
            'admission_date', 'admission_number', 'school_level', 'class_name',
            'guardian_name', 'guardian_phone', 'guardian_email',
            'guardian_relationship', 'address', 'external_registration_number',
            // Secondary Phase 1: stream/arm placement (e.g. Science)
            // and subject combination codes separated by semicolons
            // (e.g. MATH;ENG;BIO). Optional for Nursery/Primary.
            'stream_name', 'subject_codes',
        ],
        'teachers' => [
            'first_name', 'last_name', 'middle_name', 'date_of_birth', 'gender',
            'date_joined', 'phone', 'email', 'qualification', 'specialization',
            'external_registration_number', 'national_id', 'address',
        ],
        'results' => [
            'admission_number', 'subject_code', 'subject_name', 'score',
            'is_absent', 'remarks',
        ],
    ];

    private const EXAMPLES = [
        'students' => ['Adaeze', 'Okafor', '', '2014-05-17', 'female', '2026-09-14', '', 'primary', 'Primary 4', 'Mrs Okafor', '08031234567', 'parent@example.com', 'Mother', '', '', '', ''],
        'teachers' => ['Chidi', 'Eze', '', '1990-03-02', 'male', '2026-09-01', '08039876543', 'chidi.eze@example.com', 'B.Ed', 'Mathematics', '', '', ''],
        'results'  => ['ADM-2026-0001', 'MATH', '', '78', 'no', ''],
    ];

    public function __construct(
        private readonly StudentService $students,
        private readonly TeacherService $teachers,
        private readonly ResultService $results,
    ) {}

    public function template(string $entity): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, self::COLUMNS[$entity]);
        fputcsv($out, self::EXAMPLES[$entity]);
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * Parse an uploaded CSV into normalized associative rows.
     *
     * @return array{rows: array<int, array<string, ?string>>, error: ?string}
     *         Row keys are 1-based data row numbers (header excluded).
     */
    public function parse(UploadedFile $file, string $entity): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            return ['rows' => [], 'error' => 'Could not read the uploaded file.'];
        }

        $header = fgetcsv($handle);
        if ($header === false || $header === [null]) {
            fclose($handle);
            return ['rows' => [], 'error' => 'The file is empty. Download the template and fill it in.'];
        }

        // Strip UTF-8 BOM (Excel) and normalize header names.
        $header = array_map(
            fn ($h) => strtolower(str_replace([' ', '-'], '_', trim(ltrim((string) $h, "\xEF\xBB\xBF")))),
            $header
        );

        $unknown = array_diff($header, self::COLUMNS[$entity]);
        if ($unknown !== []) {
            fclose($handle);
            return ['rows' => [], 'error' => 'Unknown column(s): ' . implode(', ', $unknown)
                . '. Expected columns: ' . implode(', ', self::COLUMNS[$entity]) . '.'];
        }

        $rows = [];
        $line = 1;
        while (($record = fgetcsv($handle)) !== false) {
            $line++;
            if ($record === [null] || array_filter($record, fn ($v) => trim((string) $v) !== '') === []) {
                continue; // blank line
            }
            if (count($rows) >= self::MAX_ROWS) {
                fclose($handle);
                return ['rows' => [], 'error' => 'Too many rows: the limit is ' . self::MAX_ROWS . ' rows per import. Split the file and import in batches.'];
            }
            $row = [];
            foreach ($header as $i => $column) {
                $value = isset($record[$i]) ? trim((string) $record[$i]) : '';
                $row[$column] = $value === '' ? null : $value;
            }
            // Fill any template columns the file omitted.
            foreach (self::COLUMNS[$entity] as $column) {
                $row[$column] ??= null;
            }
            $rows[$line - 1] = $row; // data row number, header excluded
        }
        fclose($handle);

        if ($rows === []) {
            return ['rows' => [], 'error' => 'No data rows found below the header.'];
        }

        return ['rows' => $rows, 'error' => null];
    }

    /**
     * Validate rows without writing.
     *
     * @param  array<int, array<string, ?string>>  $rows  keyed by data row number
     * @return array{valid: array<int, array>, errors: array<int, array{row:int, field:string, message:string}>}
     */
    public function validate(string $entity, array $rows, ?int $examSessionId = null): array
    {
        return match ($entity) {
            'students' => $this->validateStudents($rows),
            'teachers' => $this->validateTeachers($rows),
            'results'  => $this->validateResults($rows, $examSessionId),
        };
    }

    /**
     * Re-validate, then import valid rows in one transaction.
     *
     * @return array{imported:int, skipped:int, errors:array, credentials:array}
     */
    public function import(string $entity, array $rows, ?int $examSessionId, int $enteredBy): array
    {
        ['valid' => $valid, 'errors' => $errors] = $this->validate($entity, $rows, $examSessionId);

        $credentials = [];
        DB::transaction(function () use ($entity, $valid, $examSessionId, $enteredBy, &$credentials) {
            match ($entity) {
                'students' => $this->importStudents($valid),
                'teachers' => $credentials = $this->importTeachers($valid),
                'results'  => $this->importResults($valid, $examSessionId, $enteredBy),
            };
        });

        $errorRows = collect($errors)->pluck('row')->unique()->count();

        return [
            'imported'    => count($valid),
            'skipped'     => $errorRows,
            'errors'      => $errors,
            'credentials' => $credentials,
        ];
    }

    // ── Students ─────────────────────────────────────────────────────────

    private function validateStudents(array $rows): array
    {
        $valid = [];
        $errors = [];
        $seenAdmission = [];
        $seenExternal = [];
        $placementCounts = [];

        $actorLevelId = LevelModule::currentLevelId();
        $levels = SchoolLevel::where('is_active', true)->get()
            ->flatMap(fn ($l) => [strtolower($l->code) => $l, strtolower($l->name) => $l]);
        $classes = SchoolClass::active()->get()
            ->groupBy(fn ($c) => strtolower($c->name));

        foreach ($rows as $rowNo => $row) {
            $row = $this->normalizeCommon($row);
            $rowErrors = [];

            $validator = Validator::make($row, [
                'first_name'            => ['required', 'string', 'max:100'],
                'last_name'             => ['required', 'string', 'max:100'],
                'middle_name'           => ['nullable', 'string', 'max:100'],
                'date_of_birth'         => ['required', 'date', 'before:today'],
                'gender'                => ['required', Rule::enum(Gender::class)],
                'admission_date'        => ['nullable', 'date'],
                'admission_number'      => ['nullable', 'string', 'max:50'],
                'guardian_name'         => ['required', 'string', 'max:200'],
                'guardian_phone'        => ['required', 'string', 'max:20'],
                'guardian_email'        => ['nullable', 'email', 'max:255'],
                'guardian_relationship' => ['required', 'string', 'max:50'],
                'address'               => ['nullable', 'string', 'max:500'],
                'external_registration_number' => ['nullable', 'string', 'max:50'],
            ]);
            foreach ($validator->errors()->messages() as $field => $messages) {
                foreach ($messages as $message) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => $field, 'message' => $message];
                }
            }

            // Class lookup by name (must be unambiguous).
            $class = null;
            if (! empty($row['class_name'])) {
                $matches = $classes->get(strtolower($row['class_name']));
                if ($matches === null) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'class_name', 'message' => "Class '{$row['class_name']}' was not found. Create it first or check the spelling."];
                } elseif ($matches->count() > 1) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'class_name', 'message' => "Class name '{$row['class_name']}' matches {$matches->count()} classes. Rename classes so names are unique before importing."];
                } else {
                    $class = $matches->first();
                }
            }

            // Level: explicit column wins; otherwise derive from the class.
            $level = null;
            if (! empty($row['school_level'])) {
                $level = $levels->get(strtolower($row['school_level']));
                if ($level === null) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'school_level', 'message' => "School level '{$row['school_level']}' is not an active level. Use one of: "
                        . SchoolLevel::where('is_active', true)->pluck('code')->implode(', ') . '.'];
                }
            } elseif ($class?->school_level_id) {
                $level = SchoolLevel::find($class->school_level_id);
            }
            if ($level === null && empty($row['school_level']) && $actorLevelId) {
                // Imports happen inside one module: omitted level means
                // the importing administrator's own module.
                $level = SchoolLevel::find($actorLevelId);
            }
            if ($level === null && empty($row['school_level'])) {
                $rowErrors[] = ['row' => $rowNo, 'field' => 'school_level', 'message' => 'Provide school_level (e.g. primary) or a class_name belonging to a level.'];
            }
            if ($actorLevelId && $level && (int) $level->id !== $actorLevelId) {
                $rowErrors[] = ['row' => $rowNo, 'field' => 'school_level', 'message' => 'This import belongs to another school-level module. Each administrator imports only into their own module.'];
            }
            if ($level && $class?->school_level_id && (int) $class->school_level_id !== (int) $level->id) {
                $rowErrors[] = ['row' => $rowNo, 'field' => 'class_name', 'message' => "Class '{$class->name}' does not belong to level '{$level->name}'."];
            }

            // Stream/arm placement, scoped to the chosen class.
            $stream = null;
            if (! empty($row['stream_name'])) {
                if (! $class) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'stream_name', 'message' => 'Provide class_name before stream_name.'];
                } else {
                    $stream = \App\Models\Stream::withoutGlobalScope('level_module')
                        ->where('class_id', $class->id)->where('is_active', true)
                        ->whereRaw('LOWER(name) = ?', [strtolower($row['stream_name'])])
                        ->first();
                    if (! $stream) {
                        $rowErrors[] = ['row' => $rowNo, 'field' => 'stream_name', 'message' => "Stream '{$row['stream_name']}' was not found in {$class->name}. Create it first or check the spelling."];
                    }
                }
            }

            // Capacity: existing active students + rows already accepted
            // from this file, against class (session override) and
            // stream capacity. Over-capacity rows are reported, never
            // silently overcrowded.
            if ($class && $level && $rowErrors === []) {
                $classKey = 'class:'.$class->id;
                if (! isset($placementCounts[$classKey])) {
                    $session = \App\Models\AcademicSession::withoutGlobalScope('level_module')
                        ->where('school_level_id', $level->id)->where('is_current', true)->first();
                    $availability = $session ? DB::table('class_session_availability')
                        ->where('class_id', $class->id)
                        ->where('academic_session_id', $session->id)->first() : null;
                    $placementCounts[$classKey] = [
                        'count' => Student::withoutGlobalScope('level_module')
                            ->where('class_id', $class->id)->where('status', 'active')->count(),
                        'capacity' => $availability->capacity ?? $class->capacity,
                        'available' => ! $availability || (bool) $availability->is_available,
                    ];
                }
                if (! $placementCounts[$classKey]['available']) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'class_name', 'message' => "{$class->name} is not available in the current session."];
                } elseif ($placementCounts[$classKey]['capacity']
                    && $placementCounts[$classKey]['count'] + 1 > $placementCounts[$classKey]['capacity']) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'class_name', 'message' => "{$class->name} is at capacity ({$placementCounts[$classKey]['capacity']})."];
                }
                if ($stream && $stream->capacity) {
                    $streamKey = 'stream:'.$stream->id;
                    $placementCounts[$streamKey] ??= [
                        'count' => Student::withoutGlobalScope('level_module')
                            ->where('stream_id', $stream->id)->where('status', 'active')->count(),
                        'capacity' => $stream->capacity, 'available' => true,
                    ];
                    if ($placementCounts[$streamKey]['count'] + 1 > $stream->capacity) {
                        $rowErrors[] = ['row' => $rowNo, 'field' => 'stream_name', 'message' => "{$class->name} {$stream->name} is at capacity ({$stream->capacity})."];
                    }
                }
            }

            // Subject combination codes (Secondary only): each code must
            // resolve in this module/section and be offered to the
            // student's class/stream.
            $subjectIds = [];
            if (! empty($row['subject_codes'])) {
                if (! $level || $level->code !== SchoolLevel::SECONDARY) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'subject_codes', 'message' => 'Subject combinations apply to Secondary students only.'];
                } elseif (! $class) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'subject_codes', 'message' => 'Provide class_name before subject_codes.'];
                } else {
                    $codes = array_values(array_filter(array_map(
                        fn ($c) => strtoupper(trim($c)),
                        preg_split('/[;|]/', $row['subject_codes']))));
                    $offered = collect(app(SecondaryFoundationService::class)
                        ->offeredSubjects($class, $stream?->id))
                        ->where('is_offered', true)->keyBy(fn ($o) => strtoupper($o['code']));
                    foreach ($codes as $code) {
                        if (! $offered->has($code)) {
                            $rowErrors[] = ['row' => $rowNo, 'field' => 'subject_codes', 'message' => "Subject code '{$code}' is not offered to {$class->name}".($stream ? " {$stream->name}" : '').'.'];
                        } else {
                            $subjectIds[] = (int) $offered[$code]['subject_id'];
                        }
                    }
                    $compulsoryCodes = $offered->where('requirement', 'compulsory')
                        ->map(fn ($o) => strtoupper($o['code']))->all();
                    $missing = array_diff($compulsoryCodes, $codes);
                    if ($missing !== []) {
                        $rowErrors[] = ['row' => $rowNo, 'field' => 'subject_codes', 'message' => 'Compulsory subject code(s) missing: '.implode(', ', $missing).'.'];
                    }
                }
            }

            // Duplicates: in-file and against existing records.
            if (! empty($row['admission_number'])) {
                if (isset($seenAdmission[$row['admission_number']])) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'admission_number', 'message' => "Admission number '{$row['admission_number']}' appears more than once in this file."];
                } elseif (Student::withoutGlobalScope('level_module')->withTrashed()->where('admission_number', $row['admission_number'])->exists()) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'admission_number', 'message' => "Admission number '{$row['admission_number']}' already belongs to an existing ".LevelModule::currentLearnerTerm()."."];
                }
                $seenAdmission[$row['admission_number']] = true;
            }
            if (! empty($row['external_registration_number'])) {
                if (isset($seenExternal[$row['external_registration_number']])) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'external_registration_number', 'message' => "External registration number '{$row['external_registration_number']}' appears more than once in this file."];
                } elseif (Student::withoutGlobalScope('level_module')->where('external_registration_number', $row['external_registration_number'])->exists()) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'external_registration_number', 'message' => "External registration number '{$row['external_registration_number']}' already belongs to an existing ".LevelModule::currentLearnerTerm()."."];
                }
                $seenExternal[$row['external_registration_number']] = true;
            }

            if ($rowErrors !== []) {
                array_push($errors, ...$rowErrors);
                continue;
            }

            $row['_school_level_id'] = $level->id;
            $row['_class_id'] = $class?->id;
            $row['_stream_id'] = $stream?->id;
            $row['_subject_ids'] = $subjectIds;
            if ($class) {
                $placementCounts['class:'.$class->id]['count'] =
                    ($placementCounts['class:'.$class->id]['count'] ?? 0) + 1;
            }
            if ($stream) {
                $placementCounts['stream:'.$stream->id]['count'] =
                    ($placementCounts['stream:'.$stream->id]['count'] ?? 0) + 1;
            }
            $valid[$rowNo] = $row;
        }

        return ['valid' => $valid, 'errors' => $errors];
    }

    private function importStudents(array $valid): void
    {
        foreach ($valid as $row) {
            // Placement goes through creation so session enrollment
            // history (class + stream) is written from day one.
            $student = $this->students->create(new CreateStudentDTO(
                firstName: $row['first_name'],
                lastName: $row['last_name'],
                middleName: $row['middle_name'],
                dateOfBirth: Carbon::parse($row['date_of_birth']),
                gender: Gender::from($row['gender']),
                admissionDate: Carbon::parse($row['admission_date'] ?? now()->toDateString()),
                schoolLevelId: (int) $row['_school_level_id'],
                guardianName: $row['guardian_name'],
                guardianPhone: $row['guardian_phone'],
                guardianEmail: $row['guardian_email'],
                guardianRelationship: $row['guardian_relationship'],
                address: $row['address'],
                externalRegistrationNumber: $row['external_registration_number'],
                birthCertificateNumber: null,
                profile: [
                    'class_id' => $row['_class_id'] ?? null,
                    'stream_id' => $row['_stream_id'] ?? null,
                ],
            ));

            // A school-supplied admission number replaces the generated
            // one (uniqueness already validated; sequence never reused).
            if (! empty($row['admission_number'])) {
                $student->update(['admission_number' => $row['admission_number']]);
            }

            $level = SchoolLevel::find($row['_school_level_id']);
            if ($level?->code === SchoolLevel::SECONDARY) {
                $secondary = app(SecondaryFoundationService::class);
                $secondary->linkGuardian($student, $row);
                if (! empty($row['_subject_ids'])) {
                    $actor = auth()->user();
                    if ($actor) {
                        $secondary->setStudentSubjects(
                            $level, $actor, $student->refresh(),
                            $row['_subject_ids'], reason: 'CSV import');
                    }
                }
            }
        }
    }

    // ── Teachers ─────────────────────────────────────────────────────────

    private function validateTeachers(array $rows): array
    {
        $valid = [];
        $errors = [];
        $seenEmail = [];
        $seenExternal = [];

        foreach ($rows as $rowNo => $row) {
            $row = $this->normalizeCommon($row);
            if (! empty($row['email'])) {
                $row['email'] = strtolower($row['email']);
            }
            $rowErrors = [];

            // Mirrors CreateTeacherRequest (password is generated by
            // TeacherService, exactly as in the single-add flow).
            $validator = Validator::make($row, [
                'first_name'     => ['required', 'string', 'max:100'],
                'last_name'      => ['required', 'string', 'max:100'],
                'middle_name'    => ['nullable', 'string', 'max:100'],
                'date_of_birth'  => ['required', 'date', 'before:today'],
                'gender'         => ['required', Rule::enum(Gender::class)],
                'date_joined'    => ['nullable', 'date'],
                'phone'          => ['required', 'string', 'max:20'],
                'email'          => ['required', 'email', 'max:255'],
                'qualification'  => ['nullable', 'string', 'max:200'],
                'specialization' => ['nullable', 'string', 'max:200'],
                'external_registration_number' => ['nullable', 'string', 'max:50'],
                'national_id'    => ['nullable', 'string', 'max:20'],
                'address'        => ['nullable', 'string', 'max:500'],
            ]);
            foreach ($validator->errors()->messages() as $field => $messages) {
                foreach ($messages as $message) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => $field, 'message' => $message];
                }
            }

            if (! empty($row['email'])) {
                if (isset($seenEmail[$row['email']])) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'email', 'message' => "Email '{$row['email']}' appears more than once in this file."];
                } elseif (Teacher::withoutGlobalScope('level_module')->where('email', $row['email'])->exists() || User::where('email', $row['email'])->exists()) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'email', 'message' => "Email '{$row['email']}' already belongs to an existing teacher or user."];
                }
                $seenEmail[$row['email']] = true;
            }
            if (! empty($row['external_registration_number'])) {
                if (isset($seenExternal[$row['external_registration_number']])) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'external_registration_number', 'message' => "External registration number '{$row['external_registration_number']}' appears more than once in this file."];
                } elseif (Teacher::withoutGlobalScope('level_module')->where('external_registration_number', $row['external_registration_number'])->exists()) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'external_registration_number', 'message' => "External registration number '{$row['external_registration_number']}' already belongs to an existing teacher."];
                }
                $seenExternal[$row['external_registration_number']] = true;
            }

            if ($rowErrors !== []) {
                array_push($errors, ...$rowErrors);
                continue;
            }
            $valid[$rowNo] = $row;
        }

        return ['valid' => $valid, 'errors' => $errors];
    }

    /** @return array<int, array{name:string, login_id:string, temporary_password:string}> */
    private function importTeachers(array $valid): array
    {
        $credentials = [];
        foreach ($valid as $row) {
            $result = $this->teachers->createWithCredentials(new CreateTeacherDTO(
                firstName: $row['first_name'],
                lastName: $row['last_name'],
                middleName: $row['middle_name'],
                dateOfBirth: Carbon::parse($row['date_of_birth']),
                gender: Gender::from($row['gender']),
                dateJoined: Carbon::parse($row['date_joined'] ?? now()->toDateString()),
                phone: $row['phone'],
                qualification: $row['qualification'],
                specialization: $row['specialization'],
                externalRegistrationNumber: $row['external_registration_number'],
                nationalId: $row['national_id'],
                address: $row['address'],
                email: $row['email'],
                password: null,
            ));
            $credentials[] = [
                'name'               => trim(preg_replace('/\s+/', ' ', $result->teacher->full_name)),
                'login_id'           => $result->loginId,
                'temporary_password' => $result->temporaryPassword,
            ];
        }

        return $credentials;
    }

    // ── Results ──────────────────────────────────────────────────────────

    private function validateResults(array $rows, ?int $examSessionId): array
    {
        $valid = [];
        $errors = [];

        $session = $examSessionId ? ExamSession::find($examSessionId) : null;
        if ($session === null) {
            return ['valid' => [], 'errors' => [[
                'row' => 0, 'field' => 'exam_session_id',
                'message' => 'Choose an exam session before importing results.',
            ]]];
        }
        if ($session->is_published) {
            return ['valid' => [], 'errors' => [[
                'row' => 0, 'field' => 'exam_session_id',
                'message' => "Exam session '{$session->name}' is published and can no longer be edited. Unpublish it first if this import is a correction.",
            ]]];
        }

        $students = Student::active()
            ->where('class_id', $session->class_id)
            ->get()
            ->keyBy(fn ($s) => strtolower($s->admission_number));
        $allStudents = Student::active()->get()
            ->keyBy(fn ($s) => strtolower($s->admission_number));
        $subjectsByCode = Subject::where('is_active', true)->get()
            ->filter(fn ($s) => $s->code)
            ->keyBy(fn ($s) => strtolower($s->code));
        $subjectsByName = Subject::where('is_active', true)->get()
            ->keyBy(fn ($s) => strtolower($s->name));

        $seen = [];
        foreach ($rows as $rowNo => $row) {
            $rowErrors = [];

            $student = ! empty($row['admission_number'])
                ? $students->get(strtolower($row['admission_number']))
                : null;
            if (empty($row['admission_number'])) {
                $rowErrors[] = ['row' => $rowNo, 'field' => 'admission_number', 'message' => 'Admission number is required.'];
            } elseif ($student === null) {
                $elsewhere = $allStudents->get(strtolower($row['admission_number']));
                $rowErrors[] = ['row' => $rowNo, 'field' => 'admission_number', 'message' => $elsewhere
                    ? LevelModule::learnerTermForStudent($elsewhere, capitalize: true)." '{$row['admission_number']}' is not in {$session->class?->name}, the class for this exam session."
                    : "No active ".LevelModule::currentLearnerTerm()." with admission number '{$row['admission_number']}'."];
            }

            $subject = null;
            if (! empty($row['subject_code'])) {
                $subject = $subjectsByCode->get(strtolower($row['subject_code']));
                if ($subject === null) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'subject_code', 'message' => "Subject code '{$row['subject_code']}' was not found."];
                }
            } elseif (! empty($row['subject_name'])) {
                $subject = $subjectsByName->get(strtolower($row['subject_name']));
                if ($subject === null) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'subject_name', 'message' => "Subject '{$row['subject_name']}' was not found."];
                }
            } else {
                $rowErrors[] = ['row' => $rowNo, 'field' => 'subject_code', 'message' => 'Provide subject_code or subject_name.'];
            }

            $isAbsent = in_array(strtolower((string) ($row['is_absent'] ?? '')), ['1', 'yes', 'y', 'true', 'absent'], true);
            $score = null;
            if (! $isAbsent) {
                if ($row['score'] === null || $row['score'] === '') {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'score', 'message' => 'Score is required unless is_absent is yes.'];
                } elseif (! is_numeric($row['score'])) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'score', 'message' => "Score '{$row['score']}' is not a number."];
                } else {
                    $score = (float) $row['score'];
                    $max = $subject?->max_mark ?? 100;
                    if ($score < 0 || $score > $max) {
                        $rowErrors[] = ['row' => $rowNo, 'field' => 'score', 'message' => "Score {$score} is outside 0–{$max} for this subject."];
                    }
                }
            }

            if ($student && $subject) {
                $key = "{$student->id}:{$subject->id}";
                if (isset($seen[$key])) {
                    $rowErrors[] = ['row' => $rowNo, 'field' => 'subject_code', 'message' => 'This '.LevelModule::learnerTermForStudent($student).' already has a row for this subject in the file; the later row was skipped.'];
                }
                $seen[$key] = true;
            }

            if ($rowErrors !== []) {
                array_push($errors, ...$rowErrors);
                continue;
            }

            $row['_student_id'] = $student->id;
            $row['_subject_id'] = $subject->id;
            $row['_score'] = $score;
            $row['_is_absent'] = $isAbsent;
            $valid[$rowNo] = $row;
        }

        return ['valid' => $valid, 'errors' => $errors];
    }

    private function importResults(array $valid, ?int $examSessionId, int $enteredBy): void
    {
        $session = ExamSession::findOrFail($examSessionId);

        // Group by subject and reuse the exact entry-sheet upsert path
        // (grading, remarks, class guard, published guard).
        foreach (collect($valid)->groupBy('_subject_id') as $subjectId => $rows) {
            $entries = [];
            foreach ($rows as $row) {
                $entries[(int) $row['_student_id']] = [
                    'score'     => $row['_score'],
                    'is_absent' => (bool) $row['_is_absent'],
                    'remarks'   => $row['remarks'] ?? null,
                ];
            }
            $this->results->saveResults(new SaveResultsDTO(
                examSessionId: $session->id,
                classId: (int) $session->class_id,
                streamId: null,
                subjectId: (int) $subjectId,
                enteredBy: $enteredBy,
                entries: $entries,
            ));
        }
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    /** Normalize gender spellings and d/m/Y dates schools commonly type. */
    private function normalizeCommon(array $row): array
    {
        if (! empty($row['gender'])) {
            $row['gender'] = match (strtolower($row['gender'])) {
                'm', 'male', 'boy'   => 'male',
                'f', 'female', 'girl' => 'female',
                'other'              => 'other',
                default              => strtolower($row['gender']),
            };
        }
        foreach (['date_of_birth', 'admission_date', 'date_joined'] as $field) {
            if (! empty($row[$field]) && preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $row[$field], $m)) {
                $row[$field] = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            }
        }

        return $row;
    }
}
