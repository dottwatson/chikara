<?php

namespace Chikara\Http\Middleware;

use Chikara\Chikara;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * Require a signed-in user on the panel guard, and send guests to the login page.
 *
 * middleware() is the stack routes() puts on the authenticated group. A non-empty chikara.gate
 * ability is appended as can:. A JSON or ajax guest receives 401 JSON. Any other guest is
 * redirected to chikara.login.
 */
class Authenticate extends Middleware
{
    /**
     * Build the authenticated middleware stack.
     *
     * @return list<class-string|string> This middleware, with the guard when one is configured, plus can:{gate} when chikara.gate is a non-empty string.
     */
    public static function middleware(): array
    {
        $guard = Chikara::guardName();
        $middleware = [$guard === null ? self::class : self::class.':'.$guard];
        $gate = config('chikara.gate');

        if (! is_string($gate)) {
            return $middleware;
        }

        $gate = trim($gate);

        if ($gate === '') {
            return $middleware;
        }

        $middleware[] = 'can:'.$gate;

        return $middleware;
    }

    /**
     * Reject a guest.
     *
     * @param  mixed  $request  The request that failed authentication. A JSON or ajax request receives a 401 JSON body.
     * @param  array<int, string|null>  $guards  Guards Laravel tried.
     * @return never Always throws. JSON and ajax throw HttpResponseException. Other requests use the parent redirect.
     */
    protected function unauthenticated($request, array $guards): never
    {
        if ($request->expectsJson() || $request->ajax()) {
            throw new HttpResponseException(response()->json([
                'message' => 'Unauthenticated.',
            ], 401));
        }

        parent::unauthenticated($request, $guards);
    }

    /**
     * Choose the guest redirect.
     *
     * @param  Request  $request  The request that failed authentication. It is not read; the login route is fixed.
     * @return string|null The chikara.login URL.
     */
    protected function redirectTo(Request $request): ?string
    {
        return route('chikara.login');
    }
}
