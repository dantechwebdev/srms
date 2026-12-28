<?php

namespace Tests\Feature\LevelModules;

use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TimetableEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SecondaryTimetableTest extends TestCase
{
    use RefreshDatabase;

    private SchoolLevel $secondary;
    private SchoolLevel $primary;
    private SchoolLevel $nursery;
    private User $secondaryAdmin;
    private User $primaryAdmin;
    private User $nurseryAdmin;
    private SchoolClass $jss;
    private SchoolClass $sss;
    private Subject $jssMaths;
    private Subject $jssEnglish;
    private Subject $sssMaths;
    private Teacher $bothSectionsTeacher;
    private Teacher $juniorOnlyTeacher;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['secondary', 'primary', 'nursery'] as $code) {
            $this->{$code} = SchoolLevel::where('code', $code)->firstOrFail();
            $this->{$code}->update(['is_active' => true, 'initialized_at' => now()]);
        }

        $this->secondaryAdmin = $this->makeUser(UserRole::LevelAdmin, $this->secondary);
        $this->primaryAdmin = $this->makeUser(UserRole::LevelAdmin, $this->primary);
        $this->nurseryAdmin = $this->makeUser(UserRole::LevelAdmin, $this->nursery);

        $this->jss = SchoolClass::factory()->create([
            'name' => 'JSS 1', 'school_level_id' => $this->secondary->id, 'section' => 'junior',
        ]);
        $this->sss = SchoolClass::factory()->create([
            'name' => 'SSS 1', 'school_level_id' => $this->secondary->id, 'section' => 'senior',
        ]);
        $this->jssMaths = Subject::factory()->create([
            'name' => 'Mathematics', 'code' => 'MTH-J', 'school_level_id' => $this->secondary->id, 'section' => 'junior',
        ]);
        $this->jssEnglish = Subject::factory()->create([
            'name' => 'English Language', 'code' => 'ENG-J', 'school_level_id' => $this->secondary->id, 'section' => 'junior',
        ]);
        $this->sssMaths = Subject::factory()->create([
            'name' => 'Mathematics', 'code' => 'MTH-S', 'school_level_id' => $this->secondary->id, 'section' => 'senior',
        ]);

        $this->bothSectionsTeacher = $this->makeTeacher('Ada', 'Both', ['junior', 'senior']);
        $this->juniorOnlyTeacher = $this->makeTeacher('Junior', 'Only', ['junior']);
    }

    private function makeUser(UserRole $role, SchoolLevel $level): User
    {
        return User::factory()->create([
            'role' => $role, 'school_level_id' => $level->id,
            'is_active' => true, 'force_password_change' => false,
        ]);
    }

    private function makeTeacher(string $first, string $last, array $sections): Teacher
    {
        $teacher = Teacher::factory()->create([
            'first_name' => $first, 'last_name' => $last,
            'school_level_id' => $this->secondary->id,
        ]);
        foreach ($sections as $section) {
            DB::table('teacher_level_eligibilities')->insert([
                'teacher_id' => $teacher->id, 'school_level_id' => $this->secondary->id,
                'section' => $section, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $teacher;
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'class_id' => $this->jss->id,
            'subject_id' => $this->jssMaths->id,
            'teacher_id' => $this->bothSectionsTeacher->id,
            'day_of_week' => 1,
            'period_label' => 'Period 1',
            'start_time' => '08:00',
            'end_time' => '08:40',
        ], $overrides);
    }

    public function test_admin_crud_and_weekly_grid_views(): void
    {
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/timetable', $this->payload())->assertRedirect();
        $entry = TimetableEntry::firstOrFail();
        $this->assertSame($this->secondary->id, $entry->school_level_id);

        // Class grid (default) and teacher grid both carry the lesson.
        $this->actingAs($this->secondaryAdmin)->get('/admin/timetable')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Timetable/Index')
                ->where('view', 'class')
                ->where('selected_class_id', $this->jss->id)
                ->has('entries', 1)
                ->where('entries.0.subject.name', 'Mathematics')
                ->where('entries.0.teacher.full_name', 'Ada Both')
                ->where('entries.0.day_name', 'Monday')
                ->where('entries.0.start_time', '08:00'));

        $this->actingAs($this->secondaryAdmin)
            ->get("/admin/timetable?view=teacher&teacher_id={$this->bothSectionsTeacher->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('view', 'teacher')
                ->has('entries', 1)
                ->where('entries.0.class.name', 'JSS 1'));

        // Update moves the lesson; delete removes it.
        $this->actingAs($this->secondaryAdmin)
            ->put("/admin/timetable/{$entry->id}", $this->payload([
                'day_of_week' => 2, 'start_time' => '09:00', 'end_time' => '09:40', 'period_label' => 'Period 2',
            ]))->assertRedirect();
        $this->assertDatabaseHas('timetable_entries', [
            'id' => $entry->id, 'day_of_week' => 2, 'period_label' => 'Period 2',
        ]);

        $this->actingAs($this->secondaryAdmin)
            ->delete("/admin/timetable/{$entry->id}")->assertRedirect();
        $this->assertDatabaseCount('timetable_entries', 0);
    }

    public function test_teacher_and_class_conflicts_are_named_and_adjacent_periods_pass(): void
    {
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/timetable', $this->payload())->assertRedirect();

        // Teacher double-booked: same teacher, another class, overlapping.
        $response = $this->actingAs($this->secondaryAdmin)->post('/admin/timetable', $this->payload([
            'class_id' => $this->sss->id, 'subject_id' => $this->sssMaths->id,
            'start_time' => '08:20', 'end_time' => '09:00',
        ]));
        $response->assertSessionHasErrors('teacher_id');
        $this->assertStringContainsString(
            'Ada Both already teaches Mathematics to JSS 1, 08:00–08:40',
            session('errors')->first('teacher_id'),
        );

        // Class double-booked: same class, another teacher/subject, overlapping.
        $response = $this->actingAs($this->secondaryAdmin)->post('/admin/timetable', $this->payload([
            'subject_id' => $this->jssEnglish->id, 'teacher_id' => $this->juniorOnlyTeacher->id,
            'start_time' => '08:30', 'end_time' => '09:10',
        ]));
        $response->assertSessionHasErrors('class_id');
        $this->assertStringContainsString(
            'JSS 1 already has Mathematics with Ada Both, 08:00–08:40',
            session('errors')->first('class_id'),
        );
        $this->assertDatabaseCount('timetable_entries', 1);

        // Adjacent period (starts exactly when the first ends) is fine,
        // and the same slot on another day is fine.
        $this->actingAs($this->secondaryAdmin)->post('/admin/timetable', $this->payload([
            'subject_id' => $this->jssEnglish->id, 'teacher_id' => $this->juniorOnlyTeacher->id,
            'period_label' => 'Period 2', 'start_time' => '08:40', 'end_time' => '09:20',
        ]))->assertSessionHasNoErrors();
        $this->actingAs($this->secondaryAdmin)->post('/admin/timetable', $this->payload([
            'day_of_week' => 2,
        ]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('timetable_entries', 3);

        // Updating an entry onto its own slot passes; onto a clash fails.
        $adjacent = TimetableEntry::where('period_label', 'Period 2')->firstOrFail();
        $this->actingAs($this->secondaryAdmin)
            ->put("/admin/timetable/{$adjacent->id}", $this->payload([
                'subject_id' => $this->jssEnglish->id, 'teacher_id' => $this->juniorOnlyTeacher->id,
                'period_label' => 'Period 2', 'start_time' => '08:40', 'end_time' => '09:20',
            ]))->assertSessionHasNoErrors();
        $this->actingAs($this->secondaryAdmin)
            ->put("/admin/timetable/{$adjacent->id}", $this->payload([
                'subject_id' => $this->jssEnglish->id, 'teacher_id' => $this->juniorOnlyTeacher->id,
                'start_time' => '08:10', 'end_time' => '08:50',
            ]))->assertSessionHasErrors('class_id');
    }

    public function test_cross_module_denial_and_eligibility(): void
    {
        // Foreign-module records first (creating them while acting as
        // the Secondary administrator would itself be refused).
        $primaryClass = SchoolClass::factory()->create([
            'name' => 'Primary 4', 'school_level_id' => $this->primary->id, 'section' => 'general',
        ]);
        $primarySubject = Subject::factory()->create([
            'name' => 'Primary Maths', 'code' => 'PMTH', 'school_level_id' => $this->primary->id, 'section' => 'general',
        ]);
        $primaryTeacher = Teacher::factory()->create(['school_level_id' => $this->primary->id]);

        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/timetable', $this->payload())->assertRedirect();
        $entry = TimetableEntry::firstOrFail();

        // Nursery/Primary administrators: page and every write are 404.
        foreach ([$this->primaryAdmin, $this->nurseryAdmin] as $admin) {
            $this->actingAs($admin)->get('/admin/timetable')->assertNotFound();
            $this->actingAs($admin)->post('/admin/timetable', $this->payload())->assertNotFound();
            $this->actingAs($admin)
                ->put("/admin/timetable/{$entry->id}", $this->payload(['day_of_week' => 3]))
                ->assertNotFound();
            $this->actingAs($admin)->delete("/admin/timetable/{$entry->id}")->assertNotFound();
        }
        $this->assertDatabaseCount('timetable_entries', 1);

        // Secondary admin cannot timetable another module's class,
        // subject or teacher (ids do not resolve inside Secondary).
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/timetable', $this->payload(['class_id' => $primaryClass->id, 'day_of_week' => 3]))
            ->assertSessionHasErrors('class_id');
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/timetable', $this->payload(['subject_id' => $primarySubject->id, 'day_of_week' => 3]))
            ->assertSessionHasErrors('subject_id');
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/timetable', $this->payload(['teacher_id' => $primaryTeacher->id, 'day_of_week' => 3]))
            ->assertSessionHasErrors('teacher_id');

        // Subject section must match class section.
        $response = $this->actingAs($this->secondaryAdmin)->post('/admin/timetable', $this->payload([
            'subject_id' => $this->sssMaths->id, 'day_of_week' => 3,
        ]));
        $response->assertSessionHasErrors('subject_id');
        $this->assertStringContainsString('Senior Secondary (SSS) subject', session('errors')->first('subject_id'));

        // Teacher eligibility section is respected: junior-only teacher
        // cannot take an SSS lesson, but can take a JSS lesson.
        $response = $this->actingAs($this->secondaryAdmin)->post('/admin/timetable', $this->payload([
            'class_id' => $this->sss->id, 'subject_id' => $this->sssMaths->id,
            'teacher_id' => $this->juniorOnlyTeacher->id, 'day_of_week' => 3,
        ]));
        $response->assertSessionHasErrors('teacher_id');
        $this->assertStringContainsString(
            'Junior Only is not eligible to teach Senior Secondary (SSS) classes',
            session('errors')->first('teacher_id'),
        );
        $this->actingAs($this->secondaryAdmin)->post('/admin/timetable', $this->payload([
            'subject_id' => $this->jssEnglish->id,
            'teacher_id' => $this->juniorOnlyTeacher->id, 'day_of_week' => 3,
        ]))->assertSessionHasNoErrors();

        // Invalid day/time shapes are refused.
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/timetable', $this->payload(['day_of_week' => 7]))
            ->assertSessionHasErrors('day_of_week');
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/timetable', $this->payload(['day_of_week' => 4, 'start_time' => '09:00', 'end_time' => '09:00']))
            ->assertSessionHasErrors('end_time');
    }

    public function test_teacher_sees_only_own_timetable_and_other_modules_denied(): void
    {
        $teacherUser = $this->makeUser(UserRole::Teacher, $this->secondary);
        $this->bothSectionsTeacher->update(['user_id' => $teacherUser->id]);

        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/timetable', $this->payload())->assertRedirect();
        $this->actingAs($this->secondaryAdmin)->post('/admin/timetable', $this->payload([
            'subject_id' => $this->jssEnglish->id, 'teacher_id' => $this->juniorOnlyTeacher->id,
            'start_time' => '08:40', 'end_time' => '09:20',
        ]))->assertRedirect();

        $this->actingAs($teacherUser)->get('/teacher/timetable')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Teacher/Timetable')
                ->has('entries', 1)
                ->where('entries.0.subject.name', 'Mathematics')
                ->where('entries.0.class.name', 'JSS 1'));

        // Nursery/Primary teachers have no timetable.
        foreach ([$this->primary, $this->nursery] as $level) {
            $otherUser = $this->makeUser(UserRole::Teacher, $level);
            Teacher::factory()->create(['user_id' => $otherUser->id, 'school_level_id' => $level->id]);
            $this->actingAs($otherUser)->get('/teacher/timetable')->assertNotFound();
        }
    }

    public function test_student_portal_sees_own_class_timetable_only(): void
    {
        $this->actingAs($this->secondaryAdmin)
            ->post('/admin/timetable', $this->payload())->assertRedirect();
        $this->actingAs($this->secondaryAdmin)->post('/admin/timetable', $this->payload([
            'class_id' => $this->sss->id, 'subject_id' => $this->sssMaths->id,
            'start_time' => '09:00', 'end_time' => '09:40',
        ]))->assertRedirect();

        $studentUser = $this->makeUser(UserRole::Student, $this->secondary);
        Student::factory()->create([
            'user_id' => $studentUser->id, 'class_id' => $this->jss->id,
            'school_level_id' => $this->secondary->id, 'status' => 'active',
        ]);

        $this->actingAs($studentUser)->get('/portal/timetable')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Student/Timetable')
                ->where('class.name', 'JSS 1')
                ->has('entries', 1)
                ->where('entries.0.subject.name', 'Mathematics')
                ->where('entries.0.teacher.full_name', 'Ada Both'));

        // A Primary pupil has no timetable page.
        $primaryClass = SchoolClass::factory()->create([
            'name' => 'Primary 4', 'school_level_id' => $this->primary->id, 'section' => 'general',
        ]);
        $pupilUser = $this->makeUser(UserRole::Student, $this->primary);
        Student::factory()->create([
            'user_id' => $pupilUser->id, 'class_id' => $primaryClass->id,
            'school_level_id' => $this->primary->id, 'status' => 'active',
        ]);
        $this->actingAs($pupilUser)->get('/portal/timetable')->assertNotFound();
    }
}
