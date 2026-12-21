# Quickstart: Your first CRUD in 5 minutes

Build an Articles screen that can list, view, create, edit, and delete records. Start in the root of a local Laravel 13 app with an `APP_KEY`, a working database connection, and the standard `App\Models\User` model and migrations. Chikara declares PHP `^8.3`; use a version that also satisfies your app’s Composer lock. If you use SQLite, make sure the database file exists.

## 1. Install from the package checkout

With the Chikara checkout at `packages/chikara`, run:

```sh
composer config repositories.chikara path packages/chikara
composer require 'dottwatson/chikara:@dev' --no-interaction
```

Use the actual checkout path if yours differs. `@dev` lets Composer install this development checkout without changing the app’s minimum stability. Laravel discovers the Chikara service provider automatically.

## 2. Publish and load the panel

```sh
php artisan vendor:publish --tag=chikara-config --no-interaction
php artisan vendor:publish --tag=chikara-routes --no-interaction
php artisan vendor:publish --tag=chikara-assets --no-interaction
```

These publish `config/chikara.php`, the panel route and menu files, and the built frontend. Add this once to `routes/web.php`:

```php
require __DIR__.'/chikara.php';
```

The published `routes/chikara.php` already calls `Chikara::routes()`. Keep the defaults in `config/chikara.php`: `prefix` is `admin`, `auth.guard` is `null` (use the app’s default guard, `web` in a fresh Laravel app), and `gate` is `null` (no additional panel-wide ability). Screen permissions still apply. If the app uses caches, run `php artisan config:clear` and `php artisan route:clear` before continuing.

Check that `public/vendor/chikara/manifest.json` exists. If it does not, use a checkout containing the package’s built `dist/` and publish `chikara-assets` again. You do not need to run the app’s Vite build for the panel.

Alternatively, `php artisan chikara:install --no-interaction` performs the publish and route include for a fresh app. Use one setup path.

## 3. Create the table and scaffold the screen

```sh
php artisan make:migration create_articles_table --no-interaction
```

In the generated migration, use this `up()` method and keep the generated `down()`:

```php
public function up(): void
{
    Schema::create('articles', function (Blueprint $table): void {
        $table->id();
        $table->string('title');
        $table->timestamps();
    });
}
```

```sh
php artisan migrate --no-interaction
php artisan chikara:entity create
```

Run the second command in an interactive terminal. Enter `articles` for **Table**, `Article` for **Entity name**, and `articles` for **Slug**. Answer **Yes** to **Include the list?** Select **Show**, **Create**, **Edit**, and **Delete** with Space, then press Enter. Leave **Inline edit** unchecked.

Chikara generates the `Article` model with `title` fillable, the `ArticleEntity` screen, the operation classes and controllers, the pages in `resources/views/articles/`, and the menu entry. The wizard also writes `bootstrap/chikara-entities.php`, so you do not need to add CRUD routes by hand.

## 4. Authorize one local user

In `app/Providers/AppServiceProvider.php`, add these imports:

```php
use App\Models\User;
use Illuminate\Support\Facades\Gate;
```

Add this code inside `boot()`:

```php
foreach (['list', 'show', 'create', 'edit', 'delete'] as $operation) {
    Gate::define(
        'articles_entity_'.$operation,
        fn (User $user): bool => $user->email === 'editor@example.test',
    );
}
```

This grants the five abilities to the demo account only. The default save checks reuse `create` and `edit`. No roles or permission package are needed. For an existing application, use your normal user provisioning and authorization rules.

Create the demo account in your local database using Laravel Tinker:

```sh
php artisan tinker --no-interaction --execute='App\Models\User::query()->create(["name" => "Demo Editor", "email" => "editor@example.test", "password" => Illuminate\Support\Facades\Hash::make("local-demo-password")]);'
```

## 5. Try all four CRUD operations

```sh
php artisan chikara:doctor --no-interaction
php artisan route:list --path=admin/articles --no-interaction
php artisan serve --no-interaction
```

Open `/admin/login` on the local server and sign in with `editor@example.test` / `local-demo-password`. Then:

1. **Create:** Open `/admin/articles/create`, enter `First article`, and save.
2. **Read:** Open `/admin/articles`. Confirm the row appears, then open its **View** action.
3. **Update:** Choose **Edit**, change the title, and save. Check the list again.
4. **Delete:** Choose **Delete** and confirm. The row should disappear. This example does not use soft deletes.

If you see **403**, check that you signed in as the demo account and added the Gate definitions. If you see **404**, check the route include, the panel prefix, and the output of `route:list`.
