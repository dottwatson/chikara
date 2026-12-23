# Authorize operators and protect routes

Chikara asks an ACL adapter for one role, one permission, and the superadmin answer. The default adapter uses Laravel Gate for abilities and `hasRole()` for roles. Set the [entry gate](configuration.md#guard-and-entry-gate) if the entire panel is restricted, then authorize each screen and any custom routes.

## Grant screen abilities

```sh
php artisan chikara:permissions
```

The command lists names from the directory; it does not create permissions or assign them. Register and assign abilities in your application, for example:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('articles_entity_list', fn ($user) => $user->is_staff);
Gate::define('articles_entity_create', fn ($user) => $user->is_editor);
Gate::define('articles_entity_delete', fn ($user) => $user->is_admin);
```

| Operation | Default ability for `articles` | Screen method |
| --- | --- | --- |
| List and rows | `articles_entity_list` | `canList` |
| Detail | `articles_entity_show` | `canShow` |
| Create form | `articles_entity_create` | `canCreate` |
| Store | Same as create | `canStore` |
| Edit form | `articles_entity_edit` | `canEdit` |
| Update | Same as edit | `canUpdate` |
| Inline | `articles_entity_inline` | `canInline` |
| Permanent delete | `articles_entity_delete` | `canDelete` |
| Archive | `articles_entity_soft_delete` | `canSoftDelete` |

`permissionName($operation)` maps names to `{slug}_entity_{operation}` in snake case. The command also prints `store` and `update` names for the corresponding routes; those names only matter if an override checks them. `canInline` is independent of `canEdit`.

### Override an operation

```php
public function canInline(?Authenticatable $user): bool
{
    return false;
}
```

On the screen, this keeps the pencil off even if the inline ability is granted. Override only the methods whose checks you want to change. Apply per-record restrictions through [`scopeRecords()`](resources.md#restrict-record-visibility).

## Check roles and abilities

### `Access` and `Allowable`

`Chikara\Support\Access::define($ability, $callback)` wraps `Gate::define`. `Allowable` is the trait for checking permissions and roles on a Chikara surface. It returns booleans; the caller decides how to respond.

| Method on `Access` | Inputs | Result |
| --- | --- | --- |
| `permission($user, $ability)` | User, ability name | Panel superadmin or the ACL adapter; null user or empty ability denies |
| `role($user, $role)` | User, role name | Panel superadmin or the ACL adapter; empty role denies |
| `superadmin($user)` | User | Asks the ACL adapter; built-in adapters deny, the application adapter decides |
| `anyPermission($user, $abilities)`, `anyRole($user, $roles)` | User, list | OR; empty list denies |
| `allPermission($user, $abilities)`, `allRole($user, $roles)` | User, list | AND; empty list denies |
| `allowsPermission($ability)` | Ability for the panel guard user | `null` or `''` means no extra check and allows |

| Method on `Allowable` | Result |
| --- | --- |
| `allowAny($permissions, $roles, $user)` | OR across named permissions and roles; guest or both lists absent denies |
| `allowAll($permissions, $roles, $user)` | Every named permission and every named role; guest or both lists absent denies |
| `allowUntil($permissions, $roles, $user)` | Allows when both lists are absent, even for a guest; otherwise uses `allowAny()` |
| `isSuperadmin($user)` | Asks the ACL adapter whether the user is a panel superadmin |
| `allowDeclared($method, $permissions, $roles, $user)` | Runs one of the declarations by name |

Omitting the user or passing `user: false` uses the panel guard user; passing `user: null` denotes a guest. With at least one named check, panel superadmin passes the internal `allowAny()` and `allowAll()` checks. Empty lists for both arguments still deny. This is not a global `Gate::before`. It does not skip Laravel's panel entry middleware or arbitrary logic in your own `can*` overrides.

### Replace the ACL adapter

```php
use App\Acl\AclAdapter;
use Chikara\Support\SpatieAclAdapter;

// config/chikara.php
'acl' => AclAdapter::class,
// or, when spatie/laravel-permission is installed:
// 'acl' => SpatieAclAdapter::class,
```

`Chikara\Support\AclAdapter` is the bridge to the real authorization system. Each method takes one name and the user, and returns a boolean:

| Method | Result |
| --- | --- |
| `role($role, $user)` | Whether `$user` holds that one role |
| `permission($permission, $user)` | Whether `$user` passes that one permission |
| `superadmin($user)` | Whether `$user` is a panel superadmin |

`Access` applies the superadmin bypass after `superadmin()` returns. Adapter `role()` and `permission()` answer only the named check. `allowAny()`, `allowAll()`, and `allowUntil()` stay on `Allowable` and loop over those single-name answers.

The default `GateAclAdapter` checks permissions with `Gate::forUser($user)->check()`. Roles call `$user->hasRole($role)` when that method exists. A missing role, a missing permission, or a failed lookup is a denial: `role()` and `permission()` return `false` and do not throw. Superadmin is false. Without `hasRole()`, role checks deny and Gate permissions still work.

`SpatieAclAdapter` is a convenience adapter. It calls Spatie `hasRole()` and `hasPermissionTo()`, and passes the panel guard when one is configured. A missing grant is a denial and does not throw. Superadmin is false. Chikara does not require `spatie/laravel-permission`. Selecting this adapter without that package throws.

`chikara:install` writes `app/Acl/AclAdapter.php`. That class extends `GateAclAdapter` and returns `true` from `superadmin()` so the panel is usable immediately. A newly published `config/chikara.php` points `acl` at `App\Acl\AclAdapter`. Restrict `superadmin()` to the accounts that should bypass panel role and permission checks. `chikara:doctor` reports an adapter whose `superadmin()` accepts ten random users.

A custom adapter extends `AclAdapter`, `GateAclAdapter`, or `SpatieAclAdapter`. Return `false` for a null user, an empty name, and an unknown grant. Do not throw for a missing role or permission.

## Protect a custom route

The `Chikara::routes()` closure places a route in the authenticated group but does not apply the screen's operation check. For a preview route, authorize `show` before rendering:

```php
app(OperationGate::class)->authorize(ArticleEntity::class, 'show');
```

Import `Chikara\Support\OperationGate` and the application's screen class. The check returns normally when allowed and aborts with 403 otherwise. The menu or action `ability()` only controls visibility.

| Method | Required inputs | Result |
| --- | --- | --- |
| `allows($screen, $operation)` | Screen, operation | Boolean |
| `authorize($screen, $operation)` | Screen, operation | 403 if denied |
| `allowsDefinition($definition, $operation)` | Definition, operation | Boolean, starting from the definition |
| `authorizeDefinition($definition, $operation)` | Definition, operation | 403 if denied |

Operation names: `list`, `show`, `create`, `store`, `edit`, `update`, `inline`, `delete`, `softDelete`. For an unowned definition, the fallback tests list access on any screen of the same model if such screens exist. If the model has no screen, an application-named definition passes without that list check. Individual screen `can*` methods do not apply to an unowned definition; see [Embeds](embeds.md#use-a-definition-without-a-screen).

## Separate visibility from access

- **Menu:** extra `permission` or `roles` rules sit alongside screen checks; [hiding a link](navigation.md#visibility) does not protect the URL.
- **Columns:** `->see('articles_see_price')` uses `allowUntil()` on the current user, not `OperationGate`. No `see()` means no extra check; an empty ability is an error.
- **Export:** users with `canList` can access the rows JSON even when export buttons are hidden.
- **Relations and attachments:** draft and relation requests use the form's create or edit gate or a matching embed mark. [Permanent downloads](attachments.md#download-permanent-files) check the declaring screen's show or edit permission without applying the parent record scope.
