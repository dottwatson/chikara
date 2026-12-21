# Permissions

Inside the panel, `Chikara\Support\Access` is the engine for permission, role, and superadmin. `Chikara\Support\Allowable` is the trait that exposes `allowAny()`, `allowAll()`, `allowUntil()`, and `isSuperadmin()` on `$this` and returns a boolean. It does not replace Laravel Gate.

**Permissions** are Gate abilities. **Roles** are not Gate abilities: they go through `RoleChecker`.

## Default names

For slug `articles`:

| Operation | Ability | Method on the screen |
| --- | --- | --- |
| List and `rows` | `articles_entity_list` | `canList` |
| Detail | `articles_entity_show` | `canShow` |
| Create form | `articles_entity_create` | `canCreate` |
| Save new | same as create, unless overridden | `canStore` |
| Edit form | `articles_entity_edit` | `canEdit` |
| Save edit | same as edit, unless overridden | `canUpdate` |
| Inline cell | `articles_entity_inline` | `canInline` |
| Permanent delete | `articles_entity_delete` | `canDelete` |
| Archive | `articles_entity_soft_delete` | `canSoftDelete` |

`canInline` does **not** follow `canEdit`. `canStore` delegates to `canCreate` unless you override it. `canUpdate` delegates to `canEdit` unless you override it.

```sh
php artisan chikara:permissions
```

Prints a table of the names deduced from the directory, each next to the entity slug it belongs to. It does not create rows and does not talk to a permission package. Assigning the names stays with the application.

The command also prints `{slug}_entity_store` and `{slug}_entity_update`, because those routes exist. Default checks use `canStore` → `create` permission and `canUpdate` → `edit` permission. Assign `create` and `edit`. The `store` and `update` names matter only if you override `canStore()` or `canUpdate()` and make them check those names.

## List and assign

1. Create the entities.
2. `php artisan chikara:permissions`
3. Register the abilities in the Gate, or create the permissions in your store and connect them to `can()`.
4. Assign permissions and roles to users.

Minimal Gate example, with no extra package:

```php
use Chikara\Support\Access;
use Illuminate\Support\Facades\Gate;

Gate::define('articles_entity_list', fn ($user) => $user->is_staff);
Gate::define('articles_entity_show', fn ($user) => $user->is_staff);
Gate::define('articles_entity_create', fn ($user) => $user->is_editor);
Gate::define('articles_entity_edit', fn ($user) => $user->is_editor);
Gate::define('articles_entity_inline', fn ($user) => $user->is_editor);
Gate::define('articles_entity_delete', fn ($user) => $user->is_admin);
Gate::define('articles_entity_soft_delete', fn ($user) => $user->is_admin);

// Equivalent:
Access::define('view_dashboard', fn ($user) => true);
```

With a package that implements `can()` and `hasRole()` on the user model, register the permissions in that store. The default role checker calls `hasRole()` when the method exists.

## Access

| Method | Effect |
| --- | --- |
| `define($ability, $callback)` | `Gate::define` |
| `permission($user, $ability)` | Superadmin, or Gate. Null user or empty ability: denied |
| `role($user, $role)` | Superadmin, or `RoleChecker`. Empty role: denied |
| `superadmin($user)` | One of the roles in `config('chikara.superadmin_roles')` |
| `anyPermission($user, $abilities)` | OR among abilities. Empty list: denied |
| `anyRole($user, $roles)` | OR among roles. Empty list: denied |
| `allPermission($user, $abilities)` | AND among abilities. Empty list: denied |
| `allRole($user, $roles)` | AND among roles. Empty list: denied |
| `allowsPermission($ability)` | Current user of the panel guard. Ability `null` or `""`: **allowed** |

`Allowable` asks `Access`. An omitted user is the panel guard user. `user: null` is a guest.

| Method | Effect |
| --- | --- |
| `allowAny($permissions, $roles, $user)` | OR of named permissions and roles. Both lists absent: denied. Guest: denied |
| `allowAll($permissions, $roles, $user)` | Every named permission and every named role. Both lists absent: denied. Guest: denied |
| `allowUntil($permissions, $roles, $user)` | Both lists absent: **allowed**, including a guest. Otherwise `allowAny()` |
| `isSuperadmin($user)` | One of the roles in `config('chikara.superadmin_roles')` |
| `allowDeclared($method, $permissions, $roles, $user)` | Runs `allowAny`, `allowAll`, `allowUntil`, or `isSuperadmin` by name |

A panel superadmin passes `allowAny()` and `allowAll()`. Negation is `!allowAny()` or `!allowAll()`. The caller chooses what to do with the boolean.

Null user: denied, except `allowUntil` and `allowsPermission` with empty lists or an empty ability (used when a column or an item asks for no permission).

## Superadmin

`superadmin_roles` (default `['developer']`) is a **panel** rule. Anyone with one of those roles passes operations, menu, columns, embeds, and the assistant.

