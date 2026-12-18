<?php

namespace Chikara;

use Chikara\Console\EntityRoutes;
use Chikara\Entities\AbilityChecker;
use Chikara\Entities\EntitiesDescriptor;
use Chikara\Http\Controllers\AccountController;
use Chikara\Http\Controllers\AssistantController;
use Chikara\Http\Controllers\AttachmentController;
use Chikara\Http\Controllers\DashboardController;
use Chikara\Http\Controllers\PasswordController;
use Chikara\Http\Controllers\RelationController;
use Chikara\Http\Controllers\SessionController;
use Chikara\Http\Middleware\Authenticate;
use Chikara\Http\Middleware\AuthorizeAssistant;
use Chikara\Http\Middleware\RedirectIfAuthenticated;
use Chikara\Http\Middleware\SetLocale;
use Chikara\Logging\Channel;
use Chikara\Menu\Menu;
use Chikara\Menu\MenuItem;
use Chikara\Menu\MenuRegistry;
use Closure;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * Panel facade. It does not know the application's entities.
 *
 * routes() registers login, password, logout, dashboard, account, and relation search under the
 * configured prefix and middleware, then runs the application closure inside the authenticated
 * group. The application writes Screen routes in that closure. menu() hands a Menu to the closure
 * so a definition assembled in code can fill MenuRegistry. The application menu is loaded from
 * config by MenuLoader. Log calls go to the chikara channel.
 */
class Chikara
{
    /**
     * Clear the menu stored in MenuRegistry.
     *
     * The service provider calls this on every boot so a previous registration does not leak into the
     * next one.
     */
    public static function flush(): void
    {
        app(MenuRegistry::class)->flush();
    }

    /**
     * Run one menu definition.
     *
     * The service provider loads config/menu/top.php and config/menu/sidebar.php through MenuLoader.
     * This closure is the builder for a definition assembled in code.
     *
     * @param  Closure  $define  Receives a Menu and adds groups and links to it.
     */
    public static function menu(Closure $define): void
    {
        $define(new Menu(app(MenuRegistry::class)));
    }

    /**
     * Read whether the top bar is on.
     *
     * @return bool True when chikara.topbar is null or truthy. False only when the config value is explicitly false.
     */
    public static function topbarEnabled(): bool
    {
        return config('chikara.topbar') === null ? true : (bool) config('chikara.topbar');
    }

    /**
     * Read whether the side bar is on.
     *
     * @return bool True when chikara.sidebar is null or truthy. False only when the config value is explicitly false.
     */
    public static function sidebarEnabled(): bool
    {
        return config('chikara.sidebar') === null ? true : (bool) config('chikara.sidebar');
    }

    /**
     * Read whether the assistant is on.
     *
     * @return bool True only when chikara.ai.enabled is truthy. False hides the button and skips the assistant routes.
     */
    public static function aiEnabled(): bool
    {
        return (bool) config('chikara.ai.enabled');
    }

    /**
     * Read the optional assistant permission name.
     *
     * @return string|null Ability checked with AbilityChecker. Null when any signed-in user may use the assistant.
     */
    public static function aiPermission(): ?string
    {
        $permission = config('chikara.ai.permission');

        if (! is_string($permission)) {
            return null;
        }

        $permission = trim($permission);

        return $permission === '' ? null : $permission;
    }

    /**
     * Read whether the current user may see and call the assistant.
     *
     * @return bool True when the assistant is on and the optional permission is open or granted.
     */
    public static function aiAllowed(): bool
    {
        if (! self::aiEnabled()) {
            return false;
        }

        $permission = self::aiPermission();

        if ($permission === null) {
            return true;
        }

        return app(AbilityChecker::class)->allows($permission);
    }

    /**
     * Return the top-bar items.
     *
     * @return list<MenuItem> The same list topbarItems() returns.
     */
    public static function menuItems(): array
    {
        return static::topbarItems();
    }

    /**
     * Return the sorted top-bar items from the registry.
     *
     * @return list<MenuItem> Items placed on the top bar or on both bars.
     */
    public static function topbarItems(): array
    {
        return app(MenuRegistry::class)->topbarItems();
    }

