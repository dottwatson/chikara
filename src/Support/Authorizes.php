<?php

namespace Chikara\Support;

class Authorizes
{
    public static function can(?string $ability): bool
    {
        if ($ability === null || $ability === '') {
            return true;
        }

        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        try {
            return (bool) $user->can($ability);
        } catch (\Throwable $e) {
            if ($e::class === 'Spatie\\Permission\\Exceptions\\PermissionDoesNotExist') {
                return false;
            }

            throw $e;
        }
    }
}
