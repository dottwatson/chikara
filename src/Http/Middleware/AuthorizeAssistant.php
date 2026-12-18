<?php

namespace Chikara\Http\Middleware;

use Chikara\Chikara;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Require the assistant permission when chikara.ai.permission is set.
 *
 * A missing or empty permission leaves the assistant open to every signed-in user.
 * A signed-in user without the ability receives 403.
 */
class AuthorizeAssistant
{
    /**
     * Allow the request when the current user may use the assistant.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Chikara::aiAllowed(), 403);

        return $next($request);
    }
}
