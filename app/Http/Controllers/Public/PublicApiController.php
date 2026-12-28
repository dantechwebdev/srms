<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;

/**
 * Read-only public API for an external/bespoke school website frontend
 * (mandate Sections 13-14: "Public Website → API → SMS backend"). Every
 * field returned here is identical to what the managed public website
 * page itself shows — this is the same data behind a stable, versioned
 * JSON contract, not a doorway into the rest of the SMS database.
 */
class PublicApiController extends Controller
{
    public function __construct(private readonly SettingsService $settings) {}

    public function school(\Illuminate\Http\Request $request): JsonResponse
    {
        $key = $request->attributes->get('public_api_key');
        $levelId = $key?->school_level_id ?? $this->settings->publicLevelId($request->query('module'));
        return response()->json(['data' => $this->settings->websiteContent($levelId)]);
    }

    public function news(\Illuminate\Http\Request $request): JsonResponse
    {
        $key = $request->attributes->get('public_api_key');
        $levelId = $key?->school_level_id ?? $this->settings->publicLevelId($request->query('module'));
        $news = Announcement::query()
            ->when($levelId, fn ($q) => $q->where(fn ($w) => $w->where('school_level_id', $levelId)->orWhereNull('school_level_id')))
            ->published()
            ->forAudience('all')
            ->orderByDesc('published_at')
            ->limit(20)
            ->get(['title', 'body', 'published_at'])
            ->map(fn (Announcement $a) => [
                'title'        => $a->title,
                'body'         => $a->body,
                'published_at' => $a->published_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $news]);
    }
}
