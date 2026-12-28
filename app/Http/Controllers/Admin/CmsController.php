<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\CmsService;
use App\Services\SharedSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CmsController extends Controller
{
    public function __construct(
        private readonly CmsService $cms,
        private readonly SharedSettingsService $shared,
    ) {}

    public function announcements(): Response
    {
        return Inertia::render('Cms/Announcements', [
            'announcements' => $this->cms->listAnnouncements(),
        ]);
    }

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        $request->validate([
            'title'        => ['required', 'string', 'max:200'],
            'body'         => ['required', 'string'],
            'audience'     => ['required', 'in:all,students,teachers,parents'],
            'is_published' => ['boolean'],
            'expires_at'   => ['nullable', 'date', 'after:today'],
        ]);

        $this->cms->createAnnouncement($request->all(), $request->user()->id);

        return back()->with('success', 'Announcement created.');
    }

    public function updateAnnouncement(Request $request, Announcement $announcement): RedirectResponse
    {
        $request->validate([
            'title'        => ['required', 'string', 'max:200'],
            'body'         => ['required', 'string'],
            'audience'     => ['required', 'in:all,students,teachers,parents'],
            'is_published' => ['boolean'],
            'expires_at'   => ['nullable', 'date'],
        ]);

        $this->authorizeAnnouncement($request, $announcement);
        $this->cms->updateAnnouncement($announcement, $request->all());

        return back()->with('success', 'Announcement updated.');
    }

    public function destroyAnnouncement(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->authorizeAnnouncement($request, $announcement);
        $this->cms->deleteAnnouncement($announcement);
        return back()->with('success', 'Announcement deleted.');
    }

    public function schoolInfo(Request $request): Response
    {
        return Inertia::render('Cms/SchoolInfo', [
            'info' => $this->shared->schoolInfoForPage($request->user()),
            'sharedSettings' => $this->shared->payload($request->user()),
        ]);
    }

    public function updateSchoolInfo(Request $request): RedirectResponse
    {
        $request->validate([
            'settings'   => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:500'],
        ]);

        // School information is this module's own identity/branding.
        $this->shared->updateSettings($request->user(), $request->get('settings', []));

        return back()->with('success', 'School information updated.');
    }

    /**
     * Announcements belong to the module that created them (enforced
     * by level scoping). Legacy announcements with no module predate
     * modules; any module administrator may clean them up.
     */
    private function authorizeAnnouncement(Request $request, Announcement $announcement): void
    {
        if ($announcement->school_level_id === null) {
            $this->shared->authorizeManage($request->user());
        }
    }
}
