<?php

namespace App\Services\Concerns;

/**
 * Shared status/progress derivation for the super-admin and level-admin
 * setup wizards, so both speak the same language:
 *
 *  - complete          underlying records exist (always derived, never stored)
 *  - incomplete        not done yet, and its prerequisites are met
 *  - blocked           not done, and a prerequisite step is incomplete
 *  - optional-skipped  optional step the admin explicitly skipped
 *                      (persisted in setup_progress; revisit any time)
 *
 * Progress % counts required steps only. Skipping an optional step
 * never inflates or deflates it, and a skipped step that later becomes
 * complete in reality reports "complete" again.
 */
trait FinalizesSetupSteps
{
    /**
     * @param  list<array<string, mixed>>  $steps  raw steps with done/optional/blocked_by
     * @param  list<string>  $skippedKeys
     * @return array{steps: list<array<string, mixed>>, percent: int, complete: bool,
     *               next_step: ?array<string, mixed>, progress: array<string, int>}
     */
    private function finalizeSetupSteps(array $steps, array $skippedKeys): array
    {
        $byKey = collect($steps)->keyBy('key');

        foreach ($steps as &$step) {
            $step['skipped'] = in_array($step['key'], $skippedKeys, true) && ! $step['done'];
            $blocker = $step['blocked_by'] ?? null;
            $step['blocked'] = ! $step['done']
                && $blocker !== null
                && ! ($byKey[$blocker]['done'] ?? false);
            $step['blocked_by_label'] = $step['blocked']
                ? ($byKey[$blocker]['label'] ?? $blocker)
                : null;
            $step['status'] = match (true) {
                $step['done'] => 'complete',
                $step['skipped'] => 'optional-skipped',
                $step['blocked'] => 'blocked',
                default => 'incomplete',
            };
        }
        unset($step);

        $required = array_values(array_filter($steps, fn ($s) => ! $s['optional']));
        $optional = array_values(array_filter($steps, fn ($s) => $s['optional']));
        $requiredDone = count(array_filter($required, fn ($s) => $s['done']));

        // Resume point: first required step that can actually be worked
        // on now. Blocked required steps imply an earlier incomplete
        // prerequisite, which is itself the resume point.
        $next = null;
        foreach ($steps as $step) {
            if (! $step['optional'] && $step['status'] === 'incomplete') {
                $next = $step;
                break;
            }
        }

        return [
            'steps' => $steps,
            'percent' => count($required) > 0
                ? (int) round($requiredDone / count($required) * 100)
                : 100,
            'complete' => $requiredDone === count($required),
            'next_step' => $next,
            'progress' => [
                'required_done' => $requiredDone,
                'required_total' => count($required),
                'optional_done' => count(array_filter($optional, fn ($s) => $s['done'])),
                'optional_total' => count($optional),
                'optional_skipped' => count(array_filter($optional, fn ($s) => $s['status'] === 'optional-skipped')),
            ],
        ];
    }
}
