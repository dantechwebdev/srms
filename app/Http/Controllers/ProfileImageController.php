<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Student;
use App\Models\Teacher;
use App\Services\ProfileImageService;
use App\Services\SharedSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Passport photos + school logo. Routes live in routes/images.php
 * (required from routes/web.php) because level admins and teachers —
 * not only the admin prefix — manage/view photos within their scope.
 * Authorization is enforced here via ProfileImageService, never by
 * route prefix alone. Photos are streamed with nosniff + a sandboxing
 * CSP, mirroring DocumentController::download; there is no public URL.
 */
class ProfileImageController extends Controller
{
    public function __construct(
        private readonly ProfileImageService $images,
        private readonly SharedSettingsService $shared,
    ) {}

    // --- Students -------------------------------------------------------

    public function storeStudentPhoto(Request $request, Student $student): RedirectResponse
    {
        abort_unless($this->images->canManageStudentPhoto($request->user(), $student), 403);
        $this->images->setStudentPhoto($student, $this->validatedImage($request));

        return back()->with('success', \App\Support\LevelModule::learnerTermForStudent($student, capitalize: true).' photo updated.');
    }

    public function destroyStudentPhoto(Request $request, Student $student): RedirectResponse
    {
        abort_unless($this->images->canManageStudentPhoto($request->user(), $student), 403);
        $this->images->removeStudentPhoto($student);

        return back()->with('success', \App\Support\LevelModule::learnerTermForStudent($student, capitalize: true).' photo removed.');
    }

    public function showStudentPhoto(Request $request, Student $student): Response
    {
        abort_unless($this->images->canViewStudentPhoto($request->user(), $student), 403);

        return $this->serve($student->photo_path, private: true);
    }

    // --- Teachers -------------------------------------------------------

    public function storeTeacherPhoto(Request $request, Teacher $teacher): RedirectResponse
    {
        abort_unless($this->images->canManageTeacherPhoto($request->user(), $teacher), 403);
        $this->images->setTeacherPhoto($teacher, $this->validatedImage($request));

        return back()->with('success', 'Teacher photo updated.');
    }

    public function destroyTeacherPhoto(Request $request, Teacher $teacher): RedirectResponse
    {
        abort_unless($this->images->canManageTeacherPhoto($request->user(), $teacher), 403);
        $this->images->removeTeacherPhoto($teacher);

        return back()->with('success', 'Teacher photo removed.');
    }

    public function showTeacherPhoto(Request $request, Teacher $teacher): Response
    {
        abort_unless($this->images->canViewTeacherPhoto($request->user(), $teacher), 403);

        return $this->serve($teacher->photo_path, private: true);
    }

    // --- School logo (each module's own branding; publicly served) ---

    public function storeLogo(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === UserRole::LevelAdmin, 403);
        $this->shared->authorizeManage($request->user());
        $this->images->setLogo($this->validatedImage($request), \App\Support\LevelModule::levelIdFor($request->user()));
        $this->shared->audit('school_logo.updated', $request->user());

        return back()->with('success', 'School logo updated.');
    }

    public function destroyLogo(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === UserRole::LevelAdmin, 403);
        $this->shared->authorizeManage($request->user());
        $this->images->removeLogo(\App\Support\LevelModule::levelIdFor($request->user()));
        $this->shared->audit('school_logo.removed', $request->user());

        return back()->with('success', 'School logo removed.');
    }

    public function showLogo(Request $request): Response
    {
        // Authenticated: own module's logo. Anonymous: ?module=code,
        // else first initialized module (public display default only).
        $levelId = \App\Support\LevelModule::levelIdFor($request->user())
            ?? app(\App\Services\SettingsService::class)->publicLevelId($request->query('module'));

        return $this->serve($this->images->logoPath($levelId), private: false);
    }

    // --- Helpers --------------------------------------------------------

    private function validatedImage(Request $request): \Illuminate\Http\UploadedFile
    {
        $request->validate([
            'photo' => [
                'required', 'file', 'image',
                'mimes:jpg,jpeg,png,webp',
                'max:' . ProfileImageService::MAX_KB,
            ],
        ], [
            'photo.mimes' => 'The image must be a JPG, PNG or WebP file.',
            'photo.max'   => 'The image must not be larger than 2 MB.',
        ]);

        return $request->file('photo');
    }

    private function serve(?string $path, bool $private): Response
    {
        $file = $this->images->contents($path);
        abort_if($file === null, 404);

        // Only allowlisted image mimes are ever stored; refuse anything
        // else rather than streaming it inline from this origin.
        abort_unless(array_key_exists($file['mime'], ProfileImageService::ALLOWED_MIMES), 404);

        return response($file['body'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => $private ? 'private, max-age=300' : 'public, max-age=3600',
        ]);
    }
}
