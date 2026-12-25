<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;

/**
 * First-login setup choice for admin + level_admin.
 *
 * Shown (as an Inertia shared prop, rendered by SetupPrompt.jsx in
 * the layout) only while ALL of these hold:
 *  - the user is an admin or level_admin,
 *  - they have never dismissed the prompt
 *    (users.setup_prompt_dismissed_at is null), and
 *  - their setup wizard is not already complete.
 *
 * Choosing "Go to Dashboard" dismisses it permanently for that user;
 * the wizard stays reachable from the nav. The dashboard itself is
 * never blocked — this is a choice banner/modal, not a gate.
 */
class SetupPromptService
{
    public function __construct(
        private readonly SetupChecklistService $central,
        private readonly LevelSetupService $level,
    ) {}

    /** @return ?array<string, mixed> null when no prompt should show */
    public function promptFor(?User $user): ?array
    {
        if ($user === null || $user->setup_prompt_dismissed_at !== null) {
            return null;
        }

        if ($user->role === UserRole::Admin) {
            $summary = $this->central->summary($user);
            $dismissHref = '/admin/setup/dismiss-prompt';
        } elseif ($user->role === UserRole::LevelAdmin) {
            if ($this->level->levelFor($user) === null) {
                return null; // inactive/unscoped workspace: dashboard 403s anyway
            }
            $summary = $this->level->summary($user);
            $dismissHref = '/level-admin/setup/dismiss-prompt';
        } else {
            return null;
        }

        if ($summary['complete']) {
            return null;
        }

        return [
            'show' => true,
            'role' => $user->role->value,
            'percent' => $summary['percent'],
            'next_step' => $summary['next_step']
                ? ['key' => $summary['next_step']['key'], 'label' => $summary['next_step']['label']]
                : null,
            'wizard_href' => $summary['wizard_href'],
            'dashboard_href' => $summary['dashboard_href'],
            'dismiss_href' => $dismissHref,
        ];
    }

    /**
     * Dismiss permanently for this user. Idempotent: the first
     * dismissal timestamp is kept on retry.
     */
    public function dismiss(User $user): void
    {
        if ($user->setup_prompt_dismissed_at === null) {
            $user->forceFill(['setup_prompt_dismissed_at' => now()])->save();
        }
    }
}
