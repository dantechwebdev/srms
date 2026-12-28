<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DataExportService;
use App\Services\SharedSettingsService;
use App\Support\LevelModule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Lets a module administrator export their own module's data at any
 * time, including while the service is suspended (mandate Section 25:
 * "A school leaving the service does not automatically transfer
 * ownership of its data to Nexora... do not build destructive 'pay or
 * lose everything immediately' behavior"). This is available
 * unconditionally — it does not require Nexora's involvement to use,
 * even though Nexora can also trigger an export on the school's
 * behalf through the provider boundary during an actual handover.
 *
 * Scope: generation, listing and download are all restricted to the
 * administrator's own module. Export filenames encode their scope
 * (srms-export-level{id}-… / srms-export-installation-…); an
 * installation-wide provider-handover export (and any pre-scoping
 * legacy export) may only be listed/downloaded by administrators of
 * the module that owns shared installation settings.
 */
class DataExportController extends Controller
{
    public function __construct(
        private readonly DataExportService $exports,
        private readonly SharedSettingsService $shared,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Admin/DataExport', [
            'files' => collect(Storage::disk('local')->files('exports'))
                ->filter(fn ($f) => str_ends_with($f, '.zip'))
                ->filter(fn ($f) => $this->canAccess($request, basename($f)))
                ->map(fn ($f) => [
                    'name' => basename($f),
                    'size_mb' => round(Storage::disk('local')->size($f) / 1_048_576, 2),
                    'created_at' => \Illuminate\Support\Carbon::createFromTimestamp(Storage::disk('local')->lastModified($f))->toIso8601String(),
                ])
                ->sortByDesc('created_at')
                ->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $levelId = LevelModule::levelIdFor($request->user());
            abort_unless($levelId !== null, 403, 'Your school-level workspace is not active.');

            $this->exports->export($levelId);

            Log::channel('stack')->info('Data export generated', [
                'requested_by' => $request->user()->id,
                'school_level_id' => $levelId,
            ]);

            return back()->with('success', 'Export generated. Download it below.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('stack')->error('Data export failed', ['error' => $e->getMessage()]);

            return back()->withErrors(['general' => 'Export failed. Please try again or contact support.']);
        }
    }

    public function download(Request $request, string $filename): BinaryFileResponse
    {
        abort_unless(preg_match('/^srms-export-[\w\-]+\.zip$/', $filename), 404);
        abort_unless($this->canAccess($request, $filename), 404);

        $path = "exports/{$filename}";
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->download(Storage::disk('local')->path($path));
    }

    /**
     * A module export belongs to that module; an installation-wide
     * (or legacy unscoped) export belongs to the shared-settings
     * owner module. Other modules cannot even see it listed.
     */
    private function canAccess(Request $request, string $filename): bool
    {
        if (preg_match('/^srms-export-level(\d+)-/', $filename, $m)) {
            return (int) $m[1] === LevelModule::levelIdFor($request->user());
        }

        return $this->shared->canManage($request->user());
    }
}
