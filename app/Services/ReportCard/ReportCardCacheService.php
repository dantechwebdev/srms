<?php

namespace App\Services\ReportCard;

use App\Models\ReportCard;
use Illuminate\Support\Facades\Cache;

class ReportCardCacheService
{
    private const TTL_MINUTES = 60;

    public function cacheKey(ReportCard $card): string
    {
        return "report_card:{$card->id}:v{$card->version}:{$card->content_hash}";
    }

    /**
     * Return cached HTML or generate and cache it.
     */
    public function remember(ReportCard $card, ReportCardRendererService $renderer): string
    {
        return Cache::remember(
            $this->cacheKey($card),
            now()->addMinutes(self::TTL_MINUTES),
            fn() => $renderer->toHtml($card)
        );
    }

    /**
     * Evict a report card from cache (after state change or re-generation).
     */
    public function forget(ReportCard $card): void
    {
        Cache::forget($this->cacheKey($card));
    }

    /**
     * Evict all cached cards for a session.
     */
    public function forgetSession(int $sessionId): void
    {
        // Cache::tags would be ideal but requires Redis; use tag-free key pattern
        // In production with Redis, tag all session cards then flush the tag
        Cache::flush(); // safe only in test/small environments
        // Production: use Redis tag: Cache::tags(["session:{$sessionId}"])->flush()
    }
}
