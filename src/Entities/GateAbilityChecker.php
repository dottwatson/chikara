<?php

namespace Chikara\Entities;

use Chikara\Chikara;
use Chikara\Support\Superadmin;

/**
 * The default AbilityChecker.
 *
 * It calls $user->can($ability) on the user of the configured Chikara guard. A null or empty
 * ability is allowed. A user who holds a role from config('chikara.superadmin_roles') passes a
 * named ability. A named ability with no signed-in user is denied.
 */
final class GateAbilityChecker implements AbilityChecker
{
    /**
     * Decide whether the current user passes $ability.
     *
     * @param  string|null  $ability  Ability name. Null or "" is allowed without asking the user.
     * @return bool True when there is no ability, the guard user holds a superadmin role, or that user passes $ability.
     */
    public function allows(?string $ability): bool
    {
        if ($ability === null || $ability === '') {
            return true;
        }

        $user = auth()->guard(Chikara::guardName())->user();

        if ($user === null) {
            return false;
        }

        if (Superadmin::allows($user)) {
            return true;
        }

        return (bool) $user->can($ability);
    }
}
