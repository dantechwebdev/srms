<?php

namespace App\Services\ReportCard;

use App\Enums\ReportCardState;
use App\Exceptions\ReportCardException;
use App\Models\ReportCard;

class ReportCardStateMachine
{
    /**
     * Transition a report card to a new state, enforcing the allowed
     * transition graph defined on the enum.
     *
     * @throws ReportCardException
     */
    public function transition(ReportCard $card, ReportCardState $to): ReportCard
    {
        $from = $card->state;

        if (! $from->canTransitionTo($to)) {
            throw ReportCardException::invalidTransition($from, $to);
        }

        $timestamps = match($to) {
            ReportCardState::Generated => ['generated_at' => now()],
            ReportCardState::Locked    => ['locked_at'    => now()],
            ReportCardState::Published => ['published_at' => now()],
            default                    => [],
        };

        $card->update(array_merge(['state' => $to], $timestamps));

        return $card->fresh();
    }

    /**
     * Assert a card is in an expected state, throw if not.
     *
     * @throws ReportCardException
     */
    public function assertState(ReportCard $card, ReportCardState $expected): void
    {
        if ($card->state !== $expected) {
            throw ReportCardException::wrongState($card->state, $expected);
        }
    }

    /**
     * Assert a card is editable (Draft or Generated).
     *
     * @throws ReportCardException
     */
    public function assertEditable(ReportCard $card): void
    {
        if (! $card->state->isEditable()) {
            throw ReportCardException::notEditable($card->state);
        }
    }
}
