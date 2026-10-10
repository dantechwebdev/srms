<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\CmsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CmsController extends Controller
{
    public function __construct(private readonly CmsService $cms) {}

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

        $this->cms->updateAnnouncement($announcement, $request->all());

        return back()->with('success', 'Announcement updated.');
    }

    public function destroyAnnouncement(Announcement $announcement): RedirectResponse
    {
        $this->cms->deleteAnnouncement($announcement);
        return back()->with('success', 'Announcement deleted.');
    }

    public function schoolInfo(): Response
    {
        return Inertia::render('Cms/SchoolInfo', [
            'info' => $this->cms->getSchoolInfo(),
        ]);
    }

    public function updateSchoolInfo(Request $request): RedirectResponse
    {
        $request->validate([
            'settings'   => ['required', 'array'],
            'settings.*' => ['nullable', 'string', 'max:500'],
        ]);

        $this->cms->updateSchoolInfo($request->get('settings', []));

        return back()->with('success', 'School information updated.');
    }
}
