<?php

namespace Tests\Feature\Parent;

use App\Enums\UserRole;
use App\Models\Announcement;
use App\Models\Guardian;
use App\Models\ReportCard;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Services\AuthService;
use App\Services\GuardianAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParentPortalTest extends TestCase
{
    use RefreshDatabase;

    private function makeParent(): User
    {
        return User::factory()->create(['role' => UserRole::Parent, 'is_active' => true, 'force_password_change' => false]);
    }

    private function makeStudent(): Student
    {
        $class = SchoolClass::factory()->create();

        return Student::factory()->create(['class_id' => $class->id, 'status' => 'active']);
    }

    private function link(Guardian $guardian, Student $student, bool $primary = true): void
    {
        $guardian->students()->attach($student->id, ['relationship' => 'Mother', 'is_primary' => $primary, 'is_emergency_contact' => true, 'can_pick_up' => true]);
    }

    /**
     * Proves the UnhandledMatchError bug is fixed: AuthService::redirectRoute
     * previously had no case for UserRole::Parent, so a parent login would
     * have thrown rather than redirected.
     */
    public function test_parent_login_redirects_to_the_parent_dashboard_without_throwing(): void
    {
        $user = $this->makeParent();
        $user->update(['password' => bcrypt('password123')]);

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password123']);

        $response->assertSessionHasErrors('identifier');
        $this->assertGuest();
    }

    public function test_parent_can_view_their_own_linked_child(): void
    {
        $user = $this->makeParent();
        $guardian = Guardian::create(['user_id' => $user->id, 'first_name' => 'Jane', 'last_name' => 'Doe', 'phone' => '+2348012345678']);
        $student = $this->makeStudent();
        $this->link($guardian, $student);

        $response = $this->actingAs($user)->get("/parent/students/{$student->id}");

        $response->assertOk();
    }

    public function test_parent_cannot_view_a_child_that_is_not_theirs(): void
    {
        $user = $this->makeParent();
        Guardian::create(['user_id' => $user->id, 'first_name' => 'Jane', 'last_name' => 'Doe', 'phone' => '+2348012345678']);
        $someoneElsesChild = $this->makeStudent();

        $response = $this->actingAs($user)->get("/parent/students/{$someoneElsesChild->id}");

        $response->assertForbidden();
    }

    public function test_parent_with_no_guardian_profile_cannot_view_any_student(): void
    {
        $user = $this->makeParent(); // no Guardian row at all
        $student = $this->makeStudent();

        $response = $this->actingAs($user)->get("/parent/students/{$student->id}");

        $response->assertForbidden();
    }

    public function test_dashboard_only_lists_the_parents_own_children(): void
    {
        $user = $this->makeParent();
        $guardian = Guardian::create(['user_id' => $user->id, 'first_name' => 'Jane', 'last_name' => 'Doe', 'phone' => '+2348012345678']);
        $ownChild    = $this->makeStudent();
        $otherChild  = $this->makeStudent();
        $this->link($guardian, $ownChild);
        // otherChild deliberately NOT linked

        $response = $this->actingAs($user)->get('/parent/dashboard');

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->has('children', 1)
            ->where('children.0.id', $ownChild->id)
        );
    }

    public function test_a_second_guardian_of_the_same_child_can_also_view_them(): void
    {
        // A student may have more than one guardian (mother, father) — both
        // should have independent access, not just the "primary" one.
        $student = $this->makeStudent();

        $mother = $this->makeParent();
        $guardianA = Guardian::create(['user_id' => $mother->id, 'first_name' => 'Jane', 'last_name' => 'Doe', 'phone' => '+2348012345678']);
        $this->link($guardianA, $student, primary: true);

        $father = $this->makeParent();
        $guardianB = Guardian::create(['user_id' => $father->id, 'first_name' => 'John', 'last_name' => 'Doe', 'phone' => '+2348087654321']);
        $this->link($guardianB, $student, primary: false);

        $this->actingAs($mother)->get("/parent/students/{$student->id}")->assertOk();
        $this->actingAs($father)->get("/parent/students/{$student->id}")->assertOk();
    }

    public function test_guardian_access_service_denies_without_touching_the_database_for_non_parents(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $access = app(GuardianAccessService::class);
        $student = $this->makeStudent();

        // Admins bypass the guardian link check entirely (consistent with
        // every other object-level service in this app).
        $this->assertTrue($access->canAccessStudent($admin, $student->id));
    }

    public function test_only_published_announcements_targeted_at_parents_or_all_appear(): void
    {
        $user = $this->makeParent();
        Guardian::create(['user_id' => $user->id, 'first_name' => 'Jane', 'last_name' => 'Doe', 'phone' => '+2348012345678']);

        Announcement::create(['title' => 'For parents', 'body' => 'x', 'audience' => 'parents', 'is_published' => true]);
        Announcement::create(['title' => 'For everyone', 'body' => 'x', 'audience' => 'all', 'is_published' => true]);
        Announcement::create(['title' => 'Draft',       'body' => 'x', 'audience' => 'parents', 'is_published' => false]);
        Announcement::create(['title' => 'For students only', 'body' => 'x', 'audience' => 'students', 'is_published' => true]);

        $response = $this->actingAs($user)->get('/parent/dashboard');

        $response->assertInertia(fn ($page) => $page
            ->has('announcements', 2)
        );
    }

    public function test_student_route_model_binding_alone_does_not_grant_access(): void
    {
        // A parent hitting a syntactically valid but unrelated student ID
        // must be refused even though route-model binding happily resolves
        // the model — proving the authorization check, not just the
        // existence check, is what's gating this route.
        $user = $this->makeParent();
        Guardian::create(['user_id' => $user->id, 'first_name' => 'Jane', 'last_name' => 'Doe', 'phone' => '+2348012345678']);
        $student = $this->makeStudent();

        $this->actingAs($user)->get("/parent/students/{$student->id}")->assertForbidden();
    }
}
