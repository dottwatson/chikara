<?php

namespace Chikara\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Set the application locale for a panel request.
 *
 * The locale is taken from the signed-in user when that user has a usable locale attribute or
 * property. Otherwise config("chikara.locale") is used. A value that is not a short language tag
 * is ignored, and the application locale stays as it was.
 */
class SetLocale
{
    /**
     * Choose a locale and continue the pipeline.
     *
     * @param  Request  $request  The current request. The user is read from it.
     * @param  Closure  $next  The next middleware. It receives $request and returns the response.
     * @return Response The response from $next.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->userLocale($request->user());

        if (! $this->usable($locale)) {
            $locale = config('chikara.locale');
        }

        if ($this->usable($locale)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }

    /**
     * Read a locale from the user, when the user exposes one.
     *
     * @param  mixed  $user  The authenticated user, or null. An Eloquent model is read through the locale attribute. Another object is read through a locale property.
     * @return mixed The locale value, or null when the user has none.
     */
    private function userLocale(mixed $user): mixed
    {
        if ($user instanceof Model) {
            return $user->hasAttribute('locale') ? $user->getAttribute('locale') : null;
        }

        if (is_object($user) && property_exists($user, 'locale')) {
            return $user->locale;
        }

        return null;
    }

    /**
     * Accept a short language tag such as "it" or "en_US".
     *
     * @param  mixed  $locale  Candidate locale.
     * @return bool True only for a string of two or three letters, optionally followed by a region of two to eight letters or digits.
     */
    private function usable(mixed $locale): bool
    {
        return is_string($locale)
            && preg_match('/^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})?$/', $locale) === 1;
    }
}
