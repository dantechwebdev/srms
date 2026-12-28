<?php

namespace Tests\Unit\Services;

use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Services\StudentPortalAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class StudentPortalAccountServiceTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $primary;
    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->class = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);
    }

    public function test_level_admin_account_issuance_generates_one_time_credentials(): void
    {
        $student = Student::factory()->create(['status' => 'active', 'user_id' => null, 'school_level_id' => $this->primary->id, 'class_id' => $this->class->id]);
        $result = app(StudentPortalAccountService::class)->issue($student);

        $this->assertStringStartsWith('SRM-STU-', $result->loginId);
        $this->assertNotEmpty($result->temporaryPassword);
        $this->assertSame($result->loginId, $result->student->user->login_id);
        $this->assertSame(UserRole::Student, $result->student->user->role);
        $this->assertTrue($result->student->user->force_password_change);
        $this->assertTrue(Hash::check($result->temporaryPassword, $result->student->user->password));
        $this->assertNotSame($result->temporaryPassword, $result->student->user->password);
    }

    public function test_a_student_cannot_receive_a_second_portal_account(): void
    {
        $student = Student::factory()->create(['status' => 'active', 'user_id' => null, 'school_level_id' => $this->primary->id, 'class_id' => $this->class->id]);
        $service = app(StudentPortalAccountService::class);
        $service->issue($student);

        $this->expectException(InvalidArgumentException::class);
        $service->issue($student->fresh());
    }

    public function test_inactive_students_cannot_receive_portal_accounts(): void
    {
        $student = Student::factory()->create(['status' => 'archived', 'user_id' => null, 'school_level_id' => $this->primary->id, 'class_id' => $this->class->id]);

        $this->expectException(InvalidArgumentException::class);
        app(StudentPortalAccountService::class)->issue($student);
    }
}
