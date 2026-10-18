<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DataExportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Lets a school's own admin export all of their school's data at any
 * time, including while the service is suspended (mandate Section 25:
 * "A school leaving the service does not automatically transfer
 * ownership of its data to Nexora... do not build destructive 'pay or
 * lose everything immediately' behavior"). This is available to the
 * school unconditionally — it does not require Nexora's involvement to
 * use, even though Nexora can also trigger an export on the school's
 * behalf through the provider boundary during an actual handover.
 */
class DataExportController extends Controller
{
    public function __construct(private readonly DataExportService $exports) {}

    public function index(): Response
    {
        return Inertia::render('Admin/DataExport', [
            'files' => collect(Storage::disk('local')->files('exports'))
                ->filter(fn ($f) => str_ends_with($f, '.zip'))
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
            $this->exports->export();

            Log::channel('stack')->info('Data export generated', ['requested_by' => $request->user()->id]);

            return back()->with('success', 'Export generated. Download it below.');
        } catch (\Throwable $e) {
            Log::channel('stack')->error('Data export failed', ['error' => $e->getMessage()]);

            return back()->withErrors(['general' => 'Export failed. Please try again or contact support.']);
        }
    }

    public function download(string $filename): BinaryFileResponse
    {
        abort_unless(preg_match('/^srms-export-[\w\-]+\.zip$/', $filename), 404);

        $path = "exports/{$filename}";
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->download(Storage::disk('local')->path($path));
    }
}
