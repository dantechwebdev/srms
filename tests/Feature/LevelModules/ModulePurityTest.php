<?php

namespace Tests\Feature\LevelModules;

use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Services\LevelModuleService;
use App\Support\LevelModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Module purity: an admin account speaks only its selected module's
 * language, and every class/level selector contains only that
 * module's records — in payloads and in backend validation alike.
 */
class ModulePurityTest extends TestCase
{
    use RefreshDatabase;

    private function register(string $level, string $email): User
    {
        return app(LevelModuleService::class)->registerAdministrator(
            name: ucfirst($level).' Admin',
            email: $email,
            password: 'password123',
            levelCode: $level,
            schoolName: 'Sunrise School',
        );
    }

    private function level(string $code): SchoolLevel
    {
        return SchoolLevel::where('code', $code)->firstOrFail();
    }

    private function makeClass(SchoolLevel $level, string $name): SchoolClass
    {
        return SchoolClass::withoutGlobalScope('level_module')->create([
            'name' => $name,
            'level' => $name,
            'school_level_id' => $level->id,
            'section' => $level->code === 'secondary' ? 'junior' : 'general',
            'capacity' => 40,
            'is_active' => true,
        ]);
    }

    public function test_level_selectors_contain_only_own_module(): void
    {
        $nurseryAdmin = $this->register('nursery', 'nur@sunrise.test');
        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');
        $nursery = $this->level('nursery');
        $secondary = $this->level('secondary');

        foreach (['/admin/classes/create', '/admin/subjects/create', '/admin/students/create'] as $url) {
            $this->actingAs($secondaryAdmin)->get($url)->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('schoolLevels', 1)
                    ->where('schoolLevels.0.id', $secondary->id)
                    ->where('schoolLevels.0.code', 'secondary'));

            $this->actingAs($nurseryAdmin)->get($url)->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('schoolLevels', 1)
                    ->where('schoolLevels.0.id', $nursery->id)
                    ->where('schoolLevels.0.code', 'nursery'));
        }
    }

    public function test_class_selector_payloads_contain_only_own_module_classes(): void
    {
        $nurseryAdmin = $this->register('nursery', 'nur@sunrise.test');
        $this->register('primary', 'pri@sunrise.test');
        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');

        $nurseryClass = $this->makeClass($this->level('nursery'), 'Nursery 1');
        $primaryClass = $this->makeClass($this->level('primary'), 'Primary 5');
        $secondaryClass = $this->makeClass($this->level('secondary'), 'JSS1');

        // Teacher create + subject show + admissions + transfers selectors.
        $teacher = Teacher::factory()->create(['school_level_id' => $this->level('secondary')->id]);
        $subject = Subject::factory()->create(['name' => 'Mathematics', 'code' => 'JSMATH', 'school_level_id' => $this->level('secondary')->id, 'section' => 'junior']);

        $this->actingAs($secondaryAdmin)->get('/admin/teachers/create')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('classes', 1)->where('classes.0.id', $secondaryClass->id));

        $this->actingAs($secondaryAdmin)->get("/admin/subjects/{$subject->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('classes', fn ($classes) => collect($classes)->pluck('id')->all() === [$secondaryClass->id]));

        $this->actingAs($nurseryAdmin)->get('/admin/teachers/create')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('classes', 1)->where('classes.0.id', $nurseryClass->id));

        $this->assertNotSame($primaryClass->id, $secondaryClass->id);
        $this->assertNotNull($teacher);
    }

    public function test_cross_module_class_id_rejected_on_subject_and_teacher_assignment(): void
    {
        $this->register('nursery', 'nur@sunrise.test');
        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');

        $nurseryClass = $this->makeClass($this->level('nursery'), 'Nursery 1');
        $secondaryClass = $this->makeClass($this->level('secondary'), 'JSS1');
        $subject = Subject::factory()->create(['name' => 'Mathematics', 'code' => 'JSMATH', 'school_level_id' => $this->level('secondary')->id, 'section' => 'junior']);
        $teacher = Teacher::factory()->create(['school_level_id' => $this->level('secondary')->id]);

        // Subject -> cross-module class: validation rejects, nothing written.
        $this->actingAs($secondaryAdmin)
            ->post('/admin/subjects/assign-class', [
                'subject_id' => $subject->id, 'class_id' => $nurseryClass->id,
            ])->assertSessionHasErrors('class_id');
        $this->assertDatabaseMissing('class_subjects', [
            'subject_id' => $subject->id, 'class_id' => $nurseryClass->id,
        ]);

        // Teacher -> cross-module class.
        $this->actingAs($secondaryAdmin)
            ->post("/admin/teachers/{$teacher->id}/assign-class", [
                'class_id' => $nurseryClass->id, 'is_class_teacher' => false,
            ])->assertSessionHasErrors('class_id');
        $this->assertDatabaseMissing('teacher_classes', [
            'teacher_id' => $teacher->id, 'class_id' => $nurseryClass->id,
        ]);

        // Stream creation under a cross-module class.
        $this->actingAs($secondaryAdmin)
            ->post('/admin/classes/streams', [
                'class_id' => $nurseryClass->id, 'name' => 'A',
            ])->assertSessionHasErrors('class_id');

        // Own-module class still works.
        $this->actingAs($secondaryAdmin)
            ->post('/admin/subjects/assign-class', [
                'subject_id' => $subject->id, 'class_id' => $secondaryClass->id,
            ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('class_subjects', [
            'subject_id' => $subject->id, 'class_id' => $secondaryClass->id,
        ]);
    }

    public function test_eligibility_locked_to_own_module(): void
    {
        $this->register('nursery', 'nur@sunrise.test');
        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');
        $teacher = Teacher::factory()->create(['school_level_id' => $this->level('secondary')->id]);

        $this->actingAs($secondaryAdmin)
            ->get("/admin/teachers/{$teacher->id}/eligibility")->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('levels', 1)
                ->where('levels.0.code', 'secondary'));

        $this->actingAs($secondaryAdmin)
            ->put("/admin/teachers/{$teacher->id}/eligibility", [
                'levels' => [['school_level_id' => $this->level('nursery')->id, 'sections' => []]],
                'subject_ids' => [],
            ])->assertSessionHasErrors('levels.0.school_level_id');
    }

    public function test_terminology_is_pure_per_module(): void
    {
        $this->assertSame('pupil', LevelModule::learnerTerm('nursery'));
        $this->assertSame('pupils', LevelModule::learnerTerm('primary', true));
        $this->assertSame('student', LevelModule::learnerTerm('secondary'));
        $this->assertSame('students', LevelModule::learnerTerm('secondary', true));

        $nurseryAdmin = $this->register('nursery', 'nur@sunrise.test');
        $secondaryAdmin = $this->register('secondary', 'sec@sunrise.test');

        $this->actingAs($nurseryAdmin)->get('/level-admin/dashboard')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('module.learner_term', 'pupil')
                ->where('module.learner_label_plural', 'Pupils'));

        $this->actingAs($secondaryAdmin)->get('/level-admin/dashboard')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('module.learner_term', 'student')
                ->where('module.learner_label_plural', 'Students'));
    }
}
