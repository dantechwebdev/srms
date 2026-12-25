<?php

namespace App\Http\Controllers\LevelAdmin;

use App\Http\Controllers\Controller;
use App\Services\DashboardMetricsService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Level Admin dashboard: every figure is scoped to the caller's own
 * school level by DashboardMetricsService::levelAdmin() — no other
 * level's students, teachers, attendance or results can appear here.
 */
class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardMetricsService $metrics,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user()->load('schoolLevel');
        $level = $user->schoolLevel;

        abort_unless($level && $level->is_active, 403, 'Your school-level workspace is not active.');

        $metrics = $this->metrics->levelAdmin($level);

        return Inertia::render('LevelAdmin/Dashboard', [
            'schoolLevel' => [
                'id' => $level->id,
                'code' => $level->code,
                'name' => $level->name,
            ],
            // Legacy keys (classes/students/teachers) preserved inside stats.
            'stats' => $metrics['stats'],
            'metrics' => $metrics,
        ]);
    }
}
