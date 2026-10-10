<?php

namespace App\Services\ReportCard;

use App\Enums\ReportCardState;
use App\Exceptions\ReportCardException;
use App\Models\ReportCard;

class ReportCardLockService
{
    public function __construct(
        private readonly ReportCardStateMachine $stateMachine,
        private readonly ReportCardAuditService $audit,
    ) {}

    /**
     * Lock a generated report card, preventing further edits.
     * Locking is a prerequisite for publishing.
     *
     * @throws ReportCardException
     */
    public function lock(ReportCard $card, int $lockedBy): ReportCard
    {
        $fromState = $card->state->value;

        $card = $this->stateMachine->transition($card, ReportCardState::Locked);
        $card->update(['locked_by' => $lockedBy]);

        $this->audit->logTransition($card, $fromState, ReportCardState::Locked->value, $lockedBy);

        return $card->fresh();
    }

    /**
     * Unlock a locked report card back to Generated state for corrections.
     * Cannot unlock a published card.
     *
     * @throws ReportCardException
     */
    public function unlock(ReportCard $card, int $unlockedBy): ReportCard
    {
        $fromState = $card->state->value;

        $card = $this->stateMachine->transition($card, ReportCardState::Generated);
        $card->update(['locked_by' => null, 'locked_at' => null]);

        $this->audit->logTransition($card, $fromState, ReportCardState::Generated->value, $unlockedBy);

        return $card->fresh();
    }

    /**
     * Whether this card is currently locked (and not yet published).
     */
    public function isLocked(ReportCard $card): bool
    {
        return $card->state === ReportCardState::Locked;
    }
}
