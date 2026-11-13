<?php

namespace Chikara\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Renderer
{
    public static function render(Throwable $e, Request $request): ?Response
    {
        $prefix = trim((string) config('chikara.prefix'), '/');

        if ($prefix === '' || ! $request->is($prefix, $prefix.'/*')) {
            return null;
        }

        if ($request->expectsJson()) {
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

        return response()->view('chikara::errors.'.$status, [], $status);
    }
}
