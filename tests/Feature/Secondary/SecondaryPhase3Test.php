<?php

namespace Tests\Feature\Secondary;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\Announcement;
use App\Models\Attendance;
use App\Models\CalendarEvent;
use App\Models\Enrollment;
use App\Models\ExamSession;
use App\Models\ModuleAuditLog;
use App\Models\ReportCard;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\Student;
use App\Models\StudentPromotion;
use App\Models\StudentSubjectEnrollment;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\SecondaryFoundationService;
use App\Services\SecondaryProgressionService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Secondary Phase 3 (F progression, G student portal, H hardening).
 *
 * F: preview → batch confirm JSS1→…→SS3 with promoted/conditional/
 * retained/exceptional/transferred/withdrawn/graduated, JSS3→SS1
 * pathway + combination assignment, SS3 completion, rollover history
 * preserved, atomic refusal (capacity, missing pathway, duplicate).
 * G: student portal profile/subjects/calendar/announcements/events/
 * published results+history/attendance, audience-scoped notices for
 * admin/teacher/student, no parent portal.
 * H: direct-request security, validation, audit, pagination, and a
 * full Secondary lifecycle journey.
 */
class SecondaryPhase3Test extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $secondary;
    private SchoolLevel $primary;
    private User $admin;
    private User $primaryAdmin;
    private AcademicSession $session;
    private AcademicSession $nextSession;
    private Term $term;
    private SecondaryFoundationService $svc;
    private SecondaryProgressionService $progression;
    /** @var array<string,SchoolClass> */
    private array $classes = [];
    private Subject $jMaths;
    private Subject $jEnglish;
    private Subject $jBasicScience;
    private Subject $sMaths;
    private Subject $sEnglish;
    private Subject $sBiology;
    private Subject $sLiterature;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\GradingScaleSeeder::class);
        foreach (['nursery', 'primary', 'secondary'] as $code) {
            SchoolLevel::where('code', $code)->firstOrFail()
                ->update(['is_active' => true, 'initialized_at' => now()]);
        }
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->admin = User::factory()->levelAdmin('secondary')->create();
        $this->primaryAdmin = User::factory()->levelAdmin('primary')->create();
        $this->session = $this->makeSession(2026, true);
        $this->nextSession = $this->makeSession(2027, false);
        $this->term = Term::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->secondary->id,
            'academic_session_id' => $this->session->id, 'name' => 'First Term',
            'sequence' => 1, 'start_date' => '2026-09-01', 'end_date' => '2026-12-15',
            'resumption_date' => '2026-09-01', 'is_current' => true, 'status' => 'active',
        ]);
        $this->svc = app(SecondaryFoundationService::class);
        $this->progression = app(SecondaryProgressionService::class);
        $this->svc->ensureSecondaryClasses($this->secondary);
        foreach (SecondaryProgressionService::SEQUENCE as $name) {
            $this->classes[$name] = $this->progression->classByName($this->secondary, $name);
            $this->assertNotNull($this->classes[$name], $name);
        }
        $this->jMaths = $this->makeSubject('Mathematics', 'MATH', 'junior', true);
        $this->jEnglish = $this->makeSubject('English Language', 'ENG', 'junior', true);
        $this->jBasicScience = $this->makeSubject('Basic Science', 'BST', 'junior');
        $this->sMaths = $this->makeSubject('Mathematics', 'MATH', 'senior', true);
        $this->sEnglish = $this->makeSubject('English Language', 'ENG', 'senior', true);
        $this->sBiology = $this->makeSubject('Biology', 'BIO', 'senior');
        $this->sLiterature = $this->makeSubject('Literature in English', 'LIT', 'senior');
        foreach (['JSS1', 'JSS2', 'JSS3'] as $name) {
            $this->configure($this->classes[$name], $this->jMaths, null, 'compulsory');
            $this->configure($this->classes[$name], $this->jEnglish, null, 'compulsory');
            $this->configure($this->classes[$name], $this->jBasicScience, null, 'elective');
        }
        foreach (['SS1', 'SS2', 'SS3'] as $name) {
            $this->configure($this->classes[$name], $this->sMaths, null, 'compulsory');
            $this->configure($this->classes[$name], $this->sEnglish, null, 'compulsory');
            $this->configure($this->classes[$name], $this->sBiology,
                $this->stream($name, 'Science')->id, 'elective');
            $this->configure($this->classes[$name], $this->sLiterature,
                $this->stream($name, 'Arts')->id, 'elective');
        }
        // Small-school rules for the tests (also proves configurability).
        app(SettingsService::class)->update([
            'secondary_min_subjects' => '2',
            'secondary_promotion_min_subjects_passed' => '2',
        ], $this->secondary->id);
    }

    private function makeSession(int $year, bool $current): AcademicSession
    {
        return AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->secondary->id,
            'name' => $year.'/'.($year + 1), 'start_year' => $year, 'end_year' => $year + 1,
            'start_date' => $year.'-09-01', 'end_date' => ($year + 1).'-08-31',
            'is_current' => $current, 'status' => 'active',
        ]);
    }

    private function stream(string $className, string $streamName): Stream
    {
        return Stream::withoutGlobalScope('level_module')
            ->where('class_id', $this->classes[$className]->id)
            ->where('name', $streamName)->firstOrFail();
    }

    private function makeSubject(string $name, string $code, string $section, bool $compulsory = false): Subject
    {
        return Subject::withoutGlobalScope('level_module')->create([
            'name' => $name, 'code' => $code, 'section' => $section,
            'school_level_id' => $this->secondary->id, 'category' => 'core',
            'is_active' => true, 'is_compulsory' => $compulsory,
            'pass_mark' => 40, 'max_mark' => 100,
        ]);
    }

    private function configure(SchoolClass $class, Subject $subject, ?int $streamId, string $requirement): void
    {
        $this->svc->configureClassSubject($this->secondary, $this->admin, $class, $subject, [
            'stream_id' => $streamId, 'requirement' => $requirement,
            'is_offered' => true, 'report_order' => 1,
        ]);
    }

    /** @param Subject[] $subjects */
    private function student(string $first, string $className, ?Stream $stream, array $subjects): Student
    {
        $class = $this->classes[$className];
        $student = Student::factory()->create([
            'school_level_id' => $this->secondary->id, 'class_id' => $class->id,
            'stream_id' => $stream?->id, 'status' => 'active', 'first_name' => $first,
            'admission_date' => '2026-09-01',
            'guardian_name' => 'Guardian '.$first, 'guardian_phone' => '08030000000',
            'guardian_email' => 'guardian@example.com', 'address' => '1 Secret Street',
        ]);
        Enrollment::withoutGlobalScope('level_module')->create([
            'student_id' => $student->id, 'academic_session_id' => $this->session->id,
            'class_id' => $class->id, 'stream_id' => $stream?->id,
            'status' => 'active', 'enrolled_on' => '2026-09-01',
        ]);
        foreach ($subjects as $subject) {
            StudentSubjectEnrollment::withoutGlobalScope('level_module')->create([
                'school_level_id' => $this->secondary->id, 'student_id' => $student->id,
                'subject_id' => $subject->id, 'class_id' => $class->id,
                'stream_id' => $stream?->id, 'academic_session_id' => $this->session->id,
                'requirement' => $subject->is_compulsory ? 'compulsory' : 'elective',
                'status' => 'active', 'enrolled_on' => '2026-09-01',
            ]);
        }

        return $student;
    }

    private function examWithScores(SchoolClass $class, array $scoresByStudentSubject): ExamSession
    {
        $exam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => $class->name.' Third Term Exam', 'exam_type' => 'end_term',
            'term' => 'term_3', 'year' => 2026, 'class_id' => $class->id,
            'term_id' => $this->term->id, 'academic_session_id' => $this->session->id,
            'start_date' => '2027-06-01', 'end_date' => '2027-06-20', 'is_published' => true,
        ]);
        foreach ($scoresByStudentSubject as $studentId => $subjects) {
            $student = Student::withoutGlobalScope('level_module')->findOrFail($studentId);
            foreach ($subjects as $subjectId => $score) {
                Result::create([
                    'exam_session_id' => $exam->id, 'student_id' => $studentId,
                    'subject_id' => $subjectId, 'class_id' => $class->id,
                    'stream_id' => $student->stream_id, 'score' => $score,
                    'grade' => $score >= 40 ? 'C' : 'F', 'score_state' => 'scored',
                ]);
            }
        }

        return $exam;
    }

    private function juniorStudent(string $first, string $class = 'JSS1'): Student
    {
        return $this->student($first, $class,
            $this->stream($class, $class.'A'),
            [$this->jMaths, $this->jEnglish, $this->jBasicScience]);
    }

    // ── F: preview ──────────────────────────────────────────────────────

    public function test_preview_recommends_promoted_conditional_retained_and_flags_missing_scores(): void
    {
        $ada = $this->juniorStudent('Adaeze');
        $bola = $this->juniorStudent('Bola');
        $chidi = $this->juniorStudent('Chidi');
        $dada = $this->juniorStudent('Dada');
        $this->examWithScores($this->classes['JSS1'], [
            $ada->id => [$this->jMaths->id => 80, $this->jEnglish->id => 70, $this->jBasicScience->id => 60],
            $bola->id => [$this->jMaths->id => 38, $this->jEnglish->id => 36, $this->jBasicScience->id => 37],
            $chidi->id => [$this->jMaths->id => 20, $this->jEnglish->id => 25, $this->jBasicScience->id => 15],
            // Dada: no scores at all.
        ]);

        $preview = $this->actingAs($this->admin)
            ->getJson("/admin/secondary/classes/{$this->classes['JSS1']->id}/progression-preview")
            ->assertOk()->json();
        $rows = collect($preview['rows'])->keyBy('student_id');
        $this->assertSame('JSS2', $preview['next_class']['name']);
        $this->assertFalse($preview['pathway_required']);
        $this->assertSame('promoted', $rows[$ada->id]['recommendation']);
        $this->assertSame(70.0, (float) $rows[$ada->id]['average']);
        $this->assertSame('conditional', $rows[$bola->id]['recommendation']);
        $this->assertSame('retained', $rows[$chidi->id]['recommendation']);
        $this->assertSame('retained', $rows[$dada->id]['recommendation']);
        $this->assertStringContainsString('No scored results',
            implode(' ', $rows[$dada->id]['warnings']));
        $this->assertSame($this->nextSession->id, $preview['to_session']['id']);
    }

    public function test_preview_jss3_is_pathway_with_stream_combinations(): void
    {
        $this->juniorStudent('Adaeze', 'JSS3');
        $preview = $this->progression->preview($this->secondary, $this->classes['JSS3']);
        $this->assertTrue($preview['pathway_required']);
        $this->assertSame('SS1', $preview['next_class']['name']);
        $science = collect($preview['next_streams'])->firstWhere('name', 'Science');
        $names = collect($science['offered_subjects'])->pluck('name')->all();
        $this->assertContains('Biology', $names);
        $this->assertNotContains('Literature in English', $names);
    }

    // ── F: batch confirm ────────────────────────────────────────────────

    public function test_batch_promoted_conditional_retained_preserves_history_and_refuses_twice(): void
    {
        $ada = $this->juniorStudent('Adaeze');
        $bola = $this->juniorStudent('Bola');
        $chidi = $this->juniorStudent('Chidi');

        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS1']->id}/progression", [
                'decisions' => [
                    $ada->id => ['decision' => 'promoted',
                        'to_stream_id' => $this->stream('JSS2', 'JSS2A')->id],
                    $bola->id => ['decision' => 'conditional',
                        'to_stream_id' => $this->stream('JSS2', 'JSS2B')->id],
                    $chidi->id => ['decision' => 'retained'],
                ],
            ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame($this->classes['JSS2']->id, $ada->fresh()->class_id);
        $this->assertSame($this->classes['JSS2']->id, $bola->fresh()->class_id);
        $this->assertSame($this->classes['JSS1']->id, $chidi->fresh()->class_id);
        // Old enrollment closed with outcome; new-session enrollment active.
        $this->assertSame('promoted', Enrollment::where('student_id', $ada->id)
            ->where('academic_session_id', $this->session->id)->value('status'));
        $this->assertSame('repeated', Enrollment::where('student_id', $chidi->id)
            ->where('academic_session_id', $this->session->id)->value('status'));
        $this->assertSame('active', Enrollment::where('student_id', $ada->id)
            ->where('academic_session_id', $this->nextSession->id)->value('status'));
        // Subject history: old completed, carried combination active next session.
        $this->assertSame(3, StudentSubjectEnrollment::where('student_id', $ada->id)
            ->where('academic_session_id', $this->session->id)
            ->where('status', 'completed')->count());
        $this->assertSame(3, StudentSubjectEnrollment::where('student_id', $ada->id)
            ->where('academic_session_id', $this->nextSession->id)
            ->where('status', 'active')->count());
        // One batch, audited.
        $promotions = StudentPromotion::withoutGlobalScope('level_module')->get();
        $this->assertCount(3, $promotions);
        $this->assertCount(1, $promotions->pluck('batch_id')->unique());
        $this->assertTrue(ModuleAuditLog::where('action', 'progression.batch_applied')->exists());

        // Second confirm for the same session is refused, nothing changes.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS2']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'promoted']],
            ])->assertSessionHasErrors('decisions');
        $this->assertSame($this->classes['JSS2']->id, $ada->fresh()->class_id);
    }

    public function test_jss3_to_ss1_requires_pathway_and_combination_atomically(): void
    {
        $ada = $this->juniorStudent('Adaeze', 'JSS3');
        $bola = $this->juniorStudent('Bola', 'JSS3');
        $science = $this->stream('SS1', 'Science');

        // No pathway stream: refused, nobody moves.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS3']->id}/progression", [
                'decisions' => [
                    $ada->id => ['decision' => 'promoted'],
                    $bola->id => ['decision' => 'promoted', 'to_stream_id' => $science->id,
                        'subject_ids' => [$this->sMaths->id, $this->sEnglish->id, $this->sBiology->id]],
                ],
            ])->assertSessionHasErrors('decisions');
        $this->assertSame($this->classes['JSS3']->id, $ada->fresh()->class_id);
        $this->assertSame($this->classes['JSS3']->id, $bola->fresh()->class_id);
        $this->assertSame(0, StudentPromotion::withoutGlobalScope('level_module')->count());

        // Pathway without combination: refused.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS3']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'promoted',
                    'to_stream_id' => $science->id]],
            ])->assertSessionHasErrors('decisions');

        // Combination missing a compulsory subject: refused.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS3']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'promoted',
                    'to_stream_id' => $science->id,
                    'subject_ids' => [$this->sBiology->id, $this->sEnglish->id]]],
            ])->assertSessionHasErrors('subject_ids');

        // Arts subject in a Science pathway: refused.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS3']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'promoted',
                    'to_stream_id' => $science->id,
                    'subject_ids' => [$this->sMaths->id, $this->sEnglish->id, $this->sLiterature->id]]],
            ])->assertSessionHasErrors('subject_ids');

        // Correct pathway + combination applies.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS3']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'promoted',
                    'to_stream_id' => $science->id,
                    'subject_ids' => [$this->sMaths->id, $this->sEnglish->id, $this->sBiology->id]]],
            ])->assertRedirect()->assertSessionHas('success');
        $ada->refresh();
        $this->assertSame($this->classes['SS1']->id, $ada->class_id);
        $this->assertSame($science->id, $ada->stream_id);
        $this->assertSame(3, StudentSubjectEnrollment::where('student_id', $ada->id)
            ->where('academic_session_id', $this->nextSession->id)
            ->where('status', 'active')->count());
        $this->assertSame(3, StudentSubjectEnrollment::where('student_id', $ada->id)
            ->where('academic_session_id', $this->session->id)
            ->where('status', 'completed')->count());
        $promotion = StudentPromotion::withoutGlobalScope('level_module')->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [$this->sMaths->id, $this->sEnglish->id, $this->sBiology->id],
            $promotion->subject_ids);
    }

    public function test_ss3_graduation_completion_and_no_promotion_beyond_ss3(): void
    {
        $science = $this->stream('SS3', 'Science');
        $ada = $this->student('Adaeze', 'SS3', $science,
            [$this->sMaths, $this->sEnglish, $this->sBiology]);
        $bola = $this->student('Bola', 'SS3', $science,
            [$this->sMaths, $this->sEnglish, $this->sBiology]);
        $this->examWithScores($this->classes['SS3'], [
            $ada->id => [$this->sMaths->id => 75, $this->sEnglish->id => 70, $this->sBiology->id => 65],
            $bola->id => [$this->sMaths->id => 20, $this->sEnglish->id => 25, $this->sBiology->id => 15],
        ]);
        $preview = $this->progression->preview($this->secondary, $this->classes['SS3']);
        $rows = collect($preview['rows'])->keyBy('student_id');
        $this->assertTrue($preview['is_final_class']);
        $this->assertSame('graduated', $rows[$ada->id]['recommendation']);
        $this->assertSame('retained', $rows[$bola->id]['recommendation']);

        // 'promoted' from SS3 is refused.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['SS3']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'promoted']],
            ])->assertSessionHasErrors('decisions');

        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['SS3']->id}/progression", [
                'decisions' => [
                    $ada->id => ['decision' => 'graduated'],
                    $bola->id => ['decision' => 'retained'],
                ],
            ])->assertRedirect()->assertSessionHas('success');
        $ada->refresh();
        $this->assertSame('graduated', $ada->status->value);
        $this->assertNotNull($ada->graduated_at);
        $this->assertNull($ada->class_id);
        $this->assertSame('graduated', Enrollment::where('student_id', $ada->id)
            ->where('academic_session_id', $this->session->id)->value('status'));
        $this->assertSame($this->classes['SS3']->id, $bola->fresh()->class_id);
        $this->assertSame('active', Enrollment::where('student_id', $bola->id)
            ->where('academic_session_id', $this->nextSession->id)->value('status'));
    }

    public function test_exceptional_transfer_withdrawal_need_reasons_and_apply(): void
    {
        $ada = $this->juniorStudent('Adaeze');
        $bola = $this->juniorStudent('Bola');
        $chidi = $this->juniorStudent('Chidi');

        foreach (['exceptional', 'transferred', 'withdrawn'] as $decision) {
            $this->actingAs($this->admin)
                ->post("/admin/secondary/classes/{$this->classes['JSS1']->id}/progression", [
                    'decisions' => [$ada->id => ['decision' => $decision,
                        'to_class_id' => $this->classes['JSS3']->id]],
                ])->assertSessionHasErrors('decisions');
        }
        // Exceptional cannot move backwards/sideways.
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS1']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'exceptional',
                    'to_class_id' => $this->classes['JSS1']->id, 'reason' => 'Gifted']],
            ])->assertSessionHasErrors('decisions');

        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS1']->id}/progression", [
                'decisions' => [
                    $ada->id => ['decision' => 'exceptional',
                        'to_class_id' => $this->classes['JSS3']->id,
                        'to_stream_id' => $this->stream('JSS3', 'JSS3A')->id,
                        'reason' => 'Exceptional BECE readiness assessment'],
                    $bola->id => ['decision' => 'transferred', 'reason' => 'Family relocated'],
                    $chidi->id => ['decision' => 'withdrawn', 'reason' => 'Withdrawn by guardian'],
                ],
            ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame($this->classes['JSS3']->id, $ada->fresh()->class_id);
        $this->assertSame('transferred', $bola->fresh()->status->value);
        $this->assertNull($bola->fresh()->class_id);
        $this->assertSame('withdrawn', $chidi->fresh()->status->value);
        $this->assertSame('transferred', Enrollment::where('student_id', $bola->id)
            ->where('academic_session_id', $this->session->id)->value('status'));
        $this->assertSame(
            ['exceptional', 'transferred', 'withdrawn'],
            StudentPromotion::withoutGlobalScope('level_module')
                ->orderBy('student_id')->pluck('status')
                ->map(fn ($s) => $s->value)->all());
    }

    public function test_capacity_refusal_is_atomic_and_graduation_only_from_ss3(): void
    {
        $science = $this->stream('SS1', 'Science');
        $science->update(['capacity' => 1]);
        $ada = $this->juniorStudent('Adaeze', 'JSS3');
        $bola = $this->juniorStudent('Bola', 'JSS3');
        $combo = [$this->sMaths->id, $this->sEnglish->id, $this->sBiology->id];
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS3']->id}/progression", [
                'decisions' => [
                    $ada->id => ['decision' => 'promoted', 'to_stream_id' => $science->id, 'subject_ids' => $combo],
                    $bola->id => ['decision' => 'promoted', 'to_stream_id' => $science->id, 'subject_ids' => $combo],
                ],
            ])->assertSessionHasErrors('decisions');
        $this->assertSame($this->classes['JSS3']->id, $ada->fresh()->class_id);
        $this->assertSame(0, StudentPromotion::withoutGlobalScope('level_module')->count());

        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS3']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'graduated']],
            ])->assertSessionHasErrors('decisions');
    }

    public function test_progression_validation_and_missing_next_session(): void
    {
        $ada = $this->juniorStudent('Adaeze');
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS1']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'expelled']],
            ])->assertSessionHasErrors('decisions.'.$ada->id.'.decision');
        // Student from another class in the batch: refused.
        $other = $this->juniorStudent('Other', 'JSS2');
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS1']->id}/progression", [
                'decisions' => [$other->id => ['decision' => 'promoted']],
            ])->assertSessionHasErrors('decisions');
        // No destination session: refused with guidance.
        $this->nextSession->delete();
        $this->actingAs($this->admin)
            ->post("/admin/secondary/classes/{$this->classes['JSS1']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'promoted']],
            ])->assertSessionHasErrors('to_session_id');
        $this->assertSame($this->classes['JSS1']->id, $ada->fresh()->class_id);
    }

    public function test_progression_history_is_paginated(): void
    {
        $ada = $this->juniorStudent('Adaeze');
        $this->progression->apply($this->secondary, $this->admin, $this->classes['JSS1'],
            [$ada->id => ['decision' => 'promoted']]);
        $json = $this->actingAs($this->admin)
            ->getJson('/admin/secondary/progression-history?per_page=500')
            ->assertOk()->json();
        $this->assertSame(100, $json['per_page']); // capped
        $this->assertSame(1, $json['total']);
        $this->assertSame('promoted', $json['data'][0]['status']['value'] ?? $json['data'][0]['status']);
    }

    // ── G: student portal + audience scoping ────────────────────────────

    private function portalUser(Student $student): User
    {
        $user = User::factory()->student()->create([
            'school_level_id' => $this->secondary->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
        $student->update(['user_id' => $user->id]);

        return $user;
    }

    private function announce(array $attrs): Announcement
    {
        return Announcement::create(array_merge([
            'school_level_id' => $this->secondary->id, 'title' => 'Notice',
            'body' => 'Body', 'audience' => 'students', 'status' => 'published',
            'is_published' => true, 'published_at' => now(),
            'created_by' => $this->admin->id,
        ], $attrs));
    }

    public function test_student_portal_shows_own_subjects_results_attendance_and_scoped_notices(): void
    {
        $science = $this->stream('SS1', 'Science');
        $arts = $this->stream('SS1', 'Arts');
        $ada = $this->student('Adaeze', 'SS1', $science,
            [$this->sMaths, $this->sEnglish, $this->sBiology]);
        $exam = $this->examWithScores($this->classes['SS1'], [
            $ada->id => [$this->sMaths->id => 80],
        ]);
        ReportCard::create([
            'exam_session_id' => $exam->id, 'student_id' => $ada->id,
            'state' => 'published', 'published_at' => now(), 'version' => 1, 'content_hash' => hash('sha256', 'ada'),
            'snapshot' => ['results' => ['mean_grade' => 'B']],
        ]);
        $draftExam = ExamSession::withoutGlobalScope('level_module')->create([
            'name' => 'Unpublished Exam', 'exam_type' => 'end_term', 'term' => 'term_2',
            'year' => 2026, 'class_id' => $this->classes['SS1']->id,
            'term_id' => $this->term->id, 'academic_session_id' => $this->session->id,
            'start_date' => '2027-03-01', 'end_date' => '2027-03-10', 'is_published' => false,
        ]);
        ReportCard::create([
            'exam_session_id' => $draftExam->id, 'student_id' => $ada->id,
            'state' => 'draft', 'version' => 1, 'snapshot' => [], 'content_hash' => hash('sha256', 'draft'),
        ]);
        Attendance::create([
            'student_id' => $ada->id, 'class_id' => $this->classes['SS1']->id,
            'stream_id' => $science->id, 'date' => '2026-09-02', 'status' => 'present',
            'register_type' => 'daily', 'register_key' => 'daily',
        ]);
        Attendance::create([
            'student_id' => $ada->id, 'class_id' => $this->classes['SS1']->id,
            'stream_id' => $science->id, 'date' => '2026-09-02', 'status' => 'absent',
            'register_type' => 'subject_period',
            'register_key' => 'subject:'.$this->sBiology->id.':period-1',
            'subject_id' => $this->sBiology->id, 'period_label' => 'Period 1',
        ]);
        $this->announce(['title' => 'For all students']);
        $this->announce(['title' => 'Science only',
            'target_class_id' => $this->classes['SS1']->id, 'target_stream_id' => $science->id]);
        $this->announce(['title' => 'Arts only',
            'target_class_id' => $this->classes['SS1']->id, 'target_stream_id' => $arts->id]);
        $this->announce(['title' => 'Teachers only', 'audience' => 'teachers']);
        $this->announce(['title' => 'Admin only', 'audience' => 'admin']);
        $this->announce(['title' => 'Draft notice', 'status' => 'draft', 'is_published' => false]);
        CalendarEvent::create([
            'school_level_id' => $this->secondary->id, 'title' => 'Science trip',
            'category' => 'event', 'starts_on' => today()->addDays(3)->toDateString(),
            'ends_on' => today()->addDays(3)->toDateString(), 'visibility' => 'students',
            'is_published' => true, 'published_at' => now(),
            'target_class_id' => $this->classes['SS1']->id, 'target_stream_id' => $science->id,
            'created_by' => $this->admin->id,
        ]);
        CalendarEvent::create([
            'school_level_id' => $this->secondary->id, 'title' => 'Staff meeting',
            'category' => 'meeting', 'starts_on' => today()->addDays(2)->toDateString(),
            'ends_on' => today()->addDays(2)->toDateString(), 'visibility' => 'teachers',
            'is_published' => true, 'published_at' => now(), 'created_by' => $this->admin->id,
        ]);

        $user = $this->portalUser($ada);
        $this->actingAs($user)->get('/portal/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Student/Dashboard')
                ->where('portal_context.level_code', 'secondary')
                ->where('portal_context.learner_term', 'student')
                ->where('pupil_home.profile.class_name', 'SS1')
                ->where('pupil_home.profile.stream_name', 'Science')
                ->has('pupil_home.subjects', 3)
                ->where('pupil_home.attendance_summary.total', 1)
                ->where('pupil_home.attendance_summary.present', 1)
                ->has('pupil_home.published_results', 1)
                ->has('pupil_home.announcements', 2)
                ->has('pupil_home.events', 1)
                ->where('pupil_home.events.0.title', 'Science trip')
                ->missing('student.guardian_phone')
                ->missing('student.guardian_email')
                ->missing('student.address')
                ->missing('student.date_of_birth')
                ->missing('pupil_home.profile.guardian_phone'));
        // No parent portal route exists.
        $this->actingAs($user)->get('/portal/parent')->assertNotFound();
        // Student cannot reach admin progression/announcements directly.
        $this->actingAs($user)
            ->post("/admin/secondary/classes/{$this->classes['SS1']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'promoted']],
            ])->assertForbidden();
        $this->actingAs($user)->post('/admin/secondary/announcements', [
            'title' => 'X', 'body' => 'Y', 'audience' => 'students', 'status' => 'published',
        ])->assertForbidden();
    }

    public function test_announcement_admin_crud_audience_rules_and_teacher_visibility(): void
    {
        // No parent audience in Secondary.
        $this->actingAs($this->admin)->post('/admin/secondary/announcements', [
            'title' => 'Parents', 'body' => 'Hi', 'audience' => 'parents', 'status' => 'published',
        ])->assertSessionHasErrors('audience');
        // Target stream must belong to the target class.
        $this->actingAs($this->admin)->post('/admin/secondary/announcements', [
            'title' => 'Wrong stream', 'body' => 'Hi', 'audience' => 'students',
            'status' => 'published', 'target_class_id' => $this->classes['SS1']->id,
            'target_stream_id' => $this->stream('JSS1', 'JSS1A')->id,
        ])->assertStatus(422);

        $this->actingAs($this->admin)->post('/admin/secondary/announcements', [
            'title' => 'Staff briefing', 'body' => 'Monday', 'audience' => 'teachers',
            'status' => 'published', 'target_class_id' => $this->classes['SS1']->id,
        ])->assertRedirect()->assertSessionHas('success');
        $this->announce(['title' => 'Student notice']);
        $this->announce(['title' => 'JSS1 teachers', 'audience' => 'teachers',
            'target_class_id' => $this->classes['JSS1']->id]);

        // Teacher allocated to SS1 sees SS1 + untargeted teacher notices,
        // not JSS1-targeted and not student notices.
        $teacherUser = User::factory()->create([
            'role' => UserRole::Teacher, 'is_active' => true,
            'force_password_change' => false, 'school_level_id' => $this->secondary->id,
        ]);
        $teacher = Teacher::factory()->create([
            'user_id' => $teacherUser->id, 'school_level_id' => $this->secondary->id,
            'status' => 'active',
        ]);
        DB::table('teacher_level_eligibilities')->insert([
            'teacher_id' => $teacher->id, 'school_level_id' => $this->secondary->id,
            'section' => 'senior', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('teacher_subject_eligibilities')->insert([
            'teacher_id' => $teacher->id, 'subject_id' => $this->sBiology->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->svc->allocateSubjectTeacher($this->secondary, $this->admin, $teacher,
            $this->classes['SS1'], $this->sBiology, $this->session,
            $this->stream('SS1', 'Science')->id, null, 4);

        $this->actingAs($teacherUser)->get('/teacher/secondary')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('dashboard.announcements', 1)
                ->where('dashboard.announcements.0.title', 'Staff briefing'));
        // Teacher cannot run progression or announcements admin.
        $this->actingAs($teacherUser)
            ->getJson("/admin/secondary/classes/{$this->classes['SS1']->id}/progression-preview")
            ->assertForbidden();

        // Cross-module admin cannot edit/delete Secondary announcements.
        $announcement = Announcement::where('title', 'Staff briefing')->firstOrFail();
        $this->actingAs($this->primaryAdmin)
            ->put("/admin/secondary/announcements/{$announcement->id}", [
                'title' => 'Hijack', 'body' => 'x', 'audience' => 'all', 'status' => 'published',
            ])->assertNotFound();
        $this->actingAs($this->primaryAdmin)
            ->delete("/admin/secondary/announcements/{$announcement->id}")
            ->assertNotFound();
        $this->assertSame('Staff briefing', $announcement->fresh()->title);
    }

    public function test_event_audience_and_targeting_via_admin(): void
    {
        $science = $this->stream('SS1', 'Science');
        $this->actingAs($this->admin)->post('/admin/secondary/events', [
            'title' => 'SS1 Science practical', 'category' => 'event',
            'starts_on' => today()->addDays(5)->toDateString(),
            'ends_on' => today()->addDays(5)->toDateString(),
            'visibility' => 'students', 'is_published' => true, 'is_school_closed' => false,
            'target_class_id' => $this->classes['SS1']->id, 'target_stream_id' => $science->id,
        ])->assertRedirect()->assertSessionHas('success');
        $event = CalendarEvent::where('title', 'SS1 Science practical')->firstOrFail();
        $this->assertSame('students', $event->visibility);
        $this->assertSame($science->id, $event->target_stream_id);

        $ada = $this->student('Adaeze', 'SS1', $science, [$this->sMaths, $this->sEnglish]);
        $bola = $this->student('Bola', 'SS1', $this->stream('SS1', 'Arts'),
            [$this->sMaths, $this->sEnglish]);
        $home = app(\App\Services\SecondaryWorkspaceService::class);
        $this->assertCount(1, $home->studentHome($ada, $this->secondary)['events']);
        $this->assertCount(0, $home->studentHome($bola, $this->secondary)['events']);
    }

    // ── H: security / exceptional cases / lifecycle ─────────────────────

    public function test_cross_module_direct_requests_are_refused(): void
    {
        $ada = $this->juniorStudent('Adaeze');
        $this->actingAs($this->primaryAdmin)
            ->getJson("/admin/secondary/classes/{$this->classes['JSS1']->id}/progression-preview")
            ->assertNotFound();
        $this->actingAs($this->primaryAdmin)
            ->post("/admin/secondary/classes/{$this->classes['JSS1']->id}/progression", [
                'decisions' => [$ada->id => ['decision' => 'promoted']],
            ])->assertNotFound();
        $this->actingAs($this->primaryAdmin)->get('/admin/secondary')->assertNotFound();
        $this->assertSame($this->classes['JSS1']->id, $ada->fresh()->class_id);
        // Hub exposes progression + announcements to the Secondary admin.
        $this->actingAs($this->admin)->get('/admin/secondary')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Secondary/Hub')
                ->has('announcements')
                ->has('progressionRules')
                ->has('progressionHistory.data'));
    }

    public function test_curriculum_change_after_enrollment_flags_combination_in_preview(): void
    {
        $ada = $this->juniorStudent('Adaeze');
        // Admin makes Basic Science compulsory-only stream change: un-offer
        // it for JSS1 after enrollment (curriculum/availability change).
        $this->svc->configureClassSubject($this->secondary, $this->admin,
            $this->classes['JSS1'], $this->jBasicScience, [
                'stream_id' => null, 'requirement' => 'elective', 'is_offered' => false,
            ]);
        $preview = $this->progression->preview($this->secondary, $this->classes['JSS1']);
        $row = collect($preview['rows'])->firstWhere('student_id', $ada->id);
        $this->assertStringContainsString('no longer offered', implode(' ', $row['warnings']));
        // History is not rewritten by the change.
        $this->assertSame('active', StudentSubjectEnrollment::where('student_id', $ada->id)
            ->where('subject_id', $this->jBasicScience->id)->value('status'));
    }

    public function test_full_secondary_lifecycle_jss1_to_ss3_graduation(): void
    {
        // Sessions 2028..2032 for the later years.
        $sessions = [2026 => $this->session, 2027 => $this->nextSession];
        foreach ([2028, 2029, 2030, 2031, 2032] as $year) {
            $sessions[$year] = $this->makeSession($year, false);
        }
        $ada = $this->juniorStudent('Adaeze', 'JSS1');
        $scienceCombo = [$this->sMaths->id, $this->sEnglish->id, $this->sBiology->id];
        $journey = [
            // from class => decision input (stream chosen at pathway)
            'JSS1' => ['decision' => 'promoted'],
            'JSS2' => ['decision' => 'promoted'],
            'JSS3' => ['decision' => 'promoted',
                'to_stream_id' => $this->stream('SS1', 'Science')->id,
                'subject_ids' => $scienceCombo],
            'SS1' => ['decision' => 'promoted',
                'to_stream_id' => $this->stream('SS2', 'Science')->id],
            'SS2' => ['decision' => 'promoted',
                'to_stream_id' => $this->stream('SS3', 'Science')->id],
            'SS3' => ['decision' => 'graduated'],
        ];
        $year = 2026;
        foreach ($journey as $from => $input) {
            DB::table('academic_sessions')
                ->where('school_level_id', $this->secondary->id)
                ->update(['is_current' => false]);
            DB::table('academic_sessions')->where('id', $sessions[$year]->id)
                ->update(['is_current' => true]);
            $ada->refresh();
            $this->assertSame($this->classes[$from]->id, $ada->class_id, "in {$from}");
            // Enrollment + subject enrollment for the current session.
            Enrollment::withoutGlobalScope('level_module')->updateOrCreate(
                ['student_id' => $ada->id, 'academic_session_id' => $sessions[$year]->id],
                ['class_id' => $ada->class_id, 'stream_id' => $ada->stream_id,
                    'status' => 'active', 'enrolled_on' => $year.'-09-01']);
            $result = $this->progression->apply($this->secondary, $this->admin,
                $this->classes[$from], [$ada->id => $input],
                $sessions[$year + 1] ?? null);
            $this->assertCount(1, $result['applied']);
            $year++;
        }
        $ada->refresh();
        $this->assertSame('graduated', $ada->status->value);
        $this->assertNotNull($ada->graduated_at);
        $history = StudentPromotion::withoutGlobalScope('level_module')
            ->where('student_id', $ada->id)->orderBy('from_year')->get();
        $this->assertCount(6, $history);
        $this->assertSame(
            ['promoted', 'promoted', 'promoted', 'promoted', 'promoted', 'graduated'],
            $history->pluck('status')->map(fn ($s) => $s->value)->all());
        // Every year's enrollment history preserved.
        $this->assertGreaterThanOrEqual(6,
            Enrollment::where('student_id', $ada->id)->count());
        // Graduated student portal still shows completion + history.
        $user = $this->portalUser($ada);
        $this->actingAs($user)->get('/portal/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('pupil_home.profile.status', 'graduated')
                ->has('pupil_home.progression_history', 6));
    }

    public function test_primary_and_nursery_portals_unchanged(): void
    {
        // Primary pupil home still resolves (regression spot check).
        $primaryClass = SchoolClass::withoutGlobalScope('level_module')->create([
            'name' => 'Primary 1', 'level' => 'Primary', 'section' => 'primary',
            'school_level_id' => $this->primary->id, 'capacity' => 40, 'is_active' => true,
        ]);
        $pupil = Student::factory()->create([
            'school_level_id' => $this->primary->id, 'class_id' => $primaryClass->id,
            'status' => 'active', 'first_name' => 'Pupil',
        ]);
        $user = User::factory()->student()->create([
            'school_level_id' => $this->primary->id, 'is_active' => true,
            'force_password_change' => false,
        ]);
        $pupil->update(['user_id' => $user->id]);
        $this->actingAs($user)->get('/portal/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('portal_context.level_code', 'primary')
                ->where('portal_context.learner_term', 'pupil'));
    }
}