    /**
     * Return the sorted side-bar items from the registry.
     *
     * @return list<MenuItem> Items placed on the side bar or on both bars.
     */
    public static function sidebarItems(): array
    {
        return app(MenuRegistry::class)->sidebarItems();
    }

    /**
     * Read the panel guard name.
     *
     * @return string|null The configured guard, or null when it is missing or empty so Laravel uses the default guard.
     */
    public static function guardName(): ?string
    {
        $guard = config('chikara.auth.guard');

        return is_string($guard) && $guard !== '' ? $guard : null;
    }

    /**
     * List the route names routes() registers itself.
     *
     * The doctor requires each of these names exactly once. Screen routes are not included.
     *
     * @return list<string> The package route names.
     */
    public static function packageRouteNames(): array
    {
        $names = [
            'chikara.login',
            'chikara.login.store',
            'chikara.logout',
            'chikara.dashboard',
            'chikara.password.request',
            'chikara.password.email',
            'chikara.password.reset',
            'chikara.password.update',
            'chikara.account',
            'chikara.account.update',
            'chikara.relations',
            'chikara.attachments.upload',
            'chikara.attachments.order',
            'chikara.attachments.meta',
            'chikara.attachments.destroy',
            'chikara.attachments.download',
            'chikara.attachments.file',
        ];

        if (self::aiEnabled()) {
            $names[] = 'chikara.ai.conversations.index';
            $names[] = 'chikara.ai.conversations.show';
            $names[] = 'chikara.ai.conversations.destroy';
            $names[] = 'chikara.ai.messages.store';
            $names[] = 'chikara.ai.files.download';
        }

        return $names;
    }

    /**
     * Register the package routes and the password-reset URL.
     *
     * The outer group uses the web middleware, SetLocale, chikara.middleware, the configured prefix,
     * and a numeric constraint on {id}. Login and password sit in the guest group. Logout, dashboard,
     * account, relation search, the assistant when chikara.ai.enabled is on, and $resources sit in
     * the authenticated group. Entity routes from
     * the directory are registered in that same group, after the package routes and after
     * $resources. Laravel's reset-password notification is then pointed at the panel reset route.
     *
     * @param  Closure|null  $resources  Application routes, usually the body of routes/chikara.php. Null registers only the package routes.
     */
    public static function routes(?Closure $resources = null): void
    {
        $extra = config('chikara.middleware', []);

        if (! is_array($extra)) {
            $extra = [];
        }

        Route::middleware(['web', SetLocale::class, ...array_values($extra)])
            ->prefix((string) config('chikara.prefix'))
            ->whereNumber('id')
            ->group(function () use ($resources): void {
                Route::middleware(RedirectIfAuthenticated::class)->group(function (): void {
                    Route::get('login', [SessionController::class, 'create'])->name('chikara.login');
                    Route::post('login', [SessionController::class, 'store'])->name('chikara.login.store');
                    Route::get('password/forgot', [PasswordController::class, 'request'])->name('chikara.password.request');
                    Route::post('password/forgot', [PasswordController::class, 'email'])->name('chikara.password.email');
                    Route::get('password/reset/{token}', [PasswordController::class, 'reset'])->name('chikara.password.reset');
                    Route::post('password/reset', [PasswordController::class, 'update'])->name('chikara.password.update');
                });

                Route::middleware(Authenticate::middleware())->group(function () use ($resources): void {
                    Route::post('logout', [SessionController::class, 'destroy'])->name('chikara.logout');
                    Route::get('/', [DashboardController::class, 'index'])->name('chikara.dashboard');
                    Route::get('account', [AccountController::class, 'edit'])->name('chikara.account');
                    Route::put('account', [AccountController::class, 'update'])->name('chikara.account.update');
                    Route::get('relations/{screen}/{column}', RelationController::class)
                        ->name('chikara.relations')
                        ->where([
                            'screen' => '[A-Za-z0-9_-]+',
                            'column' => '[A-Za-z0-9_]+',
                        ]);
                    Route::post('attachments/{draft}', [AttachmentController::class, 'upload'])
                        ->name('chikara.attachments.upload');
                    Route::put('attachments/{draft}/order', [AttachmentController::class, 'order'])
                        ->name('chikara.attachments.order');
                    Route::patch('attachments/{draft}/items/{item}', [AttachmentController::class, 'meta'])
                        ->name('chikara.attachments.meta');
                    Route::delete('attachments/{draft}/items/{item}', [AttachmentController::class, 'destroy'])
                        ->name('chikara.attachments.destroy');
                    Route::get('attachments/{draft}/items/{item}', [AttachmentController::class, 'download'])
                        ->name('chikara.attachments.download');
                    Route::get('attachments/files/{attachment}', [AttachmentController::class, 'file'])
                        ->name('chikara.attachments.file')
                        ->whereNumber('attachment');

                    if (self::aiEnabled()) {
                        Route::middleware(AuthorizeAssistant::class)->group(function (): void {
                            Route::get('ai/conversations', [AssistantController::class, 'index'])
                                ->name('chikara.ai.conversations.index');
                            Route::get('ai/conversations/{conversation}', [AssistantController::class, 'show'])
                                ->name('chikara.ai.conversations.show')
                                ->whereUuid('conversation');
                            Route::delete('ai/conversations/{conversation}', [AssistantController::class, 'destroy'])
                                ->name('chikara.ai.conversations.destroy')
                                ->whereUuid('conversation');
                            Route::post('ai/messages', [AssistantController::class, 'store'])
                                ->middleware('throttle:30,1')
                                ->name('chikara.ai.messages.store');
                            Route::get('ai/files/{file}', [AssistantController::class, 'download'])
                                ->name('chikara.ai.files.download')
                                ->whereUuid('file');
                        });
                    }

                    if ($resources !== null) {
                        $resources();
                    }

                    EntityRoutes::register(app(EntitiesDescriptor::class));
                });
            });

        Route::getRoutes()->refreshNameLookups();

        ResetPassword::createUrlUsing(function (CanResetPassword $user, string $token): string {
            return route('chikara.password.reset', [
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ]);
        });
    }

