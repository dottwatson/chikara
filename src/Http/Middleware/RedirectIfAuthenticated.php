<?php

namespace Chikara\Http\Middleware;

use Chikara\Chikara;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep an already signed-in user out of the guest pages.
 *
 * The guard is Chikara::guardName(), which is the configured panel guard or the default guard.
 */
class RedirectIfAuthenticated
{
    /**
     * Send a signed-in user to the dashboard and let a guest continue.
     *
     * @param  Request  $request  The current HTTP request.
     * @param  Closure  $next  The next middleware. It receives $request and returns the response.
     * @return Response A redirect to chikara.dashboard, or the response from $next.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard(Chikara::guardName())->check()) {
            return redirect()->route('chikara.dashboard');
        }

        return $next($request);
    }
}