It is not a global `Gate::before`. A custom panel controller uses `Allowable`. `config('chikara.gate')` still uses Laravel `can:`.

`config('chikara.gate')` uses Laravel `can:` middleware and does **not** go through `Access`. Panel superadmin does not skip that gate.

Empty list: no bypass. A non-array config value: no bypass.

## Override on the screen

```php
public function canDelete(?Authenticatable $user): bool
{
    return $user !== null && $user->is_admin;
}

public function canInline(?Authenticatable $user): bool
{
    // No pencil, even if the inline permission exists.
    return false;
}
```

Override one method to change that check. The others stay on the default names.

## Columns

```php
$list->column('price')->see('articles_see_price');
```

`see()` uses `allowUntil()` on the current user, not `OperationGate`. Empty ability: error. Without `see()`, the column is visible to anyone who sees the list.

## Menu

An item may ask for `permission` and `roles` **on top of** `canList` / `canCreate`. Those extra checks go through `Allowable::allowAny()`. See [Menu](10-menu.md).

## Gate on custom routes

A route in the `Chikara::routes()` closure does not inherit the screen `can*` methods. Protect it:

```php
use App\Entities\ArticleEntity;
use Chikara\Support\OperationGate;
use Illuminate\Support\Facades\Route;

Route::get('articles/{id}/preview', function (string $id) {
    app(OperationGate::class)->authorize(ArticleEntity::class, 'show');

    // ...
})->whereNumber('id');
```

| Method | Effect |
| --- | --- |
| `allows($screen, $operation)` | `true` / `false` |
| `authorize($screen, $operation)` | 403 when denied |
| `allowsDefinition($definition, $operation)` | Starts from the definition |
| `authorizeDefinition($definition, $operation)` | 403 when denied |

Operations: `list`, `show`, `create`, `store`, `edit`, `update`, `inline`, `delete`, `softDelete`.

If the definition has no Screen, the gate looks at Screens of the same model: with at least one Screen, `list` on one of them is required; with no Screen on the model, a definition named by the application passes without that check.

## Replaceable bindings

| Contract | Default | When to replace |
| --- | --- | --- |
| `Chikara\Support\RoleChecker` | calls `hasRole()` when it exists | Roles outside `hasRole()` |

```php
use App\Auth\DirectoryRoleChecker;
use Chikara\Support\RoleChecker;

$this->app->singleton(RoleChecker::class, DirectoryRoleChecker::class);
```

`RoleChecker::hasRole($user, $role)` must return `false` for a null user, an empty role, or an unknown role, without breaking the page.

Without `hasRole()` and without a custom checker, **role** checks deny. **Permissions** still work through Gate, because the Laravel user model exposes `can()`.

## Export and list

Anyone with `canList` can read the rows JSON. `canExport()` hides only the buttons. To withhold the data, remove `canList`.

## Attachments and relations

Attachment draft routes follow create or edit. Permanent file download follows show or edit. Relation search follows create or edit on the form’s screen. Embed marks can add access. See [Attachments](08-attachments.md) and [Embeds](09-embeds.md).

## Scenarios

### Editor and administrator

1. User model with `hasRole()` and `can()`.
2. `superadmin_roles` with the technical role.
3. Distinct permissions: editor (`list`, `show`, `create`, `edit`, `inline`), administrator (also `delete`).
4. Menu: Add with `'roles' => ['editor']`.
5. Price column: `->see('articles_see_price')`.

The menu hides. The controllers protect. You need both.

### No inline editing for anyone

```php
public function canInline(?Authenticatable $user): bool
{
    return false;
}
```

The pencil stays off even if `{slug}_entity_inline` is assigned.

### Custom preview route

Register the route in `Chikara::routes()` and call `OperationGate::authorize(ArticleEntity::class, 'show')` before rendering. Without that call, any signed-in panel user who can guess the URL can open it.

### Roles from a directory, not Spatie

Rebind `RoleChecker` to a class that reads your directory. Return `false` for unknown roles. Do not let the checker throw.

## QA

**Every entity page is 403.**  
`{slug}_entity_*` permissions are not registered or not assigned. `php artisan chikara:permissions` lists the names. A user with a role in `superadmin_roles` should enter: if they do not, `hasRole()` is missing or the role is not assigned.

**The menu hides the item but the URL works.**  
Normal when the route is not protected. Generated controllers authorize. Custom routes do not, until you call `OperationGate`.

**`canEdit` is true but the pencil is missing.**  
The pencil uses `canInline`, a distinct permission.

**I set `superadmin_roles` and Gate outside the panel did not change.**  
That is intended. The bypass applies only to panel checks.

**`allowsPermission(null)` is true.**  
A missing ability means “no extra check”, not “authenticated user”. To require login, use the panel middleware.

**Spatie says the role does not exist and the page breaks.**  
The default checker treats an unknown role as denied. If you have a custom checker, do the same: do not let the exception escape.
