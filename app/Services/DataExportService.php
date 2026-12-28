<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\AcademicSession;
use App\Models\Attendance;
use App\Models\Document;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\FeeCategory;
use App\Models\FeeStructure;
use App\Models\Guardian;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ReportCard;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolInfo;
use App\Models\Student;
use App\Models\StudentPromotion;
use App\Models\Stream;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\TimetableEntry;
use App\Models\SchoolLevel;
use App\Models\User;
use App\Support\LevelModule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Mandate Section 25: "a sensible mechanism/process for authorized data
 * export and handover." A school's data is its own — this never
 * disappears on suspension, and this service is the mechanism by which an
 * admin (or Nexora, acting on the school's behalf and with their
 * agreement, through the provider boundary) can get it out at any time,
 * including while suspended (EnforceServiceStatus allows read access,
 * including this, in the Suspended state — only Archived blocks it, and
 * even then the underlying data is never deleted by reaching that state).
 *
 * Scope (level-module architecture): a module administrator's export
 * contains ONLY that module's records — learners, teachers, classes,
 * fees, guardians linked to its learners, its users and its settings.
 * Scoping is explicit in every query below (never left to the
 * authenticated global scope), legacy unassigned (null-level) rows are
 * not guessed into a module export, and other modules' administrators,
 * users and level_{code}_* settings are excluded. Only the provider
 * handover path (no module administrator involved) produces an
 * installation-wide export, and only the module that owns shared
 * settings may download it (see DataExportController).
 *
 * Exports structured JSON, one file per table, plus the original
 * documents, all bundled into a single ZIP on the private disk.
 * Deliberately excludes anything that is a credential rather than a
 * school record: password hashes, provider credential hashes, public API
 * key hashes, and report-PIN values are never included — a school's
 * operational data is not the same thing as its authentication secrets.
 */
