<?php

namespace Tests\Feature\Admissions;

use App\Enums\UserRole;
use App\Models\Admission;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdmissionAndTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolClass $class;
    private SchoolLevel $primary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => UserRole::LevelAdmin, 'is_active' => true, 'force_password_change' => false]);
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->class = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);
    }

    private function payload(): array
    {
        return [
            'first_name' => 'Ada', 'last_name' => 'Okafor', 'date_of_birth' => '2012-04-10',
            'gender' => 'female', 'intended_class_id' => $this->class->id,
            'guardian_name' => 'Chika Okafor', 'guardian_phone' => '+2348012345678',
            'guardian_relationship' => 'Mother', 'previous_school' => 'Bright Future School',
        ];
    }

    public function test_admin_can_submit_and_view_application_without_creating_student(): void
    {
        $this->actingAs($this->admin)->post('/admin/admissions', $this->payload());
        $admission = Admission::firstOrFail();
        $this->assertSame('pending', $admission->status);
        $this->assertStringStartsWith('ADM-APP-', $admission->reference_number);
        $this->assertDatabaseCount('students', 0);
        $this->actingAs($this->admin)->get('/admin/admissions/'.$admission->id)
            ->assertOk()->assertInertia(fn ($page) => $page->component('Admissions/Show'));
    }

    public function test_approval_creates_and_links_student_exactly_once(): void
    {
        $admission = Admission::create($this->payload() + [
            'reference_number' => 'ADM-APP-'.now()->year.'-9001', 'status' => 'pending',
        ]);
        $this->actingAs($this->admin)->post('/admin/admissions/'.$admission->id.'/decide', [
            'decision' => 'approve', 'notes' => 'Verified',
        ])->assertRedirect();
        $admission->refresh();
        $this->assertSame('admitted', $admission->status);
        $this->assertNotNull($admission->student_id);
        $this->assertDatabaseHas('students', ['id' => $admission->student_id, 'first_name' => 'Ada', 'class_id' => null, 'school_level_id' => $this->primary->id]);
        $this->actingAs($this->admin)->post('/admin/admissions/'.$admission->id.'/decide', ['decision' => 'approve'])
            ->assertSessionHasErrors('general');
        $this->assertDatabaseCount('students', 1);
    }

    public function test_application_without_class_cannot_be_approved(): void
    {
        $payload = $this->payload();
        $payload['intended_class_id'] = null;
        $admission = Admission::create($payload + ['school_level_id' => $this->primary->id, 'reference_number' => 'ADM-APP-'.now()->year.'-9002', 'status' => 'pending']);
        $this->actingAs($this->admin)->post('/admin/admissions/'.$admission->id.'/decide', ['decision' => 'approve'])
            ->assertSessionHasErrors('general');
        $this->assertSame('pending', $admission->fresh()->status);
        $this->assertDatabaseCount('students', 0);
    }

    public function test_rejected_application_cannot_later_be_approved(): void
    {
        $admission = Admission::create($this->payload() + ['reference_number' => 'ADM-APP-'.now()->year.'-9003', 'status' => 'pending']);
        $this->actingAs($this->admin)->post('/admin/admissions/'.$admission->id.'/decide', [
            'decision' => 'reject', 'notes' => 'Incomplete documents',
        ])->assertRedirect();
        $this->actingAs($this->admin)->post('/admin/admissions/'.$admission->id.'/decide', ['decision' => 'approve'])
            ->assertSessionHasErrors('general');
        $this->assertSame('rejected', $admission->fresh()->status);
        $this->assertDatabaseCount('students', 0);
    }

    public function test_submission_requires_valid_applicant_and_guardian_fields(): void
    {
        $this->actingAs($this->admin)->post('/admin/admissions', [])
            ->assertSessionHasErrors(['first_name', 'last_name', 'date_of_birth', 'gender', 'guardian_name', 'guardian_phone']);
    }

    public function test_teacher_cannot_access_admission_or_transfer_admin_screens(): void
    {
        $teacher = User::factory()->create(['role' => UserRole::Teacher, 'is_active' => true, 'force_password_change' => false]);
        $this->actingAs($teacher)->get('/admin/admissions')->assertForbidden();
        $this->actingAs($teacher)->get('/admin/transfers')->assertForbidden();
    }

    public function test_incoming_transfer_records_origin_and_updates_class(): void
    {
        $student = Student::factory()->create();
        $destination = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);
        $this->actingAs($this->admin)->post('/admin/transfers/incoming', [
            'student_id' => $student->id, 'other_school_name' => 'Unity College',
            'transfer_date' => now()->toDateString(), 'class_id' => $destination->id,
        ])->assertRedirect();
        $this->assertDatabaseHas('student_transfers', [
            'student_id' => $student->id, 'direction' => 'incoming',
            'other_school_name' => 'Unity College', 'class_id' => $destination->id,
        ]);
        $this->assertSame($destination->id, $student->fresh()->class_id);
    }

    public function test_outgoing_transfer_records_destination_changes_status_and_disables_portal_access(): void
    {
        $studentUser = User::factory()->create([
            'role' => UserRole::Student,
            'is_active' => true,
            'force_password_change' => false,
        ]);
        $student = Student::factory()->create(['user_id' => $studentUser->id]);

        $this->actingAs($this->admin)->post('/admin/transfers/outgoing', [
            'student_id' => $student->id, 'other_school_name' => 'New Horizons',
            'transfer_date' => now()->toDateString(),
        ])->assertRedirect();

        $this->assertDatabaseHas('student_transfers', ['student_id' => $student->id, 'direction' => 'outgoing']);
        $this->assertSame('transferred', $student->fresh()->status->value);
        $this->assertFalse($studentUser->fresh()->is_active);
    }

    public function test_returning_transferred_student_is_reactivated_by_incoming_transfer(): void
    {
        $studentUser = User::factory()->create([
            'role' => UserRole::Student,
            'is_active' => false,
            'force_password_change' => false,
        ]);
        $student = Student::factory()->create([
            'user_id' => $studentUser->id,
            'status' => 'transferred',
        ]);
        $destination = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);

        $this->actingAs($this->admin)->post('/admin/transfers/incoming', [
            'student_id' => $student->id,
            'other_school_name' => 'Returning from Unity College',
            'transfer_date' => now()->toDateString(),
            'class_id' => $destination->id,
        ])->assertRedirect();

        $this->assertSame('active', $student->fresh()->status->value);
        $this->assertSame($destination->id, $student->fresh()->class_id);
        $this->assertTrue($studentUser->fresh()->is_active);
    }

    public function test_transferred_student_cannot_be_transferred_out_again(): void
    {
        $student = Student::factory()->create(['status' => 'transferred']);
        $this->actingAs($this->admin)->post('/admin/transfers/outgoing', [
            'student_id' => $student->id, 'other_school_name' => 'Another School',
            'transfer_date' => now()->toDateString(),
        ])->assertSessionHasErrors('general');
        $this->assertDatabaseCount('student_transfers', 0);
    }

    public function test_transfer_request_validates_student_school_and_date(): void
    {
        $this->actingAs($this->admin)->post('/admin/transfers/outgoing', [
            'student_id' => 999999, 'other_school_name' => '', 'transfer_date' => 'not-a-date',
        ])->assertSessionHasErrors(['student_id', 'other_school_name', 'transfer_date']);
    }

    public function test_admin_can_start_review_and_withdraw_an_open_application(): void
    {
        $admission = Admission::create($this->payload() + [
            'reference_number' => 'ADM-APP-'.now()->year.'-9004', 'status' => 'pending',
        ]);

        $this->actingAs($this->admin)->post('/admin/admissions/'.$admission->id.'/review')->assertRedirect();
        $this->assertSame('under_review', $admission->fresh()->status);

        $this->actingAs($this->admin)->post('/admin/admissions/'.$admission->id.'/withdraw')->assertRedirect();
        $this->assertSame('withdrawn', $admission->fresh()->status);
    }

    public function test_admin_can_open_transfer_management_screen(): void
    {
        $this->actingAs($this->admin)->get('/admin/transfers')
            ->assertOk()->assertInertia(fn ($page) => $page->component('Transfers/Index'));
    }

}
