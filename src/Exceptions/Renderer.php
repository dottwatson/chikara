<?php

namespace Chikara\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Render 403, 404, and 419 inside the panel prefix.
 *
 * Requests outside config("chikara.prefix") are ignored and return null, so Laravel keeps its own
 * handling. A JSON or ajax request receives a JSON message. A normal request receives the matching
 * chikara::errors view. Token mismatch is 419, an authorization failure is 403, and an HTTP
 * exception keeps its status. Any other status is ignored.
 */
class Renderer
{
    /**
     * Render a panel error, or decline when this renderer does not own it.
     *
     * @param  Throwable  $e  The exception being rendered.
     * @param  Request  $request  The request that failed. The prefix and the JSON expectation are read from it.
     * @return Response|null The panel response, or null when the request is outside the panel or the status is not 403, 404, or 419.
     */
    public static function render(Throwable $e, Request $request): ?Response
    {
        $prefix = trim((string) config('chikara.prefix'), '/');

        if ($prefix === '' || ! $request->is($prefix, $prefix.'/*')) {
            return null;
        }

        $status = match (true) {
            $e instanceof TokenMismatchException => 419,
            $e instanceof AuthorizationException => 403,
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            default => null,
        };

        if (! in_array($status, [403, 404, 419], true)) {
            return null;
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => self::message($status),
            ], $status);
        }

        return response()->view('chikara::errors.'.$status, [], $status);
    }

    /**
     * The short English message used in the JSON body.
     *
     * @param  int  $status  403, 419, or anything else.
     * @return string "Forbidden.", "Page Expired.", or "Not Found." for every other status.
     */
    private static function message(int $status): string
    {
        return match ($status) {
            403 => 'Forbidden.',
            419 => 'Page Expired.',
            default => 'Not Found.',
        };
    }
}
