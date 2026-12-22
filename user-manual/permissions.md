# Authorize operators and protect routes

Chikara uses Laravel Gate for abilities and a separate role checker for roles. Set the [entry gate](configuration.md#guard-and-entry-gate) if the entire panel is restricted, then authorize each screen and any custom routes.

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
| `permission($user, $ability)` | User, ability name | Panel superadmin or Gate; null user or empty ability denies |
| `role($user, $role)` | User, role name | Panel superadmin or role checker; empty role denies |
| `superadmin($user)` | User | Matches a role from `chikara.superadmin_roles` |
| `anyPermission($user, $abilities)`, `anyRole($user, $roles)` | User, list | OR; empty list denies |
| `allPermission($user, $abilities)`, `allRole($user, $roles)` | User, list | AND; empty list denies |
| `allowsPermission($ability)` | Ability for the panel guard user | `null` or `''` means no extra check and allows |

| Method on `Allowable` | Result |
| --- | --- |
| `allowAny($permissions, $roles, $user)` | OR across named permissions and roles; guest or both lists absent denies |
| `allowAll($permissions, $roles, $user)` | Every named permission and every named role; guest or both lists absent denies |
| `allowUntil($permissions, $roles, $user)` | Allows when both lists are absent, even for a guest; otherwise uses `allowAny()` |
| `isSuperadmin($user)` | Checks the panel role list |
| `allowDeclared($method, $permissions, $roles, $user)` | Runs one of the declarations by name |

Omitting the user or passing `user: false` uses the panel guard user; passing `user: null` denotes a guest. With at least one named check, panel superadmin passes the internal `allowAny()` and `allowAll()` checks. Empty lists for both arguments still deny. This is not a global `Gate::before`. It does not skip Laravel's panel entry middleware or arbitrary logic in your own `can*` overrides.

### Replace role lookup

```php
use App\Auth\DirectoryRoleChecker;
use Chikara\Support\RoleChecker;

$this->app->singleton(RoleChecker::class, DirectoryRoleChecker::class);
```

Use this in a provider when roles come from your own directory. The contract is `hasRole(?Authenticatable $user, string $role): bool`, with `Illuminate\Contracts\Auth\Authenticatable`. The default checker calls the user's `hasRole()` if present, treats `RoleDoesNotExist` as a denial, and rethrows other exceptions. A custom checker should return `false` for null users, empty names, and unknown roles. Without either role mechanism, role checks deny and Gate permissions still work.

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
