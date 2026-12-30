<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\BehaviourCategory;
use App\Models\BehaviourRating;
use App\Models\BehaviourRatingOption;
use App\Models\ExamSession;
use App\Models\GeneralRemark;
use App\Models\RemarkSuggestion;
use App\Models\ReportCardPreparation;
use App\Models\Result;
use App\Models\ResultSubmission;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\SubjectRemark;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Class Reporting Workspace engine (Stage 1): distinct subject remarks,
 * general remarks, behavioural/psychomotor ratings, and per-student /
 * per-class completeness across subject submissions, scores, remarks,
 * attendance and behavioural ratings.
 *
 * Authorization is object-level on every operation (TeacherAccessService):
 * subject remarks belong to the allocated subject teacher (Nursery/Primary:
 * the class teacher for configured subjects); general remarks and
 * behavioural ratings belong to the class teacher of the placement.
 * Neither role lends the other authority.
 */
class ClassReportingService
{
    public function __construct(
        private readonly TeacherAccessService $access,
        private readonly TeacherOpsService $ops,
    ) {}

    // ── Config (admin-set, per module) ──────────────────────────────────

    public function suggestions(int $levelId, string $kind, ?int $subjectId = null): array
    {
        if (! Schema::hasTable('remark_suggestions')) {
            return [];
        }

        return RemarkSuggestion::withoutGlobalScope('level_module')
            ->where('school_level_id', $levelId)->where('kind', $kind)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('subject_id')
                ->when($subjectId, fn ($w) => $w->orWhere('subject_id', $subjectId)))
            ->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'text', 'subject_id'])->all();
    }

    public function categories(int $levelId): array
    {
        if (! Schema::hasTable('behaviour_categories')) {
            return [];
        }

        return BehaviourCategory::withoutGlobalScope('level_module')
            ->where('school_level_id', $levelId)->where('is_active', true)
            ->orderBy('domain')->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'domain', 'name'])->all();
    }

    public function ratingOptions(int $levelId): array
    {
        if (! Schema::hasTable('behaviour_rating_options')) {
            return [];
        }

        return BehaviourRatingOption::withoutGlobalScope('level_module')
            ->where('school_level_id', $levelId)->where('is_active', true)
            ->orderBy('domain')->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'domain', 'label', 'value'])->all();
    }

    /** Admin creates/updates one config row inside their own module only. */
    public function saveConfig(User $admin, string $type, array $data): object
    {
        abort_unless($admin->role === UserRole::LevelAdmin && $admin->school_level_id,
            403, 'Only the module administrator configures reporting.');
        $levelId = (int) $admin->school_level_id;
        $model = match ($type) {
            'suggestion' => RemarkSuggestion::class,
            'category' => BehaviourCategory::class,
            'option' => BehaviourRatingOption::class,
            default => abort(422, 'Unknown reporting configuration type.'),
        };
        $row = ! empty($data['id'])
            ? $model::withoutGlobalScope('level_module')
                ->where('school_level_id', $levelId)->findOrFail($data['id'])
            : new $model(['school_level_id' => $levelId]);
        $row->fill(array_intersect_key($data, array_flip(
            ['kind', 'subject_id', 'text', 'domain', 'name', 'label', 'value', 'sort_order', 'is_active'])));
        $row->school_level_id = $levelId;
        $row->save();

        return $row;
    }

    // ── Remarks & ratings ───────────────────────────────────────────────

    /** @param array<int,string|null> $remarks student_id => body */
    public function saveSubjectRemarks(User $user, ExamSession $session, int $subjectId, ?int $streamId, array $remarks): int
    {
        abort_unless($this->access->canEnterResults($user, $session, $subjectId, $streamId),
            403, 'You may only write subject remarks for subjects you are assigned to teach.');
        $this->ops->assertTeacherCanEditResults($user, $session->id, $subjectId, $streamId);
        $teacher = $this->access->teacherFor($user);
        $levelId = $session->class?->school_level_id;
        $rosterIds = app(SubjectRosterService::class)->expectedStudentIds(
            (int) $session->class_id, $streamId, $subjectId,
            $session->academic_session_id ? (int) $session->academic_session_id : null);
        $saved = 0;
        foreach ($remarks as $studentId => $body) {
            $studentId = (int) $studentId;
            abort_unless(in_array($studentId, $rosterIds, true), 422,
                'Subject remarks are for students in this subject placement only.');
            if (! filled($body)) {
                SubjectRemark::withoutGlobalScope('level_module')
                    ->where('exam_session_id', $session->id)
                    ->where('student_id', $studentId)->where('subject_id', $subjectId)
                    ->delete();
                continue;
            }
            $row = SubjectRemark::withoutGlobalScope('level_module')->firstOrNew([
                'exam_session_id' => $session->id, 'student_id' => $studentId,
                'subject_id' => $subjectId,
            ]);
            $row->fill([
                'school_level_id' => $levelId,
                'academic_session_id' => $session->academic_session_id,
                'term_id' => $session->term_id,
                'class_id' => $session->class_id, 'stream_id' => $streamId,
                'teacher_id' => $teacher?->id, 'body' => trim($body),
                'status' => 'draft',
                'version' => $row->exists ? $row->version + 1 : 1,
            ])->save();
            // Keep the gradebook remark column in sync (existing renderer).
            Result::withoutGlobalScope('level_module')
                ->where('exam_session_id', $session->id)
                ->where('student_id', $studentId)->where('subject_id', $subjectId)
                ->update(['remarks' => trim($body)]);
            $saved++;
        }

        return $saved;
    }

    /** @param array<int,string|null> $remarks student_id => body */
    public function saveGeneralRemarks(User $user, ExamSession $session, int $classId, ?int $streamId, array $remarks): int
    {
        $this->assertClassTeacher($user, $classId, $streamId);
        abort_unless((int) $session->class_id === $classId, 422, 'This exam session does not belong to that class.');
        $this->assertReportingOpen($session, $classId, $streamId);
        $teacher = $this->access->teacherFor($user);
        $levelId = SchoolClass::withoutGlobalScope('level_module')->whereKey($classId)->value('school_level_id');
        $rosterIds = $this->rosterIds($classId, $streamId);
        $saved = 0;
        foreach ($remarks as $studentId => $body) {
            $studentId = (int) $studentId;
            abort_unless(in_array($studentId, $rosterIds, true), 422,
                'General remarks are for students in your class placement only.');
            if (! filled($body)) {
                GeneralRemark::withoutGlobalScope('level_module')
                    ->where('exam_session_id', $session->id)
                    ->where('student_id', $studentId)->delete();
                continue;
            }
            $row = GeneralRemark::withoutGlobalScope('level_module')->firstOrNew([
                'exam_session_id' => $session->id, 'student_id' => $studentId,
            ]);
            $row->fill([
                'school_level_id' => $levelId,
                'academic_session_id' => $session->academic_session_id,
                'term_id' => $session->term_id,
                'class_id' => $classId, 'stream_id' => $streamId,
                'teacher_id' => $teacher?->id, 'body' => trim($body),
                'status' => 'draft',
                'version' => $row->exists ? $row->version + 1 : 1,
            ])->save();
            $saved++;
        }
        $this->syncLegacyPrep($session, $classId, $streamId);

        return $saved;
    }

    /** @param array<int,array<int,string|null>> $ratings student_id => category_id => rating */
    public function saveBehaviourRatings(User $user, ExamSession $session, int $classId, ?int $streamId, array $ratings): int
    {
        $this->assertClassTeacher($user, $classId, $streamId);
        abort_unless((int) $session->class_id === $classId, 422, 'This exam session does not belong to that class.');
        $this->assertReportingOpen($session, $classId, $streamId);
        $teacher = $this->access->teacherFor($user);
        $levelId = (int) SchoolClass::withoutGlobalScope('level_module')->whereKey($classId)->value('school_level_id');
        $categories = collect($this->categories($levelId))->keyBy('id');
        $options = collect($this->ratingOptions($levelId));
        $rosterIds = $this->rosterIds($classId, $streamId);
        $saved = 0;
        foreach ($ratings as $studentId => $byCategory) {
            $studentId = (int) $studentId;
            abort_unless(in_array($studentId, $rosterIds, true), 422,
                'Behavioural ratings are for students in your class placement only.');
            foreach ((array) $byCategory as $categoryId => $rating) {
                $category = $categories->get((int) $categoryId);
                abort_unless($category, 422, 'Choose a behavioural category configured for your module.');
                if (! filled($rating)) {
                    BehaviourRating::withoutGlobalScope('level_module')
                        ->where('exam_session_id', $session->id)
                        ->where('student_id', $studentId)
                        ->where('behaviour_category_id', $category->id)->delete();
                    continue;
                }
                $valid = $options->where('domain', $category->domain)
                    ->pluck('value')->contains($rating);
                abort_unless($valid, 422, "Rating '{$rating}' is not on the configured {$category->domain} scale.");
                $row = BehaviourRating::withoutGlobalScope('level_module')->firstOrNew([
                    'exam_session_id' => $session->id, 'student_id' => $studentId,
                    'behaviour_category_id' => $category->id,
                ]);
                $row->fill([
                    'school_level_id' => $levelId, 'class_id' => $classId,
                    'stream_id' => $streamId, 'teacher_id' => $teacher?->id,
                    'rating' => $rating, 'status' => 'draft',
                    'version' => $row->exists ? $row->version + 1 : 1,
                ])->save();
                $saved++;
            }
        }
        $this->syncLegacyPrep($session, $classId, $streamId);

        return $saved;
    }

    // ── Completeness ────────────────────────────────────────────────────

    /**
     * Per-student and per-class reporting completeness with named blockers.
     * Mandatory gates are module settings (default on); behavioural is
     * mandatory only when categories are configured for the module.
     */
    public function completeness(ExamSession $session, int $classId, ?int $streamId = null): array
    {
        $class = SchoolClass::withoutGlobalScope('level_module')->findOrFail($classId);
        $levelId = (int) $class->school_level_id;
        $settings = app(SettingsService::class);
        $require = fn (string $key) => (string) $settings->get($key, '1', $levelId ?: null) !== '0';

        $students = Student::withoutGlobalScope('level_module')->active()
            ->where('class_id', $classId)
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId))
            ->orderBy('last_name')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'admission_number', 'stream_id']);

        $roster = app(SubjectRosterService::class);
        $isSecondary = $roster->isSecondaryClass($classId);
        $subjectsFor = function (?int $studentStream) use ($roster, $isSecondary, $classId) {
            if ($isSecondary) {
                return collect($roster->curriculum($classId, $studentStream))
                    ->where('is_offered', true)
                    ->map(fn ($r) => ['id' => (int) $r['subject_id'], 'name' => $r['name'] ?? 'Subject'])
                    ->values();
            }
            $ids = DB::table('class_subjects')->where('class_id', $classId)
                ->when(Schema::hasColumn('class_subjects', 'is_offered'),
                    fn ($q) => $q->where('is_offered', true))
                ->when($studentStream && Schema::hasColumn('class_subjects', 'stream_id'),
                    fn ($q) => $q->where(fn ($w) => $w->whereNull('stream_id')
                        ->orWhere('stream_id', $studentStream)))
                ->pluck('subject_id')->unique();
            $names = DB::table('subjects')->whereIn('id', $ids)->pluck('name', 'id');

            return $ids->map(fn ($id) => ['id' => (int) $id, 'name' => $names[$id] ?? 'Subject'])->values();
        };

        $results = Result::withoutGlobalScope('level_module')
            ->where('exam_session_id', $session->id)
            ->whereIn('student_id', $students->pluck('id'))
            ->get(['student_id', 'subject_id', 'score', 'score_state', 'is_absent', 'remarks'])
            ->groupBy('student_id');
        $subjectRemarks = Schema::hasTable('subject_remarks')
            ? SubjectRemark::withoutGlobalScope('level_module')
                ->where('exam_session_id', $session->id)
                ->whereIn('student_id', $students->pluck('id'))
                ->get(['student_id', 'subject_id', 'body'])->groupBy('student_id')
            : collect();
        $prep = ReportCardPreparation::withoutGlobalScope('level_module')
            ->where('exam_session_id', $session->id)->where('class_id', $classId)
            ->when($streamId !== null, fn ($q) => $q->where('stream_id', $streamId))
            ->first();
        $generalRemarks = Schema::hasTable('general_remarks')
            ? GeneralRemark::withoutGlobalScope('level_module')
                ->where('exam_session_id', $session->id)
                ->whereIn('student_id', $students->pluck('id'))
                ->pluck('body', 'student_id')
            : collect();
        $categories = collect($this->categories($levelId));
        $behaviourCounts = Schema::hasTable('behaviour_ratings')
            ? BehaviourRating::withoutGlobalScope('level_module')
                ->where('exam_session_id', $session->id)
                ->whereIn('student_id', $students->pluck('id'))
                ->selectRaw('student_id, COUNT(DISTINCT behaviour_category_id) as total')
                ->groupBy('student_id')->pluck('total', 'student_id')
            : collect();
        $attendanceCounts = $this->attendanceCounts($session, $classId, $students->pluck('id')->all());

        $allSubjectIds = collect();
        $rows = $students->map(function (Student $student) use (
            $subjectsFor, $results, $subjectRemarks, $generalRemarks, $prep,
            $categories, $behaviourCounts, $attendanceCounts, &$allSubjectIds
        ) {
            $subjects = $subjectsFor($student->stream_id ? (int) $student->stream_id : null);
            $allSubjectIds = $allSubjectIds->merge($subjects->pluck('id'));
            $studentResults = collect($results->get($student->id, []))->keyBy('subject_id');
            $studentRemarks = collect($subjectRemarks->get($student->id, []))->keyBy('subject_id');
            $missingScores = $subjects->filter(function ($s) use ($studentResults) {
                $r = $studentResults->get($s['id']);

                return ! $r || ($r->score_state ?? ($r->is_absent ? 'absent' : 'scored')) === 'missing';
            })->values();
            $missingRemarks = $subjects->filter(function ($s) use ($studentRemarks, $studentResults) {
                return ! filled($studentRemarks->get($s['id'])?->body)
                    && ! filled($studentResults->get($s['id'])?->remarks);
            })->values();
            $general = $generalRemarks->get($student->id)
                ?? ($prep?->pupil_comments[$student->id] ?? null);
            $behaviourDone = (int) ($behaviourCounts->get($student->id) ?? 0);
            if ($behaviourDone === 0 && ! empty($prep?->affective_ratings[$student->id])) {
                $behaviourDone = count(array_filter((array) $prep->affective_ratings[$student->id]));
            }
            $attendanceDays = (int) ($attendanceCounts[$student->id] ?? 0);

            return [
                'student_id' => $student->id,
                'name' => trim($student->first_name.' '.$student->last_name),
                'admission_number' => $student->admission_number,
                'subjects_expected' => $subjects->count(),
                'missing_scores' => $missingScores->pluck('name')->all(),
                'missing_subject_remarks' => $missingRemarks->pluck('name')->all(),
                'general_remark' => filled($general),
                'behaviour_done' => min($behaviourDone, $categories->count()),
                'behaviour_expected' => $categories->count(),
                'attendance_days' => $attendanceDays,
            ];
        })->values();

        $subjectRows = $allSubjectIds->unique()->map(function ($subjectId) use ($session, $streamId, $rows) {
            $submission = $this->ops->submissionFor($session->id, (int) $subjectId, $streamId);
            if (! $submission && $streamId === null) {
                $submission = ResultSubmission::withoutGlobalScope('level_module')
                    ->where('exam_session_id', $session->id)
                    ->where('subject_id', $subjectId)
                    ->orderByDesc('id')->first();
            }
            $name = DB::table('subjects')->where('id', $subjectId)->value('name');

            return [
                'subject_id' => (int) $subjectId,
                'subject_name' => $name ?? 'Subject',
                'submission_status' => $submission?->status ?? 'draft',
                'submitted' => $submission
                    && in_array($submission->status, ResultSubmission::LOCKED_STATUSES, true),
            ];
        })->values();

        $blockers = [];
        $missingScoreCount = $rows->sum(fn ($r) => count($r['missing_scores']));
        if ($missingScoreCount > 0) {
            $blockers[] = "{$missingScoreCount} score(s) still missing.";
        }
        if ($require('reporting_require_subject_submissions')) {
            $unsubmitted = $subjectRows->where('submitted', false);
            if ($unsubmitted->isNotEmpty()) {
                $blockers[] = 'Subject submissions outstanding: '
                    .$unsubmitted->pluck('subject_name')->implode(', ').'.';
            }
        }
        if ($require('reporting_require_subject_remarks')) {
            $count = $rows->sum(fn ($r) => count($r['missing_subject_remarks']));
            if ($count > 0) {
                $blockers[] = "{$count} subject remark(s) still missing.";
            }
        }
        if ($require('reporting_require_general_remarks')) {
            $count = $rows->where('general_remark', false)->count();
            if ($count > 0) {
                $blockers[] = "{$count} general remark(s) still missing.";
            }
        }
        if ($categories->isNotEmpty() && $require('reporting_require_behavioural')) {
            $count = $rows->filter(fn ($r) => $r['behaviour_done'] < $r['behaviour_expected'])->count();
            if ($count > 0) {
                $blockers[] = "Behavioural/psychomotor ratings incomplete for {$count} learner(s).";
            }
        }
        if ($require('reporting_require_attendance')) {
            $count = $rows->where('attendance_days', 0)->count();
            if ($count > 0) {
                $blockers[] = "No daily attendance recorded this term for {$count} learner(s).";
            }
        }
        if ($students->isEmpty()) {
            $blockers[] = 'No active learners in this class placement.';
        }

        return [
            'students' => $rows->all(),
            'subject_rows' => $subjectRows->all(),
            'blockers' => $blockers,
            'ready' => $blockers === [],
            'summary' => [
                'learners' => $students->count(),
                'missing_scores' => $missingScoreCount,
                'subjects_submitted' => $subjectRows->where('submitted', true)->count(),
                'subjects_total' => $subjectRows->count(),
                'general_remarks_done' => $rows->where('general_remark', true)->count(),
                'behaviour_categories' => $categories->count(),
            ],
        ];
    }

    // ── Helpers ─────────────────────────────────────────────────────────

    private function rosterIds(int $classId, ?int $streamId): array
    {
        return Student::withoutGlobalScope('level_module')->active()
            ->where('class_id', $classId)
            ->when($streamId, fn ($q) => $q->where('stream_id', $streamId))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function assertClassTeacher(User $user, int $classId, ?int $streamId): void
    {
        abort_unless($this->access->canRecordAttendance($user, $classId, $streamId),
            403, 'Only the class teacher of this placement may do this.');
    }

    private function assertReportingOpen(ExamSession $session, int $classId, ?int $streamId): void
    {
        $prep = ReportCardPreparation::withoutGlobalScope('level_module')
            ->where('exam_session_id', $session->id)->where('class_id', $classId)
            ->when($streamId !== null, fn ($q) => $q->where('stream_id', $streamId))
            ->first();
        if ($prep && in_array($prep->pipeline_status ?? 'draft',
            ['class_submitted', 'admin_review', 'approved', 'stamped', 'published', 'archived'], true)) {
            throw ValidationException::withMessages([
                'general' => 'Class reporting has been submitted and is locked until returned for correction.',
            ]);
        }
    }

    /** Mirror general remarks / ratings into legacy prep JSON for renderers. */
    private function syncLegacyPrep(ExamSession $session, int $classId, ?int $streamId): void
    {
        $prep = ReportCardPreparation::withoutGlobalScope('level_module')->firstOrCreate(
            ['exam_session_id' => $session->id, 'class_id' => $classId, 'stream_id' => $streamId],
            ['status' => 'draft']);
        if (Schema::hasTable('general_remarks')) {
            $comments = GeneralRemark::withoutGlobalScope('level_module')
                ->where('exam_session_id', $session->id)->where('class_id', $classId)
                ->pluck('body', 'student_id')->all();
            $prep->pupil_comments = $comments;
        }
        if (Schema::hasTable('behaviour_ratings')) {
            $ratings = BehaviourRating::withoutGlobalScope('level_module')
                ->with('category:id,name')
                ->where('exam_session_id', $session->id)->where('class_id', $classId)
                ->get()->groupBy('student_id')
                ->map(fn ($rows) => $rows->mapWithKeys(
                    fn ($r) => [$r->category?->name ?? $r->behaviour_category_id => $r->rating])->all())
                ->all();
            $prep->affective_ratings = $ratings;
        }
        $prep->save();
    }

    /** Daily-register days per student for the exam session's term. */
    private function attendanceCounts(ExamSession $session, int $classId, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }
        $query = Attendance::withoutGlobalScope('level_module')
            ->where('class_id', $classId)->whereIn('student_id', $studentIds);
        if (Schema::hasColumn('attendances', 'register_type')) {
            $query->where(fn ($q) => $q->whereNull('register_type')
                ->orWhere('register_type', 'daily'));
        }
        if ($session->term_id) {
            $term = DB::table('terms')->where('id', $session->term_id)
                ->first(['start_date', 'end_date']);
            $query->where(fn ($q) => $q->where('term_id', $session->term_id)
                ->when($term, fn ($w) => $w->orWhereBetween('date',
                    [$term->start_date, $term->end_date])));
        }

        return $query->selectRaw('student_id, COUNT(DISTINCT date) as total')
            ->groupBy('student_id')->pluck('total', 'student_id')
            ->map(fn ($v) => (int) $v)->all();
    }
}
