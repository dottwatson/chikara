<?php

namespace Chikara\Http\Controllers;

use Chikara\Chikara;
use Chikara\Http\AttemptLimiter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Login and logout for the panel guard.
 *
 * create() shows the form. store() checks the login rate limit, then attempts email and password
 * on Chikara::guardName() and regenerates the session. A failed attempt is counted and reported on
 * the email field. destroy() logs out, invalidates the session, and returns to the login page.
 */
class SessionController
{
    /**
     * Show the login form.
     *
     * @return View The chikara::auth.login view.
     */
    public function create(): View
    {
        return view('chikara::auth.login');
    }

    /**
     * Authenticate the posted credentials.
     *
     * @param  Request  $request  Email, password, and the optional remember flag.
     * @return RedirectResponse The intended URL, or the dashboard. A failed attempt throws ValidationException.
     */
    public function store(Request $request): RedirectResponse
    {
        AttemptLimiter::ensure($request, 'login');

        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::guard(Chikara::guardName())->attempt($credentials, $request->boolean('remember'))) {
            AttemptLimiter::hit($request, 'login');

            throw ValidationException::withMessages([
                'email' => __('chikara::chikara.auth.failed'),
            ]);
        }

        AttemptLimiter::clear($request, 'login');
        $request->session()->regenerate();

        return redirect()->intended(route('chikara.dashboard'));
    }

    /**
     * Log the guard user out and invalidate the session.
     *
     * @param  Request  $request  The request whose session is invalidated.
     * @return RedirectResponse Redirect to the login route.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard(Chikara::guardName())->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('chikara.login');
    }
}
