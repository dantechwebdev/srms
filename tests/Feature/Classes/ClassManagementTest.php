<?php

namespace Tests\Feature\Classes;

use App\Enums\UserRole;
use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolLevel $primary;

    protected function setUp(): void
    {
        parent::setUp();
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->primary->update(['is_active' => true, 'initialized_at' => now()]);
        $this->admin = User::factory()->create([
            'role'                  => UserRole::LevelAdmin,
            'is_active'             => true,
            'force_password_change' => false,
        ]);
    }

    public function test_admin_can_view_classes(): void
    {
        SchoolClass::factory()->count(3)->create();

        $response = $this->actingAs($this->admin)->get('/admin/classes');
        $response->assertStatus(200);
        $response->assertInertia(fn($page) => $page->component('Classes/Index'));
    }

    public function test_admin_can_create_class(): void
    {
        $response = $this->actingAs($this->admin)->post('/admin/classes', [
            'name'      => 'JSS1',
            'level'     => 'Primary 1',
            'school_level_id' => $this->primary->id,
            'section' => 'general',
            'capacity'  => 45,
            'is_active' => true,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('school_classes', ['name' => 'JSS1', 'school_level_id' => $this->primary->id, 'capacity' => 45]);
    }

    public function test_secondary_classes_require_junior_or_senior_section(): void
    {
        $secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
        $secondary->update(['is_active' => true, 'initialized_at' => now()]);
        $secondaryAdmin = User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => $secondary->id,
            'is_active' => true,
            'force_password_change' => false,
        ]);

        // A Primary administrator cannot create Secondary classes.
        $this->actingAs($this->admin)->post('/admin/classes', [
            'name' => 'JSS1',
            'level' => 'JSS1',
            'school_level_id' => $secondary->id,
            'section' => 'junior',
            'capacity' => 40,
            'is_active' => true,
        ])->assertSessionHasErrors('school_level_id');
        $this->assertDatabaseMissing('school_classes', ['name' => 'JSS1', 'school_level_id' => $secondary->id]);

        $response = $this->actingAs($secondaryAdmin)->post('/admin/classes', [
            'name' => 'JSS1',
            'level' => 'JSS1',
            'school_level_id' => $secondary->id,
            'capacity' => 40,
            'is_active' => true,
        ]);

        $response->assertSessionHasErrors('section');

        $this->actingAs($secondaryAdmin)->post('/admin/classes', [
            'name' => 'JSS1',
            'level' => 'JSS1',
            'school_level_id' => $secondary->id,
            'section' => 'junior',
            'capacity' => 40,
            'is_active' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('school_classes', [
            'name' => 'JSS1',
            'school_level_id' => $secondary->id,
            'section' => 'junior',
        ]);
    }

    public function test_duplicate_class_name_rejected(): void
    {
        SchoolClass::factory()->create(['name' => 'JSS1']);

        $response = $this->actingAs($this->admin)->post('/admin/classes', [
            'name'     => 'JSS1',
            'school_level_id' => $this->primary->id,
            'capacity' => 40,
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_admin_can_update_class(): void
    {
        $class = SchoolClass::factory()->create(['name' => 'JSS1']);

        $response = $this->actingAs($this->admin)->put("/admin/classes/{$class->id}", [
            'name'      => 'JSS1 Updated',
            'school_level_id' => $this->primary->id,
            'section' => 'general',
            'capacity'  => 50,
            'is_active' => true,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'name' => 'JSS1 Updated']);
    }

    public function test_cannot_delete_class_with_students(): void
    {
        $class   = SchoolClass::factory()->create();
        $student = \App\Models\Student::factory()->create(['class_id' => $class->id]);

        $response = $this->actingAs($this->admin)->delete("/admin/classes/{$class->id}");
        $response->assertSessionHasErrors('general');
        $this->assertDatabaseHas('school_classes', ['id' => $class->id]);
    }

    public function test_admin_can_add_stream_to_class(): void
    {
        $class = SchoolClass::factory()->create();

        $response = $this->actingAs($this->admin)->post('/admin/classes/streams', [
            'class_id'  => $class->id,
            'name'      => 'East',
            'capacity'  => 40,
            'is_active' => true,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('streams', ['class_id' => $class->id, 'name' => 'East']);
    }

    public function test_duplicate_stream_name_in_same_class_rejected(): void
    {
        $class = SchoolClass::factory()->create();
        Stream::create(['class_id' => $class->id, 'name' => 'East', 'capacity' => 40, 'is_active' => true]);

        $response = $this->actingAs($this->admin)->post('/admin/classes/streams', [
            'class_id' => $class->id, 'name' => 'East', 'capacity' => 40,
        ]);

        $response->assertSessionHasErrors('general');
    }

    public function test_same_stream_name_allowed_in_different_classes(): void
    {
        $class1 = SchoolClass::factory()->create(['name' => 'JSS1']);
        $class2 = SchoolClass::factory()->create(['name' => 'JSS2']);
        Stream::create(['class_id' => $class1->id, 'name' => 'East', 'capacity' => 40, 'is_active' => true]);

        $response = $this->actingAs($this->admin)->post('/admin/classes/streams', [
            'class_id' => $class2->id, 'name' => 'East', 'capacity' => 40, 'is_active' => true,
        ]);

        $response->assertRedirect();
        $this->assertEquals(2, Stream::where('name', 'East')->count());
    }

    public function test_toggle_active_flips_class_status(): void
    {
        $class = SchoolClass::factory()->create(['is_active' => true]);

        $this->actingAs($this->admin)->post("/admin/classes/{$class->id}/toggle-active");
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'is_active' => false]);

        $this->actingAs($this->admin)->post("/admin/classes/{$class->id}/toggle-active");
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'is_active' => true]);
    }

    public function test_cannot_delete_stream_with_students(): void
    {
        $class  = SchoolClass::factory()->create();
        $stream = Stream::create(['class_id' => $class->id, 'name' => 'West', 'capacity' => 40, 'is_active' => true]);
        \App\Models\Student::factory()->create(['stream_id' => $stream->id]);

        $response = $this->actingAs($this->admin)->delete("/admin/classes/streams/{$stream->id}");
        $response->assertSessionHasErrors('general');
    }
}
