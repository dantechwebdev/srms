<?php

namespace Tests\Feature\Images;

use App\Enums\UserRole;
use App\Models\SchoolInfo;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherLevelEligibility;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private SchoolLevel $primary;
    private SchoolLevel $secondary;

    protected function setUp(): void
    {
        parent::setUp();

        // routes/images.php is required from routes/web.php by the parent
        // integration; register it here only if that line is not in yet.
        if (! Route::has('students.photo.show')) {
            Route::middleware('web')->group(base_path('routes/images.php'));
        }

        config(['filesystems.default' => 'local']);
        Storage::fake('local');
        Storage::fake('public');

        $this->admin = User::factory()->create(['role' => UserRole::LevelAdmin]);
        $this->primary = SchoolLevel::where('code', 'primary')->firstOrFail();
        $this->secondary = SchoolLevel::where('code', 'secondary')->firstOrFail();
    }

    private function levelAdmin(SchoolLevel $level): User
    {
        return User::factory()->create([
            'role' => UserRole::LevelAdmin,
            'school_level_id' => $level->id,
        ]);
    }

    // --- Student passport ----------------------------------------------

    public function test_admin_uploads_student_photo_persisted_on_configured_disk(): void
    {
        $student = Student::factory()->create(['school_level_id' => $this->primary->id]);

        $this->actingAs($this->admin)
            ->post("/students/{$student->id}/photo", ['photo' => UploadedFile::fake()->image('passport.jpg')])
            ->assertSessionHasNoErrors();

        $student->refresh();
        $this->assertNotNull($student->photo_path);
        $this->assertStringStartsWith('students/', $student->photo_path);
        $this->assertStringEndsWith('.jpg', $student->photo_path);
        Storage::disk('local')->assertExists($student->photo_path);
        Storage::disk('public')->assertMissing($student->photo_path);
        $this->assertSame("/students/{$student->id}/photo?v=" . substr(md5($student->photo_path), 0, 8), $student->photo_url);
    }

    public function test_extension_comes_from_sniffed_mime_not_client_filename(): void
    {
        $student = Student::factory()->create();

        $this->actingAs($this->admin)
            ->post("/students/{$student->id}/photo", ['photo' => UploadedFile::fake()->image('shell.php.png')])
            ->assertSessionHasNoErrors();

        $this->assertStringEndsWith('.png', $student->refresh()->photo_path);
    }

    public function test_bad_type_and_oversize_are_rejected(): void
    {
        $student = Student::factory()->create();

        $this->actingAs($this->admin)
            ->post("/students/{$student->id}/photo", ['photo' => UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')])
            ->assertSessionHasErrors('photo');

        $this->actingAs($this->admin)
            ->post("/students/{$student->id}/photo", ['photo' => UploadedFile::fake()->image('big.jpg')->size(3000)])
            ->assertSessionHasErrors('photo');

        $this->assertNull($student->refresh()->photo_path);
    }

    public function test_replace_deletes_old_file_and_remove_clears_record(): void
    {
        $student = Student::factory()->create();

        $this->actingAs($this->admin)->post("/students/{$student->id}/photo", ['photo' => UploadedFile::fake()->image('a.jpg')]);
        $first = $student->refresh()->photo_path;

        $this->actingAs($this->admin)->post("/students/{$student->id}/photo", ['photo' => UploadedFile::fake()->image('b.png')]);
        $second = $student->refresh()->photo_path;

        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);

        $this->actingAs($this->admin)->delete("/students/{$student->id}/photo")->assertSessionHasNoErrors();
        $this->assertNull($student->refresh()->photo_path);
        $this->assertNull($student->photo_url);
        Storage::disk('local')->assertMissing($second);
    }

    public function test_record_without_photo_is_fine_and_serving_404s(): void
    {
        $student = Student::factory()->create();
        $this->assertNull($student->photo_url);

        $this->actingAs($this->admin)->get("/students/{$student->id}/photo")->assertNotFound();
        // Removing when there is nothing to remove is a no-op, not an error.
        $this->actingAs($this->admin)->delete("/students/{$student->id}/photo")->assertSessionHasNoErrors();
    }

    public function test_photo_serving_requires_authorized_user(): void
    {
        $student = Student::factory()->create(['school_level_id' => $this->primary->id]);
        $this->actingAs($this->admin)->post("/students/{$student->id}/photo", ['photo' => UploadedFile::fake()->image('a.jpg')]);

        auth()->logout();
        $this->get("/students/{$student->id}/photo")->assertRedirect('/login');

        $response = $this->actingAs($this->admin)->get("/students/{$student->id}/photo");
        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('image/', $response->headers->get('Content-Type'));

        // Another student and an unrelated teacher are denied.
        $otherStudentUser = User::factory()->create(['role' => UserRole::Student]);
        $this->actingAs($otherStudentUser)->get("/students/{$student->id}/photo")->assertForbidden();
    }

    public function test_level_admin_manages_only_own_level_students(): void
    {
        $own = Student::factory()->create(['school_level_id' => $this->primary->id]);
        $other = Student::factory()->create(['school_level_id' => $this->secondary->id]);
        $levelAdmin = $this->levelAdmin($this->primary);

        $this->actingAs($levelAdmin)
            ->post("/students/{$own->id}/photo", ['photo' => UploadedFile::fake()->image('a.jpg')])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($own->refresh()->photo_path);

        // Other module's learner is invisible (404), not just forbidden.
        $this->actingAs($levelAdmin)
            ->post("/students/{$other->id}/photo", ['photo' => UploadedFile::fake()->image('a.jpg')])
            ->assertNotFound();
        $this->assertNull($other->refresh()->photo_path);

        $this->actingAs($levelAdmin)->get("/students/{$own->id}/photo")->assertOk();
    }

    // --- Teacher passport ----------------------------------------------

    public function test_teacher_photo_upload_serve_and_own_only_management(): void
    {
        $teacherUser = User::factory()->create(['role' => UserRole::Teacher]);
        $teacher = Teacher::factory()->create(['user_id' => $teacherUser->id]);
        $colleague = Teacher::factory()->create();

        // Teacher manages own photo, not a colleague's.
        $this->actingAs($teacherUser)
            ->post("/teachers/{$teacher->id}/photo", ['photo' => UploadedFile::fake()->image('me.jpg')])
            ->assertSessionHasNoErrors();
        $this->assertStringStartsWith('teachers/', $teacher->refresh()->photo_path);
        Storage::disk('local')->assertExists($teacher->photo_path);

        $this->actingAs($teacherUser)
            ->post("/teachers/{$colleague->id}/photo", ['photo' => UploadedFile::fake()->image('x.jpg')])
            ->assertForbidden();

        $this->actingAs($teacherUser)->get("/teachers/{$teacher->id}/photo")->assertOk();
        $this->actingAs($this->admin)->get("/teachers/{$teacher->id}/photo")->assertOk();

        $studentUser = User::factory()->create(['role' => UserRole::Student]);
        $this->actingAs($studentUser)->get("/teachers/{$teacher->id}/photo")->assertForbidden();
    }

    public function test_level_admin_teacher_boundary_uses_level_eligibility(): void
    {
        $inLevel = Teacher::factory()->create();
        TeacherLevelEligibility::create([
            'teacher_id' => $inLevel->id,
            'school_level_id' => $this->primary->id,
            'section' => 'general',
        ]);
        $outLevel = Teacher::factory()->create(['school_level_id' => $this->secondary->id]);
        $levelAdmin = $this->levelAdmin($this->primary);

        $this->actingAs($levelAdmin)
            ->post("/teachers/{$inLevel->id}/photo", ['photo' => UploadedFile::fake()->image('a.jpg')])
            ->assertSessionHasNoErrors();

        $this->actingAs($levelAdmin)
            ->post("/teachers/{$outLevel->id}/photo", ['photo' => UploadedFile::fake()->image('a.jpg')])
            ->assertNotFound();
    }

    // --- School logo -----------------------------------------------------

    public function test_logo_is_module_admin_managed_and_publicly_served(): void
    {
        $levelAdmin = $this->levelAdmin($this->primary);

        // Shared school branding: a module administrator may manage
        // the logo; teachers/learners may not.
        $teacherUser = User::factory()->create(['role' => UserRole::Teacher]);
        $this->actingAs($teacherUser)
            ->post('/admin/settings/logo', ['photo' => UploadedFile::fake()->image('logo.png')])
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->post('/admin/settings/logo', ['photo' => UploadedFile::fake()->image('logo.png')])
            ->assertSessionHasNoErrors();

        $path = SchoolInfo::get('level_primary_school_logo_path');
        $this->assertStringStartsWith('school/', $path);
        Storage::disk('local')->assertExists($path);

        // Public branding: served without auth, with nosniff.
        $this->get('/school-logo')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // Replace deletes the old file; remove clears the setting.
        $this->actingAs($this->admin)
            ->post('/admin/settings/logo', ['photo' => UploadedFile::fake()->image('logo2.jpg')]);
        Storage::disk('local')->assertMissing($path);

        $this->actingAs($this->admin)->delete('/admin/settings/logo')->assertSessionHasNoErrors();
        $this->assertSame('', SchoolInfo::get('level_primary_school_logo_path'));
        $this->get('/school-logo')->assertNotFound();
    }

    public function test_logo_validation_rejects_bad_type(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/settings/logo', ['photo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])
            ->assertSessionHasErrors('photo');
    }
}
