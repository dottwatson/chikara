<?php

namespace Chikara\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $locale = is_object($user) ? ($user->locale ?? null) : null;

        if (! is_string($locale) || $locale === '') {
            $locale = config('chikara.locale');
        }

        if (is_string($locale) && $locale !== '') {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
