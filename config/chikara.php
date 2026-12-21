<?php

use Chikara\DataTables\DatatablesAdapter;

return [

    'name' => env('APP_NAME', 'Chikara'),

    /*
    | Ability required on an already authenticated panel. Null does not add the can: middleware.
    */
    'gate' => null,

    /*
    | Extra middleware for the Chikara::routes() group, after web and SetLocale.
    */
    'middleware' => [],

    'prefix' => 'admin',

    /*
    | Panel locale. Null uses the application locale.
    */
    'locale' => null,

    /*
    | Starting theme, when the browser has not chosen one yet.
    | light, dark, or system. system follows the operating system before the first paint.
    */
    'theme' => 'light',

    /*
    | Starting skin, when the browser has not chosen one yet.
    | neutral is Bootstrap plus the package palette. The others are the Bootswatch CSS files.
    */
    'skin' => 'neutral',

    'logo' => null,

    'logo_dark' => null,

    /*
    | Top bar and left column. Each one turns on by itself.
    */
    'topbar' => true,

    'sidebar' => true,

    /*
    | List adapter when the entity does not name its own engine.
    | An index controller may override tableAdapter().
    */
    'table' => DatatablesAdapter::class,

    /*
    | Maximum rows on one list page. length=-1 uses this ceiling.
    */
    'tables' => [
        'max_length' => 100,
    ],

    /*
    | Package log channel. Retention is the number of daily files kept.
    */
    'log' => [
        'enabled' => true,
        'retention' => 14,
        'level' => 'debug',
    ],

    /*
    | Panel guard. Null uses the default guard. The login field is email.
    */
    'auth' => [
        'guard' => null,
    ],

    /*
    | Screen directories or classes scanned by chikara:refresh. Null reads app_path('Entities').
    | A configured class that does not implement Screen is an error.
    | Runtime lookups do not scan this list: they read the entity directory.
    */
    'screens' => null,

    /*
    | Path of the entity directory. Null uses bootstrap/chikara-entities.php.
    | Only EntitiesDescriptor reads and writes that file.
    */
    'entities' => null,

    /*
    | Role names that pass every check in the panel: screens, menu entries, and columns.
    | Access::superadmin() asks RoleChecker for these names. The default checker calls
    | hasRole() when that method exists. Rebind RoleChecker for another role store.
    | The package does not create the role. An empty list leaves each check on its own permission.
    */
    'superadmin_roles' => ['developer'],

    /*
    | Disk used when an attachment class does not choose its own.
    | Default piece size in bytes. EntityAttachment::chunkBytes() replaces it.
    */
    'attachments' => [
        'disk' => 'public',
        'chunk' => 1048576,
    ],

    /*
    | Assistant in the top bar. Off hides the button and does not register the routes.
    | profile is a class that implements Chikara\Ai\Contracts\Profile. Empty uses DefaultProfile,
    | whose system prompt is instructions. provider is a name from config/ai.php.
    | The key for deepseek is DEEPSEEK_API_KEY. model empty uses that provider's default text model.
    | permission is an ability name checked with Access / Allowable. Empty lets every signed-in user in.
    */
    'ai' => [
        'enabled' => filter_var(env('CHIKARA_AI_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'provider' => env('CHIKARA_AI_PROVIDER', 'deepseek'),
        'model' => env('CHIKARA_AI_MODEL'),
        'profile' => env('CHIKARA_AI_PROFILE'),
        'permission' => env('CHIKARA_AI_PERMISSION'),
        'instructions' => env('CHIKARA_AI_INSTRUCTIONS', 'You are a helpful assistant inside an administration panel. Answer in the language used by the person you are talking with. Use only this conversation. Do not claim to look up records or change application data. Spreadsheets the user attaches arrive as text tables in the message. Images arrive as attachments. Do not invent cells past a truncation note. When the user asks for a CSV, Excel, or PDF file, call GenerateFile and paste the returned download URL in the reply exactly as given.'),
    ],

];
