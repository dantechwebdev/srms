<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\GuardianAccessService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(private readonly GuardianAccessService $access) {}

    public function index(Request $request): Response
    {
        $children = $this->access->childrenOf($request->user());

        $announcements = Announcement::query()
            ->published()
            ->forAudience('parents')
            ->orderByDesc('published_at')
            ->limit(10)
            ->get();

        return Inertia::render('Parent/Dashboard', [
            'children'      => $children->map(fn ($s) => [
                'id' => $s->id, 'full_name' => $s->full_name, 'admission_number' => $s->admission_number,
                'class' => $s->class?->name, 'stream' => $s->stream?->name,
            ]),
            'announcements' => $announcements,
            'hasProfile'    => $this->access->guardianFor($request->user()) !== null,
        ]);
    }
}
