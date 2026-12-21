# Scenarios

Typical combinations. The previous chapters remain the reference for each option. Each scenario says **when** to use it, **what** to write, and **what not** to expect.

## 1. Freshly installed panel

Goal: login and dashboard, no resource.

1. `composer require dottwatson/chikara`
2. `php artisan chikara:install`
3. `php artisan migrate`
4. Open `/{prefix}/login`

Menu: sidebar with **Pannello**, empty top bar. No entity permission.

## 2. First CRUD resource

Goal: list, create, edit, detail, delete on an existing table.

1. Migrate the `articles` table.
2. `php artisan chikara:entity create` — keep the list and every operation.
3. Check `$fillable` on the model.
4. Adjust labels in `Definition`, columns in `Index`, fields in `Create` / `Edit`.
5. `php artisan chikara:permissions` and assign the names.
6. `php artisan chikara:doctor`

Without assigned permissions, only a panel superadmin (if `hasRole()` exists) enters the pages.

## 3. List and detail only

In `create` or `edit`, keep the list and Show. Leave Create, Edit, Inline, and Delete off.

The generated menu has `Elenco`, not `Aggiungi`. Write buttons do not appear.

## 4. Archive instead of hard delete

1. `deleted_at` column and `SoftDeletes` trait on the model.
2. `softDeletes()` in the definition.
3. Delete operation on.
4. Permissions `delete` and `soft_delete`.

Delete in the list archives when `canSoftDelete` is true. `doctor` reports a missing trait.

## 5. Several roles

1. User model with `hasRole()` and `can()`.
2. `superadmin_roles` with the technical role.
3. Distinct permissions: editor (`list`, `show`, `create`, `edit`, `inline`), administrator (also `delete`).
4. Menu: Add with `'roles' => ['editor']`.
5. Price column: `->see('articles_see_price')`.

The menu hides. The controllers protect. You need both.

## 6. Records only partly visible

Constraint shared by list and detail:

```php
public function scopeRecords(Builder $query): void
{
    $query->where('account_id', auth()->user()->account_id);
}
```

List-only constraint: `Index::query()`.

An id outside the scope is 404, not 403.

## 7. Relation with search

1. `Category` entity in the directory, with `Definition::$label = 'name'`. Alternatively, on the Article field: `setting('label', 'name')`.
2. On Article: `foreignId('category_id')->belongsTo('category', Category::class)`.
3. In Create/Edit: `field('relation_search')`.
4. Optional: `setting('query', ...)` to filter active categories.

The user must be able to create or edit Article. `list` on Category is not required. Search starts at two characters.

## 8. Tabbed form with an attachment

1. `CoverAttachment` slot and `attachments()` on the definition.
2. `layout()` with `tabs` and `FormLayout::attachment(...)`.
3. `public` disk or your own disk; `storage:link` if needed.

On create, files stay in the draft until save. Inline cell save does not promote them.

## 9. Short list inside another page

```php
use App\Entities\Article\Definition;
use Chikara\Embed\Listing;

$listing = Listing::of(Definition::class)
    ->where('category_id', $category->id)
    ->actions(false);
```

```blade
{!! $listing !!}
```

Default adapter: static. For Ajax: `adapter(DatatablesAdapter::class)`.

## 10. Modal form that refreshes a list

```php
Form::create(Definition::class)->refresh('#article-list');
```

The embed list must sit in a node with id `article-list` and, if it is DataTables, contain `[data-chikara-listing]`.

## 11. Embed for a role that does not see the menu

```php
Listing::of(Definition::class)
    ->allowAny(roles: ['reviewer']);
```

The reviewer sees that embed list. They do not get the index, the menu, or `rows` without a token. Row links stay on the screen `can*` methods.

## 12. Hand-written list

When columns and query do not go through Index:

1. Adapter that extends `DatatablesAdapter`.
2. `Screen::listing()` points at that class. `rows()` and `inlineRecord()` use that engine.
3. Rewrite `index()` so it authorizes `list`, assigns `$listing = $this->engine()->page($this->listingContext())` and `$actions = $this->indexHeading()`, and returns `{slug}.index`. The generated `index()` still prints the definition listing embed. `Adapter::page()` returns `chikara::embed.listing`.
4. Permissions and slug stay on the Screen.

## 13. Panel on a dedicated guard

1. Guard `admin` in `config/auth.php`.
2. `'auth' => ['guard' => 'admin']` in `config/chikara.php`.
3. Users of that provider with an `email` field.

## 14. Restricted panel entry

`'gate' => 'access-panel'`.

Assign the ability to anyone who must see the back office. Entity permissions are still required for each resource. Panel superadmin does not skip `gate`.

## 15. Assistant with its own profile

1. `CHIKARA_AI_ENABLED=true` and the provider key.
2. `Profile` class.
3. `ai.profile` and, if needed, `ai.permission`.

The default profile does not read application records. Add tools if yours must.

## 16. Company skin

1. `'skin' => 'acme'`.
2. `resources/chikara/skins/acme.php` with `light` and `dark`.
3. Logo in `logo` and `logo_dark`.

## 17. After a package update

1. `composer update dottwatson/chikara`
2. `php artisan vendor:publish --tag=chikara-assets --force`
3. Compare `config/chikara.php` with the new package keys
4. If you published views or lang, compare them
5. `php artisan chikara:doctor`
6. `php artisan migrate` if the package has new migrations

## 18. Inline editor for a long notes field

1. Turn Inline edit on.
2. Grant `{slug}_entity_inline`.
3. Keep `notes` in `Edit::scheme()` and `$fillable`.
4. `php artisan chikara:inline-editor NotesEditor`
5. `$list->column('notes')->editor(NotesEditor::class, fn ($editor) => $editor->offcanvas('end', '40vw'));`

A custom editor does not run Edit `beforeSave` / `afterSave` unless `save()` calls them.

## 19. Menu built in a service provider

Use `Chikara::menu()` when you need `position('both')`, numeric `order()`, or `when()`. Config files are enough for a static editorial menu. See [Menu](10-menu.md).

## 20. Read-only detail with resolved status labels

Override `Show::fields()` and return `Field::select('status', 'Status', $choices)->disabled()`. The default detail page prints the stored key. See [Detail and delete](07-detail-and-delete.md).

## 21. Custom authenticated page

Register the route in `Chikara::routes()`, extend `chikara::layouts.panel`, and authorize the controller. Do not load DataTables unless the page has a table.

## 22. Roles that do not use `hasRole()`

Rebind `Chikara\Support\RoleChecker`. Return `false` for a missing user or an unknown role. Permissions still go through Gate.

## QA

**I followed the CRUD scenario and the list is empty but records exist.**  
`scopeRecords()` or `Index::query()` constrain too much. Remove the constraints to test.

**The embed scenario is 403 for the reviewer.**  
The extra declaration must be on the same instance that is printed. Without it, `canList` is required.

**The dedicated-guard scenario does not find the user.**  
The guard provider must point at the right model, with login `email`.
