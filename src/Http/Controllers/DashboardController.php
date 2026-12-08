<?php

namespace Chikara\Http\Controllers;

use Illuminate\View\View;

/**
 * Renders the panel home page after login. It does not load entity data.
 */
class DashboardController
{
    /**
     * Render the dashboard view.
     *
     * @return View The Blade view chikara::dashboard.
     */
    public function index(): View
    {
        return view('chikara::dashboard');
    }
}
