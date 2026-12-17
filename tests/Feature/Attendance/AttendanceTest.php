<?php

namespace Tests\Feature\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\UserRole;
use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'role'                  => UserRole::Admin,
            'is_active'             => true,
            'force_password_change' => false,
        ]);
    }

    private function makeClass(): SchoolClass
    {
        return SchoolClass::factory()->create();
    }

    private function makeStudents(SchoolClass $class, int $count = 3): \Illuminate\Database\Eloquent\Collection
    {
        return Student::factory()->count($count)->create([
            'class_id' => $class->id,
            'status'   => 'active',
        ]);
    }

    public function test_attendance_index_renders(): void
    {
        $response = $this->actingAs($this->admin)->get('/admin/attendance');
        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page->component('Attendance/Index'));
    }

    public function test_admin_can_record_attendance(): void
    {
        $class    = $this->makeClass();
        $students = $this->makeStudents($class);
        $date     = today()->toDateString();

        $entries = [];
        foreach ($students as $student) {
            $entries[$student->id] = ['status' => 'present', 'remarks' => null];
        }

        $response = $this->actingAs($this->admin)->post('/admin/attendance', [
            'class_id' => $class->id,
            'date'     => $date,
            'entries'  => $entries,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('attendances', [
            'class_id' => $class->id,
            'date'     => $date,
            'status'   => 'present',
        ]);
        $this->assertEquals($students->count(), Attendance::where('class_id', $class->id)->count());
    }

    public function test_recording_attendance_twice_updates_existing(): void
    {
        $class    = $this->makeClass();
        $students = $this->makeStudents($class, 1);
        $student  = $students->first();
        $date     = today()->toDateString();

        // First record — present
        $this->actingAs($this->admin)->post('/admin/attendance', [
            'class_id' => $class->id,
            'date'     => $date,
            'entries'  => [$student->id => ['status' => 'present']],
        ]);

        // Second record — absent (override)
        $this->actingAs($this->admin)->post('/admin/attendance', [
            'class_id' => $class->id,
            'date'     => $date,
            'entries'  => [$student->id => ['status' => 'absent']],
        ]);

        $this->assertEquals(1, Attendance::where('student_id', $student->id)->whereDate('date', $date)->count());
        $this->assertDatabaseHas('attendances', [
            'student_id' => $student->id,
            'date'       => $date,
            'status'     => 'absent',
        ]);
    }

    public function test_future_date_is_rejected(): void
    {
        $class   = $this->makeClass();
        $student = $this->makeStudents($class, 1)->first();
        $future  = now()->addDays(3)->toDateString();

        $response = $this->actingAs($this->admin)->post('/admin/attendance', [
            'class_id' => $class->id,
            'date'     => $future,
            'entries'  => [$student->id => ['status' => 'present']],
        ]);

        $response->assertSessionHasErrors('date');
    }

    public function test_admin_can_update_single_attendance_record(): void
    {
        $class      = $this->makeClass();
        $student    = $this->makeStudents($class, 1)->first();
        $attendance = Attendance::create([
            'student_id'  => $student->id,
            'class_id'    => $class->id,
            'date'        => today()->toDateString(),
            'status'      => AttendanceStatus::Present,
            'recorded_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->put("/admin/attendance/{$attendance->id}", [
            'status'  => 'absent',
            'remarks' => 'Sick',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('attendances', [
            'id'      => $attendance->id,
            'status'  => 'absent',
            'remarks' => 'Sick',
        ]);
    }

    public function test_class_teacher_can_record_attendance_for_an_assigned_class(): void
    {
        $teacherUser = User::factory()->teacher()->create([
            'is_active' => true, 'force_password_change' => false,
        ]);
        $teacher = Teacher::factory()->create(['user_id' => $teacherUser->id]);
        $class = $this->makeClass();
        $students = $this->makeStudents($class);
        $date = today()->toDateString();

        DB::table('teacher_classes')->insert([
            'teacher_id' => $teacher->id,
            'class_id' => $class->id,
            'is_class_teacher' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $entries = [];
        foreach ($students as $student) {
            $entries[$student->id] = ['status' => 'present'];
        }

        $response = $this->actingAs($teacherUser)->post('/teacher/attendance', [
            'class_id' => $class->id,
            'date' => $date,
            'entries' => $entries,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseCount('attendances', $students->count());
    }

    public function test_student_cannot_record_attendance(): void
    {
        $studentUser = User::factory()->student()->create([
            'is_active' => true, 'force_password_change' => false,
        ]);

        $response = $this->actingAs($studentUser)->post('/admin/attendance', [
            'class_id' => 1,
            'date'     => today()->toDateString(),
            'entries'  => [],
        ]);

        $response->assertStatus(403);
    }

    public function test_class_report_renders(): void
    {
        $class    = $this->makeClass();
        $students = $this->makeStudents($class);

        foreach ($students as $s) {
            Attendance::create([
                'student_id' => $s->id, 'class_id' => $class->id,
                'date'       => today()->toDateString(),
                'status'     => AttendanceStatus::Present,
            ]);
        }

        $response = $this->actingAs($this->admin)->get('/admin/attendance/reports/class?' . http_build_query([
            'class_id' => $class->id,
            'from'     => today()->subDays(7)->toDateString(),
            'to'       => today()->toDateString(),
        ]));

        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page->component('Attendance/ClassReport'));
    }

    public function test_student_report_renders(): void
    {
        $class   = $this->makeClass();
        $student = $this->makeStudents($class, 1)->first();

        Attendance::create([
            'student_id' => $student->id, 'class_id' => $class->id,
            'date'       => today()->toDateString(),
            'status'     => AttendanceStatus::Present,
        ]);

        $response = $this->actingAs($this->admin)->get("/admin/attendance/reports/student/{$student->id}?" . http_build_query([
            'from' => today()->subDays(7)->toDateString(),
            'to'   => today()->toDateString(),
        ]));

        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page->component('Attendance/StudentReport'));
    }
}
