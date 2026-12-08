<?php

namespace Chikara\Entities;

/**
 * Check for a named ability on a column, a menu item, or an action.
 *
 * This is a separate channel from OperationGate. There the operation calls can*() on the Screen.
 * Here the caller passes a string. Null or an empty string means there is no constraint. The
 * service provider binds GateAbilityChecker. Replace it by rebinding this interface.
 */
interface AbilityChecker
{
    /**
     * Decide whether the current user passes a named ability.
     *
     * A null ability is allowed: the caller must not treat it as a denial.
     *
     * @param  string|null  $ability  Ability name. Null or an empty string means no constraint.
     * @return bool True when the ability is open or the current user passes it.
     */
    public function allows(?string $ability): bool;
}
