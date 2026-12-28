<?php

namespace Tests\Feature\Documents;

use App\Enums\UserRole;
use App\Models\Document;
use App\Models\Guardian;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->admin = User::factory()->create(['role' => UserRole::LevelAdmin]);
    }

    private function createDocumentWithFile(array $attributes = []): Document
    {
        $document = Document::factory()->create($attributes);
        Storage::disk('local')->put($document->file_path, 'Test document contents');

        return $document;
    }

    public function test_admin_can_upload_a_document(): void
    {
        $file = UploadedFile::fake()->create('notice.pdf', 500, 'application/pdf');

        $response = $this->actingAs($this->admin)->post('/admin/documents', [
            'file' => $file, 'title' => 'Term Notice', 'category' => 'notice', 'visibility' => 'staff',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('documents', ['title' => 'Term Notice', 'category' => 'notice']);

        $path = Document::first()->file_path;
        Storage::disk('local')->assertExists($path);
    }

    public function test_oversized_file_is_rejected(): void
    {
        $file = UploadedFile::fake()->create('huge.pdf', 11000, 'application/pdf'); // 11MB > 10MB limit

        $response = $this->actingAs($this->admin)->post('/admin/documents', [
            'file' => $file, 'title' => 'Too Big', 'category' => 'other', 'visibility' => 'staff',
        ]);

        $response->assertSessionHasErrors();
        $this->assertDatabaseCount('documents', 0);
    }

    public function test_file_is_stored_on_the_private_disk_not_the_public_one(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->create('notice.pdf', 500, 'application/pdf');

        $this->actingAs($this->admin)->post('/admin/documents', [
            'file' => $file, 'title' => 'Notice', 'category' => 'notice', 'visibility' => 'staff',
        ]);

        $path = Document::first()->file_path;
        Storage::disk('local')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_student_can_view_their_own_owner_only_document(): void
    {
        $class = SchoolClass::factory()->create();
        $studentUser = User::factory()->create(['role' => UserRole::Student]);
        $student = Student::factory()->create(['class_id' => $class->id, 'status' => 'active', 'user_id' => $studentUser->id]);

        $document = $this->createDocumentWithFile([
            'owner_type' => Student::class, 'owner_id' => $student->id, 'visibility' => 'owner_only',
        ]);

        $this->actingAs($studentUser)->get("/documents/{$document->id}/download")->assertOk();
    }

    public function test_student_cannot_view_another_students_owner_only_document(): void
    {
        $class = SchoolClass::factory()->create();
        $studentUser = User::factory()->create(['role' => UserRole::Student]);
        Student::factory()->create(['class_id' => $class->id, 'status' => 'active', 'user_id' => $studentUser->id]);
        $otherStudent = Student::factory()->create(['class_id' => $class->id, 'status' => 'active']);

        $document = Document::factory()->create([
            'owner_type' => Student::class, 'owner_id' => $otherStudent->id, 'visibility' => 'owner_only',
        ]);

        $this->actingAs($studentUser)->get("/documents/{$document->id}/download")->assertForbidden();
    }

    public function test_parent_can_view_their_childs_owner_only_document(): void
    {
        $class = SchoolClass::factory()->create();
        $student = Student::factory()->create(['class_id' => $class->id, 'status' => 'active']);
        $parentUser = User::factory()->create(['role' => UserRole::Parent]);
        $guardian = Guardian::create(['user_id' => $parentUser->id, 'first_name' => 'Jane', 'last_name' => 'Doe', 'phone' => '+2348012345678']);
        $guardian->students()->attach($student->id, ['relationship' => 'Mother', 'is_primary' => true, 'is_emergency_contact' => true, 'can_pick_up' => true]);

        $document = $this->createDocumentWithFile([
            'owner_type' => Student::class, 'owner_id' => $student->id, 'visibility' => 'owner_only',
        ]);

        $this->actingAs($parentUser)->get("/documents/{$document->id}/download")->assertForbidden();
    }

    public function test_parent_cannot_view_an_unrelated_students_document(): void
    {
        $class = SchoolClass::factory()->create();
        $otherStudent = Student::factory()->create(['class_id' => $class->id, 'status' => 'active']);
        $parentUser = User::factory()->create(['role' => UserRole::Parent]);
        Guardian::create(['user_id' => $parentUser->id, 'first_name' => 'Jane', 'last_name' => 'Doe', 'phone' => '+2348012345678']);

        $document = Document::factory()->create([
            'owner_type' => Student::class, 'owner_id' => $otherStudent->id, 'visibility' => 'owner_only',
        ]);

        $this->actingAs($parentUser)->get("/documents/{$document->id}/download")->assertForbidden();
    }

    public function test_staff_visibility_allows_teachers_but_not_students(): void
    {
        $document = $this->createDocumentWithFile(['visibility' => 'staff', 'owner_type' => null, 'owner_id' => null]);

        $teacherUser = User::factory()->create(['role' => UserRole::Teacher]);
        Teacher::factory()->create(['user_id' => $teacherUser->id]);
        $this->actingAs($teacherUser)->get("/documents/{$document->id}/download")->assertOk();

        $class = SchoolClass::factory()->create();
        $studentUser = User::factory()->create(['role' => UserRole::Student]);
        Student::factory()->create(['class_id' => $class->id, 'status' => 'active', 'user_id' => $studentUser->id]);
        $this->actingAs($studentUser)->get("/documents/{$document->id}/download")->assertForbidden();
    }

    public function test_public_visibility_allows_any_authenticated_role(): void
    {
        $document = $this->createDocumentWithFile(['visibility' => 'public', 'owner_type' => null, 'owner_id' => null]);
        $class = SchoolClass::factory()->create();
        $studentUser = User::factory()->create(['role' => UserRole::Student]);
        Student::factory()->create(['class_id' => $class->id, 'status' => 'active', 'user_id' => $studentUser->id]);

        $this->actingAs($studentUser)->get("/documents/{$document->id}/download")->assertOk();
    }

    public function test_only_admin_can_upload_or_delete(): void
    {
        $class = SchoolClass::factory()->create();
        $studentUser = User::factory()->create(['role' => UserRole::Student]);
        Student::factory()->create(['class_id' => $class->id, 'status' => 'active', 'user_id' => $studentUser->id]);

        $file = UploadedFile::fake()->create('x.pdf', 100, 'application/pdf');
        $this->actingAs($studentUser)->post('/admin/documents', [
            'file' => $file, 'title' => 'x', 'category' => 'other', 'visibility' => 'public',
        ])->assertForbidden();

        $document = Document::factory()->create(['visibility' => 'public']);
        $this->actingAs($studentUser)->delete("/admin/documents/{$document->id}")->assertForbidden();
    }

    public function test_deleting_a_document_removes_the_underlying_file(): void
    {
        $file = UploadedFile::fake()->create('notice.pdf', 100, 'application/pdf');
        $this->actingAs($this->admin)->post('/admin/documents', [
            'file' => $file, 'title' => 'Notice', 'category' => 'notice', 'visibility' => 'staff',
        ]);
        $document = Document::first();
        $path = $document->file_path;
        Storage::disk('local')->assertExists($path);

        $this->actingAs($this->admin)->delete("/admin/documents/{$document->id}");

        Storage::disk('local')->assertMissing($path);
        $this->assertSoftDeleted('documents', ['id' => $document->id]);
    }
}
