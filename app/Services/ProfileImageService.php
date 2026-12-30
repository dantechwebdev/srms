<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\SchoolInfo;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Passport photos (students/teachers) and the school logo.
 *
 * Storage: the configured default disk (FILESYSTEM_DISK — `s3`/Neon in
 * production, `local` in tests/dev), never the public disk. Files are
 * only ever served through ProfileImageController's authorized actions
 * (logo excepted: it is public branding, served by the same controller
 * on a public route). Extensions come from the sniffed mime type only,
 * mirroring DocumentService — the client filename is never trusted.
 */
class ProfileImageService
{
    public const MAX_KB = 2048; // 2 MB, comfortably under Vercel's ~4.5 MB cap

    /** Allowed mime type => the ONLY extension ever used on disk. */
    public const ALLOWED_MIMES = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    public const LOGO_SETTING_KEY = 'school_logo_path';

    // ------------------------------------------------------------------
    // Authorization
    // ------------------------------------------------------------------

    /** Upload/replace/remove a student's passport. */
    public function canManageStudentPhoto(User $user, Student $student): bool
    {
        return $user->role === UserRole::LevelAdmin
            && $user->school_level_id !== null
            && (int) $student->school_level_id === (int) $user->school_level_id;
    }

    /** Upload/replace/remove a teacher's passport (teacher: own only). */
    public function canManageTeacherPhoto(User $user, Teacher $teacher): bool
    {
        return match ($user->role) {
            UserRole::LevelAdmin => $this->teacherInLevel($teacher, $user->school_level_id),
            UserRole::Teacher => $teacher->user_id !== null
                && (int) $teacher->user_id === (int) $user->id,
            default => false,
        };
    }

    /** View a student's passport: managers, the student, their class teachers. */
    public function canViewStudentPhoto(User $user, Student $student): bool
    {
        if ($this->canManageStudentPhoto($user, $student)) {
            return true;
        }

        return match ($user->role) {
            UserRole::Student => $student->user_id !== null
                && (int) $student->user_id === (int) $user->id,
            UserRole::Teacher => $student->class_id !== null
                && $user->teacher !== null
                && $user->teacher->classes()->where('school_classes.id', $student->class_id)->exists(),
            default => false,
        };
    }

    /** View a teacher's passport: managers (incl. the teacher themself). */
    public function canViewTeacherPhoto(User $user, Teacher $teacher): bool
    {
        return $this->canManageTeacherPhoto($user, $teacher);
    }

    /** A teacher belongs to a level via eligibility or a class assignment there. */
    private function teacherInLevel(Teacher $teacher, ?int $levelId): bool
    {
        if ($levelId === null) {
            return false;
        }

        if ($teacher->school_level_id !== null) {
            return (int) $teacher->school_level_id === $levelId;
        }

        return $teacher->levelEligibilities()->where('school_level_id', $levelId)->exists()
            || $teacher->classes()->where('school_classes.school_level_id', $levelId)->exists();
    }

    // ------------------------------------------------------------------
    // Student / teacher passports
    // ------------------------------------------------------------------

    public function setStudentPhoto(Student $student, UploadedFile $file): Student
    {
        $path = $this->store($file, 'students');
        $old = $student->photo_path;
        $student->forceFill(['photo_path' => $path])->save();
        $this->delete($old);

        return $student->refresh();
    }

    /** Apply an already-stored photo path (approved photo request). */
    public function applyStudentPhotoPath(Student $student, string $path): Student
    {
        $old = $student->photo_path;
        $student->forceFill(['photo_path' => $path])->save();
        if ($old !== $path) {
            $this->delete($old);
        }

        return $student->refresh();
    }

    public function deletePhotoPath(?string $path): void
    {
        $this->delete($path);
    }

    public function removeStudentPhoto(Student $student): Student
    {
        $old = $student->photo_path;
        $student->forceFill(['photo_path' => null])->save();
        $this->delete($old);

        return $student->refresh();
    }

