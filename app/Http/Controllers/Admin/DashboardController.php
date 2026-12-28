<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/**
 * There is no whole-school Super Admin dashboard. A module
 * administrator's dashboard is their own level workspace; this legacy
 * URL redirects there.
 */
class DashboardController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('level-admin.dashboard');
    }
}
