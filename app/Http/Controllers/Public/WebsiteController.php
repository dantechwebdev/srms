<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\SettingsService;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The school's own public-facing website — part of the standard managed
 * service (mandate Section 12). This is NOT the Nexora marketing site
 * (that is a separate, standalone product). No authentication, no
 * session state; content comes entirely from
 * SettingsService::websiteContent() and published, public-audience
 * announcements.
 */
class WebsiteController extends Controller
{
    public function __construct(private readonly SettingsService $settings) {}

    public function index(): Response
    {
        $content = $this->settings->websiteContent();

        abort_unless($content['enabled'], 404);

        $news = Announcement::query()
            ->published()
            ->forAudience('all')
            ->orderByDesc('published_at')
            ->limit(6)
            ->get(['title', 'body', 'published_at']);

        return Inertia::render('Public/Website', [
            'school' => $content,
            'news'   => $news,
        ]);
    }
}
