<?php

namespace Chikara\Support;

use Chikara\Chikara;
use Chikara\EntityDefinition;
use Chikara\Http\Entities\Screen;
use Chikara\Http\Entities\Screens;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;

/**
 * Answer "may this Screen perform this operation?" with yes or a 403.
 *
 * allows() instantiates the Screen and calls can{Operation}() with the user of the configured
 * guard, or the default guard. A class that is not a Screen, or a missing can* method, is a
 * denial. This class does not read permission names; the Screen does.
 *
 * allowsDefinition() starts from an EntityDefinition. When a Screen exposes that definition, that
 * Screen is checked. When none does, the call passes if a Screen of the same model passes list, or
 * if the model has no Screen at all. A missing slug or Screen class stays a 404 elsewhere; this
 * gate does not turn it into one.
 */
final class OperationGate
{
    /**
     * Ask the Screen whether the current user may perform the operation.
     *
     * @param  class-string<Screen>  $screen  Screen class. A class that is not a Screen is denied.
     * @param  string  $operation  Operation name. It is studly-cased and prefixed with "can", so "softDelete" calls canSoftDelete().
     * @return bool True only when that method exists and returns true for the guard user.
     */
    public function allows(string $screen, string $operation): bool
    {
        if (! is_a($screen, Screen::class, true)) {
            return false;
        }

        $instance = app($screen);

        if (! $instance instanceof Screen) {
            return false;
        }

        $method = 'can'.Str::studly($operation);

        if (! method_exists($instance, $method)) {
            return false;
        }

        return $instance->{$method}($this->actor());
    }

    /**
     * Abort with 403 unless allows() passes.
     *
     * @param  class-string<Screen>  $screen  Screen class.
     * @param  string  $operation  Operation name passed to allows().
     */
    public function authorize(string $screen, string $operation): void
    {
        abort_unless($this->allows($screen, $operation), 403);
    }

    /**
     * Ask the definition's Screen, or a Screen of the same model, for the operation.
     *
     * @param  class-string  $definition  EntityDefinition class name.
     * @param  string  $operation  Operation passed to the owning Screen. When no Screen owns the definition, the check is list on a Screen of the same model.
     * @return bool True when the owning Screen allows the operation, when a same-model Screen allows list, or when the model has no Screen. False otherwise.
     */
    public function allowsDefinition(string $definition, string $operation): bool
    {
        $screen = Screens::forDefinition($definition);

        if (is_string($screen)) {
            return $this->allows($screen, $operation);
        }

        $screens = $this->modelScreens($definition);

        if ($screens === []) {
            return true;
        }

        foreach ($screens as $related) {
            if ($this->allows($related, 'list')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Abort with 403 unless allowsDefinition() would pass.
     *
     * @param  class-string  $definition  EntityDefinition class name.
     * @param  string  $operation  Operation passed through to the Screen check.
     * @return void A definition whose model has no Screen returns without aborting.
     */
    public function authorizeDefinition(string $definition, string $operation): void
    {
        $screen = Screens::forDefinition($definition);

        if (is_string($screen)) {
            $this->authorize($screen, $operation);

            return;
        }

        $screens = $this->modelScreens($definition);

        if ($screens === []) {
            return;
        }

        foreach ($screens as $related) {
            if ($this->allows($related, 'list')) {
                return;
            }
        }

        abort(403);
    }

    /**
     * Read the user of the panel guard.
     *
     * @return Authenticatable|null The guard user, or null when nobody is signed in or the user is not authenticatable.
     */
    private function actor(): ?Authenticatable
    {
        $user = auth()->guard(Chikara::guardName())->user();

        return $user instanceof Authenticatable ? $user : null;
    }

    /**
     * Find Screens whose model is the definition's model.
     *
     * @param  class-string  $definition  EntityDefinition class name. A class that is not an EntityDefinition yields an empty list.
     * @return list<class-string<Screen>> Screen classes registered for that model.
     */
    private function modelScreens(string $definition): array
    {
        if (! is_a($definition, EntityDefinition::class, true)) {
            return [];
        }

        return Screens::forModel((new $definition)->getModel());
    }
}
