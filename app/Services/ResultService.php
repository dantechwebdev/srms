<?php

namespace App\Services;

use App\DTO\CreateExamSessionDTO;
use App\DTO\SaveResultsDTO;
use App\Exceptions\ResultException;
use App\Models\ExamSession;
use App\Models\Result;
use App\Models\Student;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ResultService
{
    public function __construct(
        private readonly GradingService $grading
    ) {}

    // ── Exam Sessions ────────────────────────────────────────────────────

    public function createSession(CreateExamSessionDTO $dto): ExamSession
    {
        return ExamSession::create([
            'name'       => $dto->name,
            'exam_type'  => $dto->examType,
            'term'       => $dto->term,
            'year'       => $dto->year,
            'class_id'   => $dto->classId,
            'start_date' => $dto->startDate,
            'end_date'   => $dto->endDate,
            'is_published' => false,
            'created_by' => auth()->id(),
        ]);
    }

    public function publishSession(ExamSession $session): ExamSession
    {
        $session->update(['is_published' => true]);
        return $session->fresh();
    }

    public function unpublishSession(ExamSession $session): ExamSession
    {
        $session->update(['is_published' => false]);
        return $session->fresh();
    }

    public function deleteSession(ExamSession $session): void
    {
        if ($session->is_published) {
            throw ResultException::sessionPublished();
        }
        DB::transaction(function () use ($session): void {
            $session->results()->delete();
            $session->delete();
        });
    }

    // ── Results Entry ────────────────────────────────────────────────────

    /**
     * Save (upsert) results for one subject in one session.
     *
     * @throws ResultException
     */
    public function saveResults(SaveResultsDTO $dto): void
    {
        $session = ExamSession::findOrFail($dto->examSessionId);

        if ($session->is_published) {
            throw ResultException::sessionPublished();
        }

        $subject = \App\Models\Subject::findOrFail($dto->subjectId);

        // Integrity guard: the class in the request must be the session's
        // own class, and every submitted student must actually be enrolled
        // in that class (and stream, when one is given). Previously neither
        // was checked — the client-supplied class_id was stored as-is and
        // any student ID was accepted — which was harmless while only
        // admins could reach this method, but is an object-level
        // authorization hole the moment teachers can. Enforced here, in
        // the service, so it holds no matter which controller calls it.
        if ($dto->classId !== (int) $session->class_id) {
            throw ResultException::classMismatch();
        }

        $submittedIds = array_keys($dto->entries);
        $validIds = Student::query()
            ->where('class_id', $session->class_id)
            ->when($dto->streamId, fn ($q) => $q->where('stream_id', $dto->streamId))
            ->active()
            ->whereIn('id', $submittedIds)
            ->pluck('id')
            ->all();

        $invalid = array_values(array_diff($submittedIds, $validIds));
        if ($invalid !== []) {
            throw ResultException::studentsNotInClass($invalid);
        }

        DB::transaction(function () use ($dto, $session, $subject): void {
            foreach ($dto->entries as $studentId => $row) {
                $isAbsent = $row['is_absent'];

                // Optional CA/exam split (phase 5): both components or
                // neither. When present, the stored score is their sum,
                // derived here server-side — grading, reports and
                // report-card snapshots keep reading the single score
                // column, so the split is purely additive. A submitted
                // total that disagrees with the components is rejected
                // rather than silently overwritten.
                $caScore = $isAbsent ? null : ($row['ca_score'] ?? null);
                $examScore = $isAbsent ? null : ($row['exam_score'] ?? null);
                if (($caScore === null) !== ($examScore === null)) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        "entries.{$studentId}.ca_score" => 'Enter both the CA and exam scores, or leave both blank and enter a single total score.',
                    ]);
                }
                if ($caScore !== null && $examScore !== null) {
                    if ($caScore < 0 || $examScore < 0) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "entries.{$studentId}.ca_score" => 'CA and exam scores cannot be negative.',
                        ]);
                    }
                    $total = round($caScore + $examScore, 2);
                    if ($row['score'] !== null && abs($row['score'] - $total) > 0.005) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            "entries.{$studentId}.score" => "The total score ({$row['score']}) does not match CA + exam ({$caScore} + {$examScore} = {$total}).",
                        ]);
                    }
                    $rawScore = $total;
                } else {
                    $rawScore = $isAbsent ? null : $row['score'];
                }

                if ($rawScore !== null && $rawScore > $subject->max_mark) {
                    throw ResultException::scoreExceedsMax($rawScore, $subject->max_mark);
                }

                $pct     = $rawScore !== null ? $this->grading->normalise($rawScore, $subject->max_mark) : null;
                $grade   = ($pct !== null && !$isAbsent) ? $this->grading->grade($pct) : null;
                $remarks = $row['remarks'] ?? ($pct !== null ? $this->grading->remark($pct) : null);

                Result::updateOrCreate(
                    [
                        'exam_session_id' => $dto->examSessionId,
                        'student_id'      => $studentId,
                        'subject_id'      => $dto->subjectId,
                    ],
                    [
                        'class_id'   => $dto->classId,
                        'stream_id'  => $dto->streamId,
                        'score'      => $rawScore,
                        'ca_score'   => $caScore,
                        'exam_score' => $examScore,
                        'grade'      => $grade,
                        'remarks'    => $remarks,
                        'is_absent'  => $isAbsent,
                        'entered_by' => $dto->enteredBy,
                    ]
                );
            }
        });
    }

    // ── Reporting ────────────────────────────────────────────────────────

    /**
     * Full result sheet for a session: all students × all subjects with positions.
     */
    public function sessionReport(ExamSession $session): array
    {
        $results = Result::with(['student', 'subject'])
            ->forSession($session->id)
            ->get();

        $students = Student::where('class_id', $session->class_id)
            ->active()
            ->orderBy('last_name')
            ->get();

        $subjects = \App\Models\Subject::whereIn('id', $results->pluck('subject_id')->unique())->get()->keyBy('id');

        // Build student → subject → result map
        $matrix = [];
        foreach ($results as $r) {
            $matrix[$r->student_id][$r->subject_id] = $r;
        }

        // Calculate totals, mean grades, positions
        $rows = $students->map(function ($student) use ($matrix, $subjects) {
            $studentResults = $matrix[$student->id] ?? [];
            $scores         = [];
            $points         = [];

            foreach ($studentResults as $subjectId => $result) {
                if (!$result->is_absent && $result->score !== null) {
                    $subject = $subjects[$subjectId] ?? null;
                    if ($subject) {
                        $pct      = $this->grading->normalise((float) $result->score, $subject->max_mark);
                        $scores[] = $pct;
                        $points[] = $this->grading->points($pct);
                    }
                }
            }

            $totalPoints = array_sum($points);
            $meanGrade   = $this->grading->meanGrade($points);
            $avgScore    = count($scores) > 0 ? round(array_sum($scores) / count($scores), 1) : null;

            return [
                'student'      => $student,
                'results'      => $studentResults,
                'total_points' => $totalPoints,
                'mean_grade'   => $meanGrade,
                'avg_score'    => $avgScore,
                'subject_count' => count($scores),
            ];
        });

        // Assign class positions by total points descending
        $sorted    = $rows->sortByDesc('total_points')->values();
        $positions = [];
        $rank      = 1;
        foreach ($sorted as $i => $row) {
            if ($i > 0 && $row['total_points'] === $sorted[$i - 1]['total_points']) {
                $positions[$row['student']->id] = $positions[$sorted[$i - 1]['student']->id];
            } else {
                $positions[$row['student']->id] = $rank;
            }
            $rank++;
        }

        return [
            'session'   => $session->load('class'),
            'subjects'  => $subjects->values(),
            'rows'      => $sorted->map(fn($row) => array_merge($row, [
                'position' => $positions[$row['student']->id] ?? null,
            ])),
        ];
    }

    /**
     * Single student transcript across all their sessions.
     */
    public function studentTranscript(int $studentId): array
    {
        $sessions = ExamSession::published()
            ->whereHas('results', fn($q) => $q->where('student_id', $studentId))
            ->with(['results' => fn($q) => $q->where('student_id', $studentId)->with('subject')])
            ->orderByDesc('year')
            ->orderBy('term')
            ->get();

        return [
            'student'  => Student::with(['class', 'stream'])->findOrFail($studentId),
            'sessions' => $sessions,
        ];
    }
}
