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
        return Announcement::create([
            'title'        => $data['title'],
            'body'         => $data['body'],
            'audience'     => $data['audience'] ?? 'all',
            'is_published' => (bool) ($data['is_published'] ?? false),
            'published_at' => ($data['is_published'] ?? false) ? now() : null,
            'expires_at'   => $data['expires_at'] ?? null,
            'created_by'   => $userId,
        ]);
    }

    public function updateAnnouncement(Announcement $announcement, array $data): Announcement
    {
        $wasPublished = $announcement->is_published;
        $nowPublished = (bool) ($data['is_published'] ?? false);

        $announcement->update([
            'title'        => $data['title'],
            'body'         => $data['body'],
            'audience'     => $data['audience'] ?? 'all',
            'is_published' => $nowPublished,
            'published_at' => (!$wasPublished && $nowPublished) ? now() : $announcement->published_at,
            'expires_at'   => $data['expires_at'] ?? null,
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
