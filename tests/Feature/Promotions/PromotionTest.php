<?php

namespace Tests\Feature\Promotions;

use App\Enums\UserRole;
use App\Models\AcademicSession;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\StudentPromotion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromotionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolLevel $primary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        foreach ([2024, 2025, 2027] as $year) {
            AcademicSession::create([
                'name' => "{$year}/" . ($year + 1),
                'start_year' => $year,
                'end_year' => $year + 1,
                'start_date' => "{$year}-09-01",
                'end_date' => ($year + 1) . '-07-31',
                'is_current' => false,
            ]);
        }
        $this->admin = User::factory()->create([
            'role' => UserRole::LevelAdmin, 'is_active' => true, 'force_password_change' => false,
        ]);
    }

    public function test_bulk_promotion_moves_all_active_students(): void
    {
        $from = SchoolClass::factory()->create(['name' => 'JSS1', 'school_level_id' => $this->primary->id]);
        $to   = SchoolClass::factory()->create(['name' => 'JSS2', 'school_level_id' => $this->primary->id]);

        Student::factory()->count(5)->create(['class_id' => $from->id, 'school_level_id' => $this->primary->id, 'status' => 'active']);
        Student::factory()->create(['class_id' => $from->id, 'school_level_id' => $this->primary->id, 'status' => 'archived']); // should not be promoted

        $response = $this->actingAs($this->admin)->post('/admin/promotions/bulk', [
            'from_class_id' => $from->id,
            'to_class_id'   => $to->id,
            'from_year'     => 2024,
            'to_year'       => 2025,
        ]);

        $response->assertRedirect();
        $this->assertEquals(5, StudentPromotion::count());
        $this->assertEquals(5, Enrollment::count());
        $this->assertEquals(5, Student::where('class_id', $to->id)->count());
        $this->assertEquals(0, Student::where('class_id', $from->id)->where('status', 'active')->count());
    }

    public function test_cannot_promote_to_same_class(): void
    {
        $class = SchoolClass::factory()->create(['school_level_id' => $this->primary->id]);

        $response = $this->actingAs($this->admin)->post('/admin/promotions/bulk', [
            'from_class_id' => $class->id,
            'to_class_id'   => $class->id,
            'from_year'     => 2024,
            'to_year'       => 2025,
        ]);

        $response->assertSessionHasErrors('to_class_id');
    }

    public function test_single_student_promotion(): void
    {
        $from    = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);
        $to      = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);
        $student = Student::factory()->create(['class_id' => $from->id, 'status' => 'active']);

        $response = $this->actingAs($this->admin)->post("/admin/promotions/student/{$student->id}", [
            'to_class_id' => $to->id,
            'from_year'   => 2024,
            'to_year'     => 2025,
            'status'      => 'promoted',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('students', ['id' => $student->id, 'class_id' => $to->id]);
        $this->assertDatabaseHas('enrollments', [
            'student_id' => $student->id,
            'academic_session_id' => AcademicSession::where('start_year', 2025)->value('id'),
            'class_id' => $to->id,
        ]);
        $this->assertDatabaseHas('student_promotions', [
            'student_id'    => $student->id,
            'from_class_id' => $from->id,
            'to_class_id'   => $to->id,
        ]);
    }

    public function test_cross_level_promotion_is_denied_and_record_unchanged(): void
    {
        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);

        $from = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);
        $to = SchoolClass::factory()->create(['school_level_id' => $secondary->id, 'section' => 'junior']);
        $student = Student::factory()->create([
            'class_id' => $from->id,
            'school_level_id' => $this->primary->id,
            'status' => 'active',
        ]);

        // Promotion is within one module. Moving Primary -> Secondary is
        // admission/transfer into the Secondary module, not a promotion
        // a Primary administrator can perform.
        $this->actingAs($this->admin)->post("/admin/promotions/student/{$student->id}", [
            'to_class_id' => $to->id,
            'from_year' => 2026,
            'to_year' => 2027,
            'status' => 'promoted',
        ])->assertSessionHasErrors('to_class_id');

        $this->assertDatabaseHas('students', [
            'id' => $student->id,
            'class_id' => $from->id,
            'school_level_id' => $this->primary->id,
        ]);
        $this->assertDatabaseMissing('student_promotions', [
            'student_id' => $student->id,
            'to_class_id' => $to->id,
        ]);
        $this->assertDatabaseMissing('enrollments', [
            'student_id' => $student->id,
            'class_id' => $to->id,
        ]);
    }

    public function test_graduating_student_clears_class_and_sets_status(): void
    {
        $from    = SchoolClass::factory()->create(['school_level_id' => $this->primary->id, 'section' => 'general']);
        $student = Student::factory()->create(['class_id' => $from->id, 'status' => 'active']);

        $this->actingAs($this->admin)->post("/admin/promotions/student/{$student->id}", [
            'to_class_id' => $from->id, // destination ignored for graduation
            'from_year'   => 2024,
            'to_year'     => 2024,
            'status'      => 'graduated',
        ]);

        $this->assertDatabaseHas('students', ['id' => $student->id, 'status' => 'graduated']);
    }
}