    public function setTeacherPhoto(Teacher $teacher, UploadedFile $file): Teacher
    {
        $path = $this->store($file, 'teachers');
        $old = $teacher->photo_path;
        $teacher->forceFill(['photo_path' => $path])->save();
        $this->delete($old);

        return $teacher->refresh();
    }

    public function removeTeacherPhoto(Teacher $teacher): Teacher
    {
        $old = $teacher->photo_path;
        $teacher->forceFill(['photo_path' => null])->save();
        $this->delete($old);

        return $teacher->refresh();
    }

    // ------------------------------------------------------------------
    // School logo (SchoolInfo setting `school_logo_path`, no column)
    // ------------------------------------------------------------------

    /** Logo path for one module (default: actor's module, else public default). */
    public function logoPath(?int $levelId = null): ?string
    {
        $settings = app(SettingsService::class);
        $levelId ??= \App\Support\LevelModule::currentLevelId() ?? $settings->publicLevelId();
        $path = (string) $settings->get(self::LOGO_SETTING_KEY, '', $levelId);

        return $path !== '' ? $path : null;
    }

    public function setLogo(UploadedFile $file, ?int $levelId = null): string
    {
        $levelId ??= \App\Support\LevelModule::currentLevelId();
        $code = app(SettingsService::class)->moduleCode($levelId);
        $path = $this->store($file, 'school'.($code ? '/'.$code : ''));
        $old = $this->logoPath($levelId);
        SchoolInfo::set($code ? 'level_'.$code.'_'.self::LOGO_SETTING_KEY : self::LOGO_SETTING_KEY, $path);
        $this->deleteIfUnreferenced($old);
        $this->bustSettingsCache();

        return $path;
    }

    public function removeLogo(?int $levelId = null): void
    {
        $levelId ??= \App\Support\LevelModule::currentLevelId();
        $code = app(SettingsService::class)->moduleCode($levelId);
        $old = $this->logoPath($levelId);
        SchoolInfo::set($code ? 'level_'.$code.'_'.self::LOGO_SETTING_KEY : self::LOGO_SETTING_KEY, '');
        $this->deleteIfUnreferenced($old);
        $this->bustSettingsCache();
    }

    /** Migration copied the old logo path into every module; only delete when no module references it. */
    private function deleteIfUnreferenced(?string $path): void
    {
        if ($path && ! SchoolInfo::where('value', $path)->where('key', 'like', '%'.self::LOGO_SETTING_KEY)->exists()) {
            $this->delete($path);
        }
    }

    private function bustSettingsCache(): void
    {
        Cache::forget('system_settings');
        Cache::forget(SettingsService::SHARED_CACHE_KEY);
    }

    // ------------------------------------------------------------------
    // Storage primitives
    // ------------------------------------------------------------------

    /**
     * @throws ValidationException on a non-image / oversized upload
     *         (defense in depth behind the controller's validation).
     */
    public function store(UploadedFile $file, string $prefix): string
    {
        $mime = (string) $file->getMimeType();

        if (! array_key_exists($mime, self::ALLOWED_MIMES)) {
            throw ValidationException::withMessages([
                'photo' => 'The image must be a JPG, PNG or WebP file.',
            ]);
        }

        if ($file->getSize() > self::MAX_KB * 1024) {
            throw ValidationException::withMessages([
                'photo' => 'The image must not be larger than 2 MB.',
            ]);
        }

        return $file->storeAs(
            $prefix,
            Str::uuid() . '.' . self::ALLOWED_MIMES[$mime],
            config('filesystems.default'),
        );
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk()->delete($path);
        }
    }

    /** Raw bytes + mime for the serving actions, or null when absent. */
    public function contents(?string $path): ?array
    {
        if (! $path || ! Storage::disk()->exists($path)) {
            return null;
        }

        return [
            'body' => Storage::disk()->get($path),
            'mime' => Storage::disk()->mimeType($path) ?: 'application/octet-stream',
        ];
    }
}
