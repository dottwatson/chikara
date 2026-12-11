<?php

namespace Chikara\Http\Entities;

use Chikara\Support\Superadmin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;

/**
 * Base class of an application screen. It adds one authorization method per operation.
 *
 * Each can*() asks the user for {slug}_entity_{operation}. The operation is snake-cased, so
 * softDelete becomes soft_delete. A user who holds a role from config('chikara.superadmin_roles')
 * passes every operation. No user, or a user without that role and without the permission, is a denial.
 * canStore() delegates to canCreate() and canUpdate() delegates to canEdit(), so saving a form uses
 * the same permission as opening it unless a screen overrides the method. canInline() checks its own
 * permission and does not follow canEdit(). A screen overrides one method to use a different check
 * or to return true.
 */
abstract class EntityScreen implements Screen
{
    /**
     * Return the URL segment of this screen.
     *
     * @return string The slug. Each concrete screen implements it.
     */
    abstract public static function slug(): string;

    /**
     * Return the Eloquent class this screen manages.
     *
     * @return class-string<Model> The model class name. Each concrete screen implements it.
     */
    abstract public static function model(): string;

    /**
     * Return a hand-written list engine, or null to use the definition Index.
     *
     * @return class-string<Engine>|null The engine class, or null.
     */
    abstract public static function listing(): ?string;

    /**
     * Return the definition class, or null when this screen has no definition.
     *
     * @return class-string<EntityDefinition>|null The definition class, or null.
     */
    abstract public static function definition(): ?string;

    /**
     * Return the singular label.
     *
     * @return string The label used for one record.
     */
    abstract public function singular(): string;

    /**
     * Return the plural label.
     *
     * @return string The label used for the list.
     */
    abstract public function plural(): string;

    /**
     * Build the default permission name of one operation.
     *
     * @param  string  $operation  Operation name, for example "list" or "softDelete". It is snake-cased.
     * @return string "{slug}_entity_{snake}", for example "loads_entity_soft_delete".
     */
    public function permissionName(string $operation): string
    {
        return static::slug().'_entity_'.Str::snake($operation);
    }

    /**
     * Allow the list page and the rows endpoint.
     *
     * @param  Authenticatable|null  $user  The guard user, or null when nobody is signed in.
     * @return bool True when $user has the list permission.
     */
    public function canList(?Authenticatable $user): bool
    {
        return $this->granted($user, 'list');
    }

    /**
     * Allow the detail page.
     *
     * @param  Authenticatable|null  $user  The guard user, or null when nobody is signed in.
     * @return bool True when $user has the show permission.
     */
    public function canShow(?Authenticatable $user): bool
    {
        return $this->granted($user, 'show');
    }

    /**
     * Allow the create form.
     *
     * @param  Authenticatable|null  $user  The guard user, or null when nobody is signed in.
     * @return bool True when $user has the create permission.
     */
    public function canCreate(?Authenticatable $user): bool
    {
        return $this->granted($user, 'create');
    }

    /**
     * Allow saving a new row. The default answer is the create permission.
     *
     * @param  Authenticatable|null  $user  The guard user, or null when nobody is signed in.
     * @return bool Whatever canCreate() returns for $user.
     */
    public function canStore(?Authenticatable $user): bool
    {
        return $this->canCreate($user);
    }

    /**
     * Allow the edit form.
     *
     * @param  Authenticatable|null  $user  The guard user, or null when nobody is signed in.
     * @return bool True when $user has the edit permission.
     */
    public function canEdit(?Authenticatable $user): bool
    {
        return $this->granted($user, 'edit');
    }

    /**
     * Allow saving an existing row from the edit form. The default answer is the edit permission.
     *
     * @param  Authenticatable|null  $user  The guard user, or null when nobody is signed in.
     * @return bool Whatever canEdit() returns for $user.
     */
    public function canUpdate(?Authenticatable $user): bool
    {
        return $this->canEdit($user);
    }

    /**
     * Allow saving one cell from the list.
     *
     * @param  Authenticatable|null  $user  The guard user, or null when nobody is signed in.
     * @return bool True when $user has the inline permission.
     */
    public function canInline(?Authenticatable $user): bool
    {
        return $this->granted($user, 'inline');
    }

    /**
     * Allow a permanent delete.
     *
     * @param  Authenticatable|null  $user  The guard user, or null when nobody is signed in.
     * @return bool True when $user has the delete permission.
     */
    public function canDelete(?Authenticatable $user): bool
    {
        return $this->granted($user, 'delete');
    }

    /**
     * Allow archiving a row that uses soft deletes.
     *
     * @param  Authenticatable|null  $user  The guard user, or null when nobody is signed in.
     * @return bool True when $user has the soft-delete permission.
     */
    public function canSoftDelete(?Authenticatable $user): bool
    {
        return $this->granted($user, 'softDelete');
    }

    /**
     * Apply the default permission check.
     *
     * @param  Authenticatable|null  $user  The guard user. Null is always a denial.
     * @param  string  $operation  Operation passed to permissionName().
     * @return bool True when $user holds a superadmin role, or is present and $user->can() accepts the permission name.
     */
    private function granted(?Authenticatable $user, string $operation): bool
    {
        if ($user === null) {
            return false;
        }

        if (Superadmin::allows($user)) {
            return true;
        }

        return $user->can($this->permissionName($operation));
    }
}