class DataExportService
{
    /**
     * @param  int|null  $levelId  module to export; defaults to the
     *                             authenticated administrator's module.
     *                             Null with no authenticated module
     *                             (provider handover/console) exports
     *                             the whole installation.
     * @return string the path (on the private `local` disk) of the
     *                 generated ZIP file
     */
    public function export(?int $levelId = null): string
    {
        $levelId ??= LevelModule::currentLevelId();
        $level = $levelId ? SchoolLevel::find($levelId) : null;
        // A level id that does not resolve must never widen the export.
        if ($levelId !== null && $level === null) {
            throw new \InvalidArgumentException('Unknown school-level module for data export.');
        }

        $exportId = now()->format('Y-m-d_His') . '_' . Str::random(6);
        $dir = "exports/{$exportId}";
        Storage::disk('local')->makeDirectory($dir);

        // Parent id sets drive relation-scoped tables explicitly, so
        // isolation does not depend on who (if anyone) is logged in.
        $studentIds = $this->columnScoped(Student::query(), $levelId)->pluck('id');
        $classIds = $this->columnScoped(SchoolClass::query(), $levelId)->pluck('id');
        $invoiceIds = $this->foreignScoped(Invoice::query(), 'student_id', $studentIds, $levelId)->pluck('id');

        // Machine-readable file/field names (students.json,
        // student_ids) are a stable export format and deliberately do
        // not change with terminology; each learner row instead carries
        // its level and the term that level uses (pupil/student).
        $levelCodes = SchoolLevel::pluck('code', 'id');
        $this->writeTable($dir, 'students', $this->columnScoped(Student::query(), $levelId)->get()->map(fn (Student $s) => [
            'id' => $s->id, 'admission_number' => $s->admission_number,
            'school_level_id' => $s->school_level_id,
            'learner_term' => LevelModule::learnerTerm($levelCodes[$s->school_level_id] ?? null),
            'first_name' => $s->first_name, 'last_name' => $s->last_name, 'middle_name' => $s->middle_name,
            'date_of_birth' => $s->date_of_birth, 'gender' => $s->gender, 'status' => $s->status,
            'class_id' => $s->class_id, 'stream_id' => $s->stream_id, 'admission_date' => $s->admission_date,
            'guardian_name' => $s->guardian_name, 'guardian_phone' => $s->guardian_phone,
            'guardian_email' => $s->guardian_email, 'address' => $s->address,
            'external_registration_number' => $s->external_registration_number,
        ]));

        $this->writeTable($dir, 'teachers', $this->columnScoped(Teacher::query(), $levelId)->get()->map(fn (Teacher $t) => [
            'id' => $t->id, 'school_level_id' => $t->school_level_id,
            'first_name' => $t->first_name, 'last_name' => $t->last_name,
            'phone' => $t->phone, 'date_joined' => $t->date_joined, 'status' => $t->status,
            'qualification' => $t->qualification, 'external_registration_number' => $t->external_registration_number,
        ]));

        // Guardians carry no level of their own: a module export holds
        // only guardians linked to that module's learners, and only
        // that module's learner ids for each guardian.
        $guardians = Guardian::query()
            ->when($levelId !== null, fn (Builder $q) => $q->whereHas('students',
                fn (Builder $s) => $s->withoutGlobalScope('level_module')->whereIn('students.id', $studentIds)))
            ->with(['students' => fn ($q) => $q->withoutGlobalScope('level_module')
                ->when($levelId !== null, fn ($s) => $s->whereIn('students.id', $studentIds))
                ->select('students.id')])
            ->get();
        $this->writeTable($dir, 'guardians', $guardians->map(fn (Guardian $g) => [
            'id' => $g->id, 'first_name' => $g->first_name, 'last_name' => $g->last_name,
            'phone' => $g->phone, 'email' => $g->email, 'address' => $g->address,
            'student_ids' => $g->students->pluck('id'),
        ]));

        // Accounts of this module only (never other modules'
        // administrators/users), and never any credential material.
        $this->writeTable($dir, 'users', User::query()
            ->when($levelId !== null, fn (Builder $q) => $q->where('school_level_id', $levelId))
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'login_id', 'role', 'school_level_id', 'is_active', 'created_at'])
            ->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email,
                'login_id' => $u->login_id, 'role' => $u->role?->value,
                'school_level_id' => $u->school_level_id, 'is_active' => (bool) $u->is_active,
                'created_at' => $u->created_at?->toIso8601String(),
            ]));

        // Shared school identity plus this module's own settings;
        // other modules' level_{code}_* keys are excluded and
        // secret-looking keys are never exported.
        $this->writeTable($dir, 'settings', SchoolInfo::query()->orderBy('key')->get()
            ->filter(function (SchoolInfo $row) use ($level) {
                if (preg_match('/password|secret|token|api_?key|credential/i', $row->key)) {
                    return false;
                }
                $keyLevel = app(SharedSettingsService::class)->levelCodeForKey($row->key);

                return $keyLevel === null || $level === null || $keyLevel === $level->code;
            })
            ->map(fn (SchoolInfo $row) => [
                'key' => $row->key, 'value' => $row->value,
                'label' => $row->label, 'group' => $row->group,
            ])->values());

        $this->writeTable($dir, 'classes', $this->columnScoped(SchoolClass::query(), $levelId)->get());
        $this->writeTable($dir, 'streams', $this->foreignScoped(Stream::query(), 'class_id', $classIds, $levelId)->get());
        $this->writeTable($dir, 'subjects', $this->columnScoped(Subject::query(), $levelId)->get());
        $this->writeTable($dir, 'academic_sessions', $this->columnScoped(AcademicSession::query(), $levelId)->get());
        $this->writeTable($dir, 'terms', $this->columnScoped(Term::query(), $levelId)->get());
        $this->writeTable($dir, 'enrollments', $this->foreignScoped(Enrollment::query(), 'student_id', $studentIds, $levelId)->get());
        $this->writeTable($dir, 'promotions', $this->foreignScoped(StudentPromotion::query(), 'student_id', $studentIds, $levelId)->get());
        $this->writeTable($dir, 'attendance', $this->foreignScoped(Attendance::query(), 'class_id', $classIds, $levelId)->get());
        $this->writeTable($dir, 'results', $this->foreignScoped(Result::query(), 'student_id', $studentIds, $levelId)->get());
        $this->writeTable($dir, 'report_cards', $this->foreignScoped(ReportCard::query(), 'student_id', $studentIds, $levelId)->get()->map(fn (ReportCard $r) => [
            'id' => $r->id, 'student_id' => $r->student_id, 'exam_session_id' => $r->exam_session_id,
            'state' => $r->state, 'content_hash' => $r->content_hash, 'published_at' => $r->published_at,
            'snapshot' => $r->snapshot,
        ]));
        $this->writeTable($dir, 'fee_categories', $this->columnScoped(FeeCategory::query(), $levelId)->get());
        $this->writeTable($dir, 'fee_structures', $this->foreignScoped(FeeStructure::query(), 'class_id', $classIds, $levelId)->get());
        $this->writeTable($dir, 'invoices', $this->foreignScoped(Invoice::query(), 'student_id', $studentIds, $levelId)->get());
        $this->writeTable($dir, 'payments', $this->foreignScoped(Payment::query(), 'invoice_id', $invoiceIds, $levelId)->get());
        $this->writeTable($dir, 'expenses', $this->columnScoped(Expense::query(), $levelId)->get());
        $this->writeTable($dir, 'announcements', $this->columnScoped(Announcement::query(), $levelId)->get());
        $this->writeTable($dir, 'timetable_entries', $this->columnScoped(TimetableEntry::query(), $levelId)->get());

        $documents = $this->columnScoped(Document::query(), $levelId)->get();
        $this->writeTable($dir, 'documents_index', $documents->map(fn (Document $d) => [
            'id' => $d->id, 'title' => $d->title, 'category' => $d->category,
            'original_filename' => $d->original_filename, 'file_path' => $d->file_path,
        ]));

        Storage::disk('local')->put("{$dir}/README.txt", implode("\n", [
            'SRMS data export',
            '',
            $level
                ? "Scope: {$level->name} module only (school_level_id {$level->id}). Records belonging to other school-level modules are not included."
                : 'Scope: whole installation (provider handover export).',
            '',
            'Learner records are in students.json (the file and field names are a',
            'stable machine-readable format). Nursery and Primary learners are',
            'pupils; Secondary learners are students. Each row in students.json',
            'carries school_level_id and learner_term for that record.',
            '',
            'Passwords, credential hashes, API keys and report PINs are never exported.',
            '',
        ]));

        $this->copyDocumentFiles($dir, $documents);

        $scope = $level ? 'level'.$level->id : 'installation';
        $zipPath = $this->zip($dir, $scope.'-'.$exportId);
        Storage::disk('local')->deleteDirectory($dir);

        return $zipPath;
    }

    /**
     * Records carrying school_level_id directly. Legacy null-level
     * rows are excluded from a module export (never guessed into a
     * module); they appear only in an installation-wide export.
     */
    private function columnScoped(Builder $query, ?int $levelId): Builder
    {
        $query->withoutGlobalScope('level_module');

        return $levelId === null
            ? $query
            : $query->where($query->getModel()->getTable().'.school_level_id', $levelId);
    }

    /** Records scoped through a parent id set (learner/class/invoice). */
    private function foreignScoped(Builder $query, string $foreignKey, $parentIds, ?int $levelId): Builder
    {
        $query->withoutGlobalScope('level_module');

        return $levelId === null
            ? $query
            : $query->whereIn($query->getModel()->getTable().'.'.$foreignKey, $parentIds);
    }

    private function writeTable(string $dir, string $name, $rows): void
    {
        Storage::disk('local')->put("{$dir}/{$name}.json", json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function copyDocumentFiles(string $dir, $documents): void
    {
        Storage::disk('local')->makeDirectory("{$dir}/files");

        foreach ($documents as $document) {
            if (! Storage::disk('local')->exists($document->file_path)) {
                continue;
            }
            $ext = pathinfo($document->file_path, PATHINFO_EXTENSION);
            Storage::disk('local')->put(
                "{$dir}/files/document_{$document->id}.{$ext}",
                Storage::disk('local')->get($document->file_path),
            );
        }
    }

    private function zip(string $dir, string $exportId): string
    {
        $sourcePath = Storage::disk('local')->path($dir);
        $zipRelativePath = "exports/srms-export-{$exportId}.zip";
        $zipAbsolutePath = Storage::disk('local')->path($zipRelativePath);

        $zip = new ZipArchive();
        $zip->open($zipAbsolutePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourcePath, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($files as $file) {
            $relativePath = substr($file->getPathname(), strlen($sourcePath) + 1);
            $zip->addFile($file->getPathname(), $relativePath);
        }

        $zip->close();

        return $zipRelativePath;
    }
}
