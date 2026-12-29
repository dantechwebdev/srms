<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\SchoolInfo;
use Illuminate\Support\Collection;

class CmsService
{
    public function listAnnouncements(array $filters = []): Collection
    {
        return Announcement::with('createdBy')
            ->when(isset($filters['audience']), fn($q) => $q->where('audience', $filters['audience']))
            ->when(isset($filters['published']), fn($q) => $q->published())
            ->orderByDesc('created_at')
            ->get();
    }

    public function createAnnouncement(array $data, int $userId): Announcement
    {
        $status = $data['status'] ?? (($data['is_published'] ?? false) ? 'published' : 'draft');
        return Announcement::create([
            'title'        => $data['title'],
            'body'         => $data['body'],
            'audience'     => $data['audience'] ?? 'all',
            'status'       => $status,
            'is_published' => in_array($status, ['published', 'scheduled'], true),
            'published_at' => $status === 'published' ? now() : null,
            'scheduled_for' => $data['scheduled_for'] ?? null,
            'expires_at'   => $data['expires_at'] ?? null,
            'target_class_id' => $data['target_class_id'] ?? null,
            'attachment_path' => $data['attachment_path'] ?? null,
            'attachment_name' => $data['attachment_name'] ?? null,
            'created_by'   => $userId,
        ]);
    }

    public function updateAnnouncement(Announcement $announcement, array $data): Announcement
    {
        $status = $data['status'] ?? (($data['is_published'] ?? false) ? 'published' : 'draft');
        $announcement->update([
            'title'        => $data['title'],
            'body'         => $data['body'],
            'audience'     => $data['audience'] ?? 'all',
            'status'       => $status,
            'is_published' => in_array($status, ['published', 'scheduled'], true),
            'published_at' => $status === 'published' ? ($announcement->published_at ?? now()) : $announcement->published_at,
            'scheduled_for' => $data['scheduled_for'] ?? null,
            'archived_at'  => $status === 'archived' ? now() : null,
            'expires_at'   => $data['expires_at'] ?? null,
            'target_class_id' => $data['target_class_id'] ?? null,
            'attachment_path' => $data['attachment_path'] ?? $announcement->attachment_path,
            'attachment_name' => $data['attachment_name'] ?? $announcement->attachment_name,
        ]);

        return $announcement->fresh();
    }

    public function deleteAnnouncement(Announcement $announcement): void
    {
        $announcement->delete();
    }

    public function getSchoolInfo(?\App\Models\User $actor = null): array
    {
        // This module's own identity rows (values resolved per module).
        $settings = app(SettingsService::class);
        $levelId = $actor ? \App\Support\LevelModule::levelIdFor($actor)
            : \App\Support\LevelModule::currentLevelId();
        $settings->ensureDefaults();
        $groups = [];
        foreach ($settings->defaults() as $row) {
            $groups[$row['group']][] = array_merge($row, [
                'value' => $settings->get($row['key'], $row['value'], $levelId),
            ]);
        }
        return $groups;
    }

    public function updateSchoolInfo(array $settings, \App\Models\User $actor): void
    {
        // School information belongs to the actor's own module.
        app(SharedSettingsService::class)->updateSettings($actor, $settings);
    }
}