    /**
     * Write a debug line to the chikara log channel.
     *
     * @param  string|\Stringable  $message  Log message.
     * @param  array  $context  Extra context passed to the logger. Defaults to an empty array.
     */
    public static function logDebug(string|\Stringable $message, array $context = []): void
    {
        Log::channel(Channel::NAME)->debug($message, $context);
    }

    /**
     * Write an info line to the chikara log channel.
     *
     * @param  string|\Stringable  $message  Log message.
     * @param  array  $context  Extra context passed to the logger. Defaults to an empty array.
     */
    public static function logInfo(string|\Stringable $message, array $context = []): void
    {
        Log::channel(Channel::NAME)->info($message, $context);
    }

    /**
     * Write a warning line to the chikara log channel.
     *
     * @param  string|\Stringable  $message  Log message.
     * @param  array  $context  Extra context passed to the logger. Defaults to an empty array.
     */
    public static function logWarning(string|\Stringable $message, array $context = []): void
    {
        Log::channel(Channel::NAME)->warning($message, $context);
    }

    /**
     * Write an error line to the chikara log channel.
     *
     * @param  string|\Stringable  $message  Log message.
     * @param  array  $context  Extra context passed to the logger. Defaults to an empty array.
     */
    public static function logError(string|\Stringable $message, array $context = []): void
    {
        Log::channel(Channel::NAME)->error($message, $context);
    }

    /**
     * Write a line at the channel's configured level.
     *
     * @param  string|\Stringable  $message  Log message.
     * @param  array  $context  Extra context passed to the logger. Defaults to an empty array.
     */
    public static function log(string|\Stringable $message, array $context = []): void
    {
        $level = config('logging.channels.'.Channel::NAME.'.level', 'debug');

        Log::channel(Channel::NAME)->log($level, $message, $context);
    }
}
