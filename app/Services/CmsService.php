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

    public function getSchoolInfo(): array
    {
        return SchoolInfo::all()->groupBy('group')->toArray();
    }

    public function updateSchoolInfo(array $settings): void
    {
        // Same allowlist as SettingsService: only application-defined
        // setting keys may be written, never arbitrary request keys.
        app(SettingsService::class)->update($settings);
    }
}
