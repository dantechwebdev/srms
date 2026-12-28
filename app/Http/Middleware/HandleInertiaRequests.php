<?php

namespace App\Http\Middleware;

use App\Services\SettingsService;
use App\Services\SetupPromptService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Middleware;
use Throwable;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $request->user() ? [
                    'id'    => $request->user()->id,
                    'name'  => $request->user()->name,
                    'email' => $request->user()->email,
                    'role'  => $request->user()->role?->value,
                    'school_level_id' => $request->user()->school_level_id,
                ] : null,
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error'   => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
            ],
            // Closures are evaluated lazily, only when a page is rendered.
            'school' => fn () => $this->shared()['school'],
            // The authenticated account's level module (server-derived;
            // drives navigation and pupil/student terminology).
            'module' => fn () => \App\Support\LevelModule::sharedPayload($request->user()),
            'labels' => fn () => $this->shared()['labels'],
            // First-login setup choice (admin / level_admin only, until
            // dismissed or setup completes). Rendered by SetupPrompt.jsx
            // in the layout; never blocks the dashboard. Fail-safe: a
            // pre-migration database must not take down any page.
            'setupPrompt' => function () use ($request) {
                try {
                    return app(SetupPromptService::class)->promptFor($request->user());
                } catch (Throwable) {
                    return null;
                }
            },
        ]);
    }

    /**
     * The school's own name and terminology labels, sent to every page so
     * the layout and forms speak the school's language (e.g. "Arm" vs
     * "House") from one configured source. Cached, and busted whenever
     * settings change (SettingsService::update). If settings cannot be read
     * — a fresh database before migrations, say — fall back to neutral
     * defaults rather than taking down the login page.
     *
     * @return array{school: array{name: string}, labels: array<string, string>}
     */
    private function shared(): array
    {
        try {
            return Cache::remember(SettingsService::SHARED_CACHE_KEY, 300, function (): array {
                $settings = app(SettingsService::class);
                $terms    = $settings->terminology();

                return [
                    'school' => [
                        'name' => (string) $settings->get('school_name', 'School'),
                        // Branding for layouts: render when non-null.
                        'logo_url' => $settings->get('school_logo_path') ? '/school-logo' : null,
                    ],
                    'labels' => [
                        'class'   => $terms['class_label'],
                        'stream'  => $terms['stream_label'],
                        'term'    => $terms['term_label'],
                        'session' => $terms['session_label'],
                    ],
                ];
            });
        } catch (Throwable) {
            return [
                'school' => ['name' => 'School', 'logo_url' => null],
                'labels' => ['class' => 'Class', 'stream' => 'Arm', 'term' => 'Term', 'session' => 'Session'],
            ];
        }
    }
}
