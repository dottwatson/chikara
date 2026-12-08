<?php

namespace Chikara\Http;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Rate limit for the panel login and password forms.
 *
 * Five attempts are kept for 60 seconds. The bucket key is the bucket name, the transliterated
 * lowercase email from the request, and the client IP. ensure() throws a validation error on the
 * email field when the bucket is already full, and fires the Lockout event. hit() records one
 * failure. clear() forgets the bucket after a success.
 */
final class AttemptLimiter
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    /**
     * Stop the request when this bucket has already reached five attempts.
     *
     * @param  Request  $request  Source of the email input and the client IP.
     * @param  string  $bucket  Name that separates login from password resets.
     * @return void Throws ValidationException on the email field when the limit is reached.
     */
    public static function ensure(Request $request, string $bucket): void
    {
        if (! RateLimiter::tooManyAttempts(self::key($request, $bucket), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($request));

        throw ValidationException::withMessages([
            'email' => __('chikara::chikara.auth.throttle', [
                'seconds' => RateLimiter::availableIn(self::key($request, $bucket)),
            ]),
        ]);
    }

    /**
     * Record one failed attempt in this bucket.
     *
     * @param  Request  $request  Source of the email input and the client IP.
     * @param  string  $bucket  Name that separates login from password resets.
     */
    public static function hit(Request $request, string $bucket): void
    {
        RateLimiter::hit(self::key($request, $bucket), self::DECAY_SECONDS);
    }

    /**
     * Forget the attempts stored for this bucket.
     *
     * @param  Request  $request  Source of the email input and the client IP.
     * @param  string  $bucket  Name that separates login from password resets.
     */
    public static function clear(Request $request, string $bucket): void
    {
        RateLimiter::clear(self::key($request, $bucket));
    }

    /**
     * Build the rate-limiter key for this request and bucket.
     *
     * @param  Request  $request  Source of the email input and the client IP.
     * @param  string  $bucket  Prefix of the key.
     * @return string "{bucket}|{email}|{ip}". The email is lowercased and transliterated.
     */
    private static function key(Request $request, string $bucket): string
    {
        $email = Str::transliterate(Str::lower((string) $request->input('email')));

        return $bucket.'|'.$email.'|'.$request->ip();
    }
}
