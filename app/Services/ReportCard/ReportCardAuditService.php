<?php

namespace App\Services\ReportCard;

use App\Models\ReportCard;
use App\Models\ReportCardAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ReportCardAuditService
{
    /**
     * Record any action taken on a report card.
     */
    public function log(
        ReportCard $card,
        string     $action,
        ?int       $actorId   = null,
        ?string    $fromState = null,
        ?string    $toState   = null,
        array      $metadata  = [],
        ?Request   $request   = null,
    ): ReportCardAuditLog {
        return ReportCardAuditLog::create([
            'report_card_id' => $card->id,
            'actor_id'       => $actorId ?? auth()->id(),
            'action'         => $action,
            'from_state'     => $fromState,
            'to_state'       => $toState,
            'ip_address'     => $request?->ip() ?? request()->ip(),
            'user_agent'     => $request?->userAgent() ?? request()->userAgent(),
            'metadata'       => $metadata,
        ]);
    }

    /**
     * Log a state transition.
     */
    public function logTransition(
        ReportCard $card,
        string     $fromState,
        string     $toState,
        ?int       $actorId = null,
        array      $metadata = [],
    ): ReportCardAuditLog {
        return $this->log(
            card:      $card,
            action:    "state_transition:{$fromState}->{$toState}",
            actorId:   $actorId,
            fromState: $fromState,
            toState:   $toState,
            metadata:  $metadata,
        );
    }

    /**
     * Log a PIN-based view (public access event).
     */
    public function logPinView(ReportCard $card, string $pin, string $ip): ReportCardAuditLog
    {
        return $this->log(
            card:     $card,
            action:   'pin_view',
            actorId:  null,
            metadata: ['pin_prefix' => substr($pin, 0, 3) . '…', 'ip' => $ip],
        );
    }

    /**
     * Retrieve the full audit trail for a report card.
     */
    public function trail(ReportCard $card): Collection
    {
        return $card->auditLogs()
            ->with('actor')
            ->orderBy('created_at')
            ->get();
    }
}
