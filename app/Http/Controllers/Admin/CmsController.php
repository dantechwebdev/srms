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

    public function announcements(\Illuminate\Http\Request $request): Response
    {
        return Inertia::render('Cms/Announcements', [
            'announcements' => $this->cms->listAnnouncements(),
            'classes' => \App\Models\SchoolClass::where('school_level_id', $request->user()->school_level_id)
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeAnnouncement(Request $request): RedirectResponse
    {
        $request->validate([
            'title'        => ['required', 'string', 'max:200'],
            'body'         => ['required', 'string'],
            'audience'     => ['required', 'in:all,students,pupils,teachers,parents,public'],
            'is_published' => ['boolean'],
            'status' => ['nullable', 'in:draft,scheduled,published,archived'],
            'scheduled_for' => ['nullable', 'date', 'required_if:status,scheduled'],
            'target_class_id' => ['nullable', \App\Support\LevelModule::existsInModule('school_classes')],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:pdf,doc,docx,jpg,jpeg,png,webp,txt'],
            'expires_at'   => ['nullable', 'date', 'after:today'],
        ]);

        $data = $request->except('attachment');
        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('announcements', 'local');
            $data['attachment_name'] = $request->file('attachment')->getClientOriginalName();
        }
        $this->cms->createAnnouncement($data, $request->user()->id);

        return back()->with('success', 'Announcement created.');
    }

    public function updateAnnouncement(Request $request, Announcement $announcement): RedirectResponse
    {
        $request->validate([
            'title'        => ['required', 'string', 'max:200'],
            'body'         => ['required', 'string'],
            'audience'     => ['required', 'in:all,students,pupils,teachers,parents,public'],
            'is_published' => ['boolean'],
            'status' => ['nullable', 'in:draft,scheduled,published,archived'],
            'scheduled_for' => ['nullable', 'date', 'required_if:status,scheduled'],
            'target_class_id' => ['nullable', \App\Support\LevelModule::existsInModule('school_classes')],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:pdf,doc,docx,jpg,jpeg,png,webp,txt'],
            'expires_at'   => ['nullable', 'date'],
        ]);

        $this->authorizeAnnouncement($request, $announcement);
        $data = $request->except('attachment');
        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('announcements', 'local');
            $data['attachment_name'] = $request->file('attachment')->getClientOriginalName();
        }
        $this->cms->updateAnnouncement($announcement, $data);

        return back()->with('success', 'Announcement updated.');
    }

    public function archiveAnnouncement(Request $request, Announcement $announcement): RedirectResponse
    {
        $this->authorizeAnnouncement($request, $announcement);
        $announcement->update(['status' => 'archived', 'is_published' => false, 'archived_at' => now()]);
        return back()->with('success', 'Announcement archived.');
    }

    public function downloadAttachment(Request $request, Announcement $announcement): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeAnnouncement($request, $announcement);
        abort_unless($announcement->attachment_path, 404);
        return \Illuminate\Support\Facades\Storage::disk('local')
            ->download($announcement->attachment_path, $announcement->attachment_name);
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
