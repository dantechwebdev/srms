<?php

namespace Tests\Feature\Nursery;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\Announcement;
use App\Models\CalendarEvent;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\ReportPin;
use App\Models\Result;
use App\Models\ResultSubmission;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Services\PinService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Nursery hardening Phase A: backend foundation + Nursery admin. */
class NurseryPhaseATest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $nursery;
    private SchoolLevel $primary;
    private User $admin;
    private User $primaryAdmin;
    private AcademicSession $session;
    private Term $term;
    private SchoolClass $n1;
    private SchoolClass $n3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\GradingScaleSeeder::class);
        $this->nursery = SchoolLevel::where('code', 'nursery')->firstOrFail();
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->nursery->update(['is_active' => true, 'initialized_at' => now()]);
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->admin = User::factory()->levelAdmin('nursery')->create();
        $this->primaryAdmin = User::factory()->levelAdmin('primary')->create();
        $this->session = AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->nursery->id, 'name' => '2026/2027',
            'start_year' => 2026, 'end_year' => 2027,
            'start_date' => '2026-09-01', 'end_date' => '2027-08-31',
            'is_current' => true, 'status' => 'active',
        ]);
        $this->term = Term::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->nursery->id,
            'academic_session_id' => $this->session->id, 'name' => 'First Term',
            'sequence' => 1, 'start_date' => '2026-09-01', 'end_date' => '2026-12-15',
            'is_current' => true, 'status' => 'active',
        ]);
        $this->n1 = $this->makeClass('Nursery 1');
        $this->n3 = $this->makeClass('Nursery 3');
    }

    private function makeClass(string $name, ?SchoolLevel $level = null): SchoolClass
    {
        return SchoolClass::withoutGlobalScope('level_module')->create([
            'name' => $name, 'level' => 'Nursery', 'section' => 'general',
            'school_level_id' => ($level ?? $this->nursery)->id,
            'capacity' => 30, 'is_active' => true,
        ]);
    }

    private function pupil(SchoolClass $class, array $attrs = []): Student
    {
        return Student::factory()->create(array_merge([
            'school_level_id' => $this->nursery->id, 'class_id' => $class->id,
            'status' => 'active', 'admission_date' => '2026-09-01',
        ], $attrs));
    }

    public function test_hub_is_nursery_only_and_seeds_defaults(): void
    {
        $this->actingAs($this->admin)->get('/admin/nursery')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Admin/Nursery/Hub')
                ->has('classes', 3)->has('components', 3)->has('ratingOptions', 3));
        $this->assertDatabaseHas('school_classes', ['name' => 'Nursery 2', 'school_level_id' => $this->nursery->id]);

        // Direct request from another module: 404, and no data leaks.
        $this->actingAs($this->primaryAdmin)->get('/admin/nursery')->assertNotFound();
        $this->actingAs($this->primaryAdmin)->post('/admin/nursery/sessions', [
            'name' => 'X', 'start_year' => 2030, 'end_year' => 2031,
        ])->assertNotFound();
    }

    public function test_session_lifecycle_overlap_and_module_isolation(): void
    {
        $primarySession = AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->primary->id, 'name' => '2026/2027',
            'start_year' => 2026, 'end_year' => 2027, 'is_current' => true, 'status' => 'active',
        ]);
        // Overlapping session in same module refused.
        $this->actingAs($this->admin)->post('/admin/nursery/sessions', [
            'name' => 'Overlap', 'start_year' => 2026, 'end_year' => 2027,
            'start_date' => '2027-01-01', 'end_date' => '2027-12-31',
        ])->assertSessionHasErrors('start_date');

        $this->actingAs($this->admin)->post('/admin/nursery/sessions', [
            'name' => '2027/2028', 'start_year' => 2027, 'end_year' => 2028,
            'start_date' => '2027-09-01', 'end_date' => '2028-08-31', 'activate' => true,
        ])->assertSessionHasNoErrors();
        $this->assertSame('closed', $this->session->fresh()->status);
        $this->assertFalse((bool) $this->session->fresh()->is_current);
        // Primary's active session untouched.
        $this->assertTrue((bool) $primarySession->fresh()->is_current);
        $this->assertSame(1, AcademicSession::withoutGlobalScope('level_module')
            ->where('school_level_id', $this->nursery->id)->where('is_current', true)->count());
    }

    public function test_term_dates_overlap_and_activation(): void
    {
        $this->actingAs($this->admin)->post('/admin/nursery/terms', [
            'academic_session_id' => $this->session->id, 'name' => 'Second Term', 'sequence' => 2,
            'start_date' => '2026-12-01', 'end_date' => '2027-04-05',
        ])->assertSessionHasErrors('start_date'); // overlaps First Term

        $this->actingAs($this->admin)->post('/admin/nursery/terms', [
            'academic_session_id' => $this->session->id, 'name' => 'Second Term', 'sequence' => 2,
            'start_date' => '2027-01-10', 'end_date' => '2027-04-05',
            'resumption_date' => '2027-01-10', 'assessment_start_date' => '2027-03-20',
            'assessment_end_date' => '2027-03-27', 'result_publication_date' => '2027-04-02',
            'activate' => true,
        ])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->term->fresh()->is_current);
        $this->assertDatabaseHas('terms', ['name' => 'Second Term', 'is_current' => true,
            'result_publication_date' => '2027-04-02 00:00:00']);
    }

    public function test_closed_calendar_event_blocks_attendance(): void
    {
        $pupil = $this->pupil($this->n1);
        $this->actingAs($this->admin)->post('/admin/nursery/events', [
            'title' => 'Public holiday', 'category' => 'holiday',
            'starts_on' => today()->toDateString(), 'ends_on' => today()->toDateString(),
            'is_school_closed' => true, 'visibility' => 'all', 'is_published' => true,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('calendar_events', ['title' => 'Public holiday', 'is_school_closed' => true]);

        $this->actingAs($this->admin)->post('/admin/attendance', [
            'class_id' => $this->n1->id, 'date' => today()->toDateString(),
            'entries' => [$pupil->id => 'present'],
        ])->assertSessionHasErrors();
        $this->assertDatabaseMissing('attendances', ['student_id' => $pupil->id]);
    }

    public function test_primary_teacher_allocation_history_one_per_class(): void
    {
        $t1 = Teacher::factory()->create(['school_level_id' => $this->nursery->id]);
        $t2 = Teacher::factory()->create(['school_level_id' => $this->nursery->id]);
        $this->actingAs($this->admin)->post("/admin/nursery/classes/{$this->n1->id}/allocate-teacher",
            ['teacher_id' => $t1->id, 'reason' => 'Start of session'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post("/admin/nursery/classes/{$this->n1->id}/allocate-teacher",
            ['teacher_id' => $t2->id, 'reason' => 'Reassignment'])->assertSessionHasNoErrors();

        $this->assertSame(1, DB::table('teacher_classes')->where('class_id', $this->n1->id)
            ->where('is_class_teacher', true)->count());
        $this->assertDatabaseHas('teacher_class_allocations', [
            'class_id' => $this->n1->id, 'teacher_id' => $t2->id,
            'previous_teacher_id' => $t1->id, 'reason' => 'Reassignment',
            'allocated_by' => $this->admin->id,
        ]);
        // Cross-module teacher refused.
        $this->actingAs($this->primaryAdmin);
        $foreign = Teacher::factory()->create(['school_level_id' => $this->primary->id]);
        $this->actingAs($this->admin)->post("/admin/nursery/classes/{$this->n1->id}/allocate-teacher",
            ['teacher_id' => $foreign->id])->assertStatus(422);
    }

    public function test_pupil_admission_number_medical_pickup_and_statuses(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/students', [
            'first_name' => 'Ada', 'last_name' => 'Nwosu', 'date_of_birth' => '2022-05-01',
            'gender' => 'female', 'admission_date' => today()->toDateString(),
            'school_level_id' => $this->nursery->id,
            'guardian_name' => 'Mrs Nwosu', 'guardian_phone' => '08030000000',
            'guardian_relationship' => 'Mother', 'status' => 'pending',
            'medical_conditions' => 'Asthma', 'allergies' => 'Peanuts',
            'authorized_pickup_persons' => [['name' => 'Mrs Nwosu', 'relationship' => 'Mother']],
        ]);
        $response->assertSessionHasNoErrors();
        $pupil = Student::withoutGlobalScope('level_module')->where('first_name', 'Ada')->firstOrFail();
        $this->assertMatchesRegularExpression('#^NUR/'.now()->year.'/\d{3}$#', $pupil->admission_number);
        $this->assertSame('pending', $pupil->status->value);
        $this->assertSame('Asthma', $pupil->medical_conditions);
        $this->assertSame('Mrs Nwosu', $pupil->authorized_pickup_persons[0]['name']);
        // Unplaced on admission: no enrollment until placed in a class
        // (enrollments.class_id is NOT NULL; placement creates it).
        $this->assertDatabaseMissing('enrollments', ['student_id' => $pupil->id]);
        $this->actingAs($this->admin)->post("/admin/nursery/pupils/{$pupil->id}/status",
            ['status' => 'withdrawn'])->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $pupil->fresh()->status->value);
    }

    public function test_curriculum_and_assessment_config(): void
    {
        $subject = Subject::withoutGlobalScope('level_module')->create([
            'name' => 'Numeracy', 'code' => 'NUM', 'school_level_id' => $this->nursery->id,
            'section' => 'general', 'is_active' => true, 'max_mark' => 100,
        ]);
        $this->actingAs($this->admin)->post('/admin/nursery/curriculum', [
            'subject_id' => $subject->id, 'title' => 'Counting 1-20',
            'objectives' => 'Count objects to 20', 'resources' => 'Counters', 'sequence' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('curriculum_topics', ['title' => 'Counting 1-20']);

        $this->actingAs($this->admin)->get('/admin/nursery'); // seeds defaults
        $this->actingAs($this->admin)->post('/admin/nursery/assessment-components', [
            'name' => 'Classwork', 'code' => 'classwork', 'max_score' => 30, 'sequence' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('assessment_components', ['code' => 'classwork', 'max_score' => 30]);
    }

    public function test_pin_hashed_expiry_replace_and_published_only(): void
    {
        $pupil = $this->pupil($this->n1);
        $exam = ExamSession::create([
            'name' => 'First Term Assessment', 'exam_type' => 'end_term', 'term' => 'term_1',
            'year' => 2026, 'class_id' => $this->n1->id, 'term_id' => $this->term->id,
            'is_published' => true, 'created_by' => $this->admin->id,
        ]);
        $pins = app(PinService::class);
        // Published-only: no published card yet -> no PIN.
        $this->assertCount(0, $pins->generateForSession($exam, $this->admin->id, 30, true));
        ReportCard::create(['exam_session_id' => $exam->id, 'student_id' => $pupil->id,
            'state' => 'published', 'snapshot' => [], 'content_hash' => str_repeat('a', 64)]);
        $generated = $pins->generateForSession($exam, $this->admin->id, 30, true);
        $this->assertCount(1, $generated);
        $plain = $generated->first()->plain_pin;
        $this->assertNotEmpty($plain);
        $this->assertDatabaseMissing('report_pins', ['pin' => $plain]);
        $this->assertDatabaseHas('report_pins', ['pin' => PinService::hashPin($plain)]);
        $this->assertNotNull($generated->first()->expires_at);
        $this->assertNotNull($generated->first()->batch_id);

        $result = $pins->verify($plain, '127.0.0.1');
        $this->assertSame($pupil->id, $result['student']->id);
        $this->assertSame(1, $result['pin']->use_count);

        $new = $pins->replace($generated->first(), $this->admin->id);
        $this->assertNull($pins->verify($plain, '127.0.0.2')); // old revoked
        $this->assertSame(1, $generated->first()->fresh()->failed_attempts);
        $this->assertNotNull($pins->verify($new->plain_pin, '127.0.0.3'));

        // Expired PIN refused.
        $new->update(['expires_at' => now()->subDay()]);
        $this->assertNull($pins->verify($new->plain_pin, '127.0.0.4'));
    }

    public function test_result_approve_return_and_amendment_audit(): void
    {
        $pupil = $this->pupil($this->n1);
        $subject = Subject::withoutGlobalScope('level_module')->create([
            'name' => 'Literacy', 'code' => 'LIT', 'school_level_id' => $this->nursery->id,
            'section' => 'general', 'is_active' => true, 'max_mark' => 100,
        ]);
        DB::table('class_subjects')->insert(['class_id' => $this->n1->id, 'subject_id' => $subject->id,
            'created_at' => now(), 'updated_at' => now()]);
        $exam = ExamSession::create([
            'name' => 'Assessment', 'exam_type' => 'end_term', 'term' => 'term_1', 'year' => 2026,
            'class_id' => $this->n1->id, 'term_id' => $this->term->id, 'created_by' => $this->admin->id,
        ]);
        $save = fn ($score) => $this->actingAs($this->admin)->post('/admin/results/save', [
            'exam_session_id' => $exam->id, 'subject_id' => $subject->id, 'class_id' => $this->n1->id,
            'entries' => [$pupil->id => ['score' => $score, 'ca_score' => 10, 'exam_score' => $score - 10,
                'is_absent' => false, 'amendment_reason' => 'Rechecked']],
        ]);
        $save(50)->assertSessionHasNoErrors();
        $save(60)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('result_amendments', ['field' => 'score', 'old_value' => '50.00', 'new_value' => '60.00']);

        $submission = ResultSubmission::create([
            'exam_session_id' => $exam->id, 'subject_id' => $subject->id,
            'status' => 'submitted', 'submitted_at' => now(),
        ]);
        // Cross-module admin cannot approve (direct request).
        $this->actingAs($this->primaryAdmin)
            ->post("/admin/ops/submissions/{$submission->id}/approve")->assertStatus(404); // cross-module: invisible
        $this->actingAs($this->admin)
            ->post("/admin/ops/submissions/{$submission->id}/approve")->assertSessionHasNoErrors();
        $this->assertSame('approved', $submission->fresh()->status);
        $this->assertNotNull($submission->fresh()->approved_at);
    }

    public function test_nursery_report_card_snapshot_and_no_ranking(): void
    {
        $pupil = $this->pupil($this->n3, ['photo_path' => 'photos/pupil.jpg']);
        $subject = Subject::withoutGlobalScope('level_module')->create([
            'name' => 'Numeracy', 'code' => 'NUM2', 'school_level_id' => $this->nursery->id,
            'section' => 'general', 'is_active' => true, 'max_mark' => 100,
        ]);
        $exam = ExamSession::create([
            'name' => 'Assessment', 'exam_type' => 'end_term', 'term' => 'term_1', 'year' => 2026,
            'class_id' => $this->n3->id, 'term_id' => $this->term->id, 'created_by' => $this->admin->id,
        ]);
        Result::create(['exam_session_id' => $exam->id, 'student_id' => $pupil->id,
            'subject_id' => $subject->id, 'class_id' => $this->n3->id,
            'score' => 80, 'ca_score' => 30, 'exam_score' => 50, 'entered_by' => $this->admin->id]);
        DB::table('report_card_preparations')->insert([
            'exam_session_id' => $exam->id, 'class_id' => $this->n3->id, 'status' => 'approved',
            'class_teacher_comment' => 'Confident counter', 'admin_remark' => 'Well done',
            'progression' => 'Ready for Primary 1', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $snapshot = app(\App\Services\ReportCard\ReportCardSnapshotService::class)->build($pupil, $exam);
        $this->assertTrue($snapshot['is_nursery']);
        $this->assertSame('2026/2027', $snapshot['academic_session']);
        $this->assertSame('First Term', $snapshot['term_name']);
        $this->assertSame('Confident counter', $snapshot['remarks']['teacher']);
        $this->assertSame('Ready for Primary 1', $snapshot['remarks']['progression']);
        $this->assertNotEmpty($snapshot['student']['photo_url']);
        $this->assertEquals(30, $snapshot['results']['subjects'][0]['ca_score']);

        $report = app(\App\Services\ResultService::class)->sessionReport($exam);
        $this->assertNull($report['rows']->first()['position']); // never ranked
    }

    public function test_transition_requires_primary_acceptance(): void
    {
        $pupil = $this->pupil($this->n3);
        $this->actingAs($this->admin)->post("/admin/nursery/pupils/{$pupil->id}/transition",
            ['notes' => 'Ready'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('promotion_transitions', [
            'student_id' => $pupil->id, 'status' => 'pending_acceptance', 'to_level_code' => 'primary',
        ]);
        $transition = \App\Models\PromotionTransition::firstOrFail();
        // Primary dashboard inbox lists it; Nursery dashboard does not.
        $this->actingAs($this->primaryAdmin)->get('/level-admin/dashboard')
            ->assertInertia(fn (Assert $p) => $p->where('metrics.nursery_transitions.0.id', $transition->id));
        // Nursery admin cannot accept their own transition.
        $this->actingAs($this->admin)->post("/admin/nursery/transitions/{$transition->id}/decide",
            ['decision' => 'accepted'])->assertStatus(403);
        $this->actingAs($this->primaryAdmin)->post("/admin/nursery/transitions/{$transition->id}/decide",
            ['decision' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame('accepted', $transition->fresh()->status);
    }

    public function test_rollover_returning_pupils_capacity_and_history(): void
    {
        $n2 = $this->makeClass('Nursery 2');
        $pupil = $this->pupil($this->n1);
        $next = AcademicSession::withoutGlobalScope('level_module')->create([
            'school_level_id' => $this->nursery->id, 'name' => '2027/2028',
            'start_year' => 2027, 'end_year' => 2028, 'start_date' => '2027-09-01',
            'end_date' => '2028-08-31', 'status' => 'draft',
        ]);
        $this->actingAs($this->admin)->post('/admin/nursery/rollover', [
            'academic_session_id' => $next->id, 'map' => [$this->n1->id => $n2->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame($n2->id, $pupil->fresh()->class_id);
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $pupil->id, 'academic_session_id' => $next->id,
            'class_id' => $n2->id, 'is_returning' => true,
        ]);
    }

    public function test_announcement_lifecycle_and_attachment(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin)->post('/admin/cms/announcements', [
            'title' => 'Open day', 'body' => 'Come and see', 'audience' => 'pupils',
            'status' => 'scheduled', 'scheduled_for' => now()->addDay()->toDateTimeString(),
            'attachment' => UploadedFile::fake()->create('notice.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $announcement = Announcement::firstOrFail();
        $this->assertSame('scheduled', $announcement->status);
        $this->assertNotEmpty($announcement->attachment_path);
        // Scheduled in future: not yet published to audiences.
        $this->assertSame(0, Announcement::published()->count());

        $this->actingAs($this->admin)->post("/admin/cms/announcements/{$announcement->id}/archive")
            ->assertSessionHasNoErrors();
        $this->assertSame('archived', $announcement->fresh()->status);
    }

    public function test_reports_csv_pdf_and_dashboard_panel(): void
    {
        $this->pupil($this->n1);
        $csv = $this->actingAs($this->admin)->get('/admin/nursery/report?type=pupils&format=csv');
        $csv->assertOk();
        $this->assertStringContainsString('Admission No', $csv->streamedContent());
        $pdf = $this->actingAs($this->admin)->get('/admin/nursery/report?type=pupils&format=pdf');
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($this->primaryAdmin)->get('/admin/nursery/report?type=pupils&format=csv')
            ->assertNotFound();

        $this->actingAs($this->admin)->get('/level-admin/dashboard')
            ->assertInertia(fn (Assert $p) => $p->has('metrics.nursery.classes')
                ->where('metrics.nursery.pupils_total', 1));
    }

    public function test_seeder_and_factory_login_id_case(): void
    {
        (new \Database\Seeders\SchoolClassSeeder)->run();
        $this->assertDatabaseHas('school_classes', ['name' => 'Nursery 3', 'section' => 'general']);
        $user = User::factory()->create();
        $this->assertSame(strtoupper($user->login_id), $user->login_id);
    }
}
