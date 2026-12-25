<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SetupChecklistService;
use Inertia\Inertia;
use Inertia\Response;

class SetupController extends Controller
{
    public function __construct(private readonly SetupChecklistService $setup) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Setup', [
            'setup' => $this->setup->summary(),
        ]);
    }
}
