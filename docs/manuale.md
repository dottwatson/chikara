# Manuale Chikara

Chikara è il pannello. Il progetto Laravel è l’applicazione. Il pacchetto fornisce layout, login, menu, form, lettura di una DataTable e le azioni di una risorsa. Il progetto mette rotte, modelli, query, colonne, regole e nomi dei permessi nei punti di Laravel.

Questo manuale descrive il comportamento del codice in `packages/chikara`. L’esempio concreto è la schermata magazzini di questo progetto. Un altro progetto, per esempio un CMS, consuma lo stesso pacchetto e sostituisce modello, Index, controller, rotte e permessi.

## Confine

Il pacchetto non conosce prodotti, magazzini, kit, cassa, prezzi, Magento o eBay. Non registra rotte. Non costruisce la query di una schermata. Richiede Yajra, perché senza quel pacchetto la lista non si carica. Spatie resta dell’applicazione: i nomi dei permessi e il trait sull’utente li decide il progetto.

| Pezzo | Dove sta |
| --- | --- |
| Pacchetto `dottwatson/chikara`, namespace `Chikara` | `packages/chikara` |
| Rotte del pannello | `routes/chikara.php`, caricato da `bootstrap/app.php` |
| Lista di una schermata | `app/Entities/{Nome}/Index.php` |
| Controller della schermata | `app/Http/Controllers/...` |
| Regole di validazione | `app/Http/Requests/...` |
| Voci di menu | `App\Providers\AppServiceProvider` |
| Permessi e ruoli | Spatie sull’utente Laravel |

Composer lo richiede come path repository con symlink. Il campo `version` in `packages/chikara/composer.json` è `0.1.0` finché la cartella non è un repository git. Il service provider è `Chikara\ChikaraServiceProvider` ed è scoperto da Composer.

In questo progetto i comandi Artisan, Pint e i test vanno con `/usr/bin/php8.4`. Il `php` di default della macchina è 8.3 e il lock dell’applicazione richiede PHP `>= 8.4.1`.

## Installazione su un progetto nuovo

Il progetto è un Laravel 13, con PHP che soddisfa `^8.3`, utenti e sessioni già migrati. Chikara non crea tabelle. Il service provider `Chikara\ChikaraServiceProvider` si registra da Composer.

Il pacchetto non è ancora un repository git pubblico. Finché non lo è, Composer lo trova con un repository `path`. Il campo `version` `0.1.0` serve a quell’installazione. Quando il repository git esiste, lo stesso nome si richiede con un repository `vcs` e il tag al posto del campo `version`.

Nel `composer.json` del progetto:

```json
"repositories": [
    {
        "type": "path",
        "url": "packages/chikara",
        "options": { "symlink": true }
    }
]
```

Poi:

```sh
composer require dottwatson/chikara:^0.1.0
php artisan chikara:install
```

Composer installa anche `yajra/laravel-datatables-oracle` e `yajra/laravel-datatables-html`. Il comando collega il progetto: pubblica la config se manca, scrive `routes/chikara.php` se manca, aggiunge il `require` e il JSON ajax in `bootstrap/app.php`, aggiunge il workspace npm, aggiunge gli input Vite e `preserveSymlinks`, poi esegue `npm install` se manca Bootstrap o `@tabler/icons-webfont`, e `npm run build` se il manifest non contiene gli asset di Chikara. Una seconda esecuzione non sovrascrive config, rotte o file già collegati. `--no-npm` salta install e build.

Spatie non viene installato dal comando.

### Configurazione

`chikara:install` copia `config/chikara.php` se il progetto non lo ha. Le chiavi che non si sovrascrivono restano quelle del pacchetto: prefisso `admin`, tema `light`, skin `neutral`. Nome e locale si impostano qui.

### Rotte

Il pacchetto non registra rotte. `chikara:install` scrive `routes/chikara.php` se manca e lo carica da `bootstrap/app.php`:

```php
->withRouting(
    web: __DIR__.'/../routes/web.php',
    commands: __DIR__.'/../routes/console.php',
    health: '/up',
    then: function (): void {
        require base_path('routes/chikara.php');
    },
)
```

Nello stesso file, le risposte di errore ajax e JSON restano JSON. L’endpoint `{slug}/rows` di una lista è una richiesta ajax.

```php
->withExceptions(function (Exceptions $exceptions): void {
    $exceptions->shouldRenderJsonWhen(
        fn (Request $request) => $request->is('api/*') || $request->expectsJson() || $request->ajax(),
    );
})
```

`routes/chikara.php` minimo, senza schermate:

```php
use Chikara\Http\Controllers\AccountController;
use Chikara\Http\Controllers\DashboardController;
use Chikara\Http\Controllers\PasswordController;
use Chikara\Http\Controllers\SessionController;
use Chikara\Http\Middleware\Authenticate;
use Chikara\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', SetLocale::class])
    ->prefix((string) config('chikara.prefix'))
    ->group(function (): void {
        Route::middleware('guest')->group(function (): void {
            Route::get('login', [SessionController::class, 'create'])->name('login');
            Route::post('login', [SessionController::class, 'store'])->name('chikara.login.store');
            Route::get('password/forgot', [PasswordController::class, 'request'])->name('password.request');
            Route::post('password/forgot', [PasswordController::class, 'email'])->name('password.email');
            Route::get('password/reset/{token}', [PasswordController::class, 'reset'])->name('password.reset');
            Route::post('password/reset', [PasswordController::class, 'update'])->name('password.update');
        });

        Route::middleware(Authenticate::class)->group(function (): void {
            Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
            Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
            Route::get('account', [AccountController::class, 'edit'])->name('chikara.account');
            Route::put('account', [AccountController::class, 'update'])->name('chikara.account.update');
        });
    });
```

I nomi `login`, `password.request`, `password.email`, `password.reset`, `password.update`, `logout` e `dashboard` restano questi: il layout, il broker delle password e il middleware li chiamano così. Le rotte di una risorsa si aggiungono dentro il gruppo autenticato, con i path fissi prima di `{id}`.

A questo punto `GET /admin/login` mostra il login e, dopo l’accesso, `GET /admin` mostra il pannello. Topbar e sidebar sono accese. I menu sono vuoti finché `AppServiceProvider` non registra voci con `Chikara::topbar()` e `Chikara::sidebar()`. `Chikara::menu()` registra sulla topbar.

### Frontend

`packages/chikara/package.json` dichiara Bootstrap, jQuery, Select2, DataTables, Buttons, ColumnControl, JSZip e `@tabler/icons-webfont`. Il progetto non li ridichiara. `chikara:install` aggiunge nel `package.json` del progetto un solo workspace:

- sviluppo con repository `path`: `packages/chikara`
- installazione in cui i file stanno in vendor: `vendor/dottwatson/chikara`

Poi installa le dipendenze e compila, quando serve.

In `vite.config.js` il comando imposta `resolve.preserveSymlinks` a `true` e aggiunge gli input:

- `vendor/dottwatson/chikara/resources/css/chikara.css`
- `vendor/dottwatson/chikara/resources/js/chikara.js`
- `vendor/dottwatson/chikara/resources/css/datatables.css`
- `vendor/dottwatson/chikara/resources/js/datatables.js`

Il layout del pannello chiede a `@vite` solo `chikara.css` e `chikara.js` (shell, menu, form, Flatpickr, jQuery, plugin Select2). `<x-chikara.table>` riceve la classe adapter e include la vista che quella classe dichiara con `view()`. La vista DataTables carica in più `datatables.css` e `datatables.js`. Login, dashboard e form non includono DataTables. Un motore custom che estende `chikara::layouts.panel` non deve includere l’entry DataTables. `npm run build` (o `npm run dev`) produce il manifest. Senza manifest e senza `public/hot`, il layout non emette i tag e la pagina resta senza CSS del pannello.

### Permessi

Spatie si aggiunge solo se una schermata, un campo, una colonna o una voce di menu passa un nome di permesso o di ruolo.

```sh
composer require spatie/laravel-permission
php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
php artisan migrate
```

Il modello `User` usa `Spatie\Permission\Traits\HasRoles`. Senza quel trait, `$user->can()` di Spatie e `hasRole()` non esistono.

Senza Spatie il pannello parte lo stesso. `permission()` a `null` consente l’operazione a qualunque utente autenticato. Una colonna con un ruolo richiesto resta nascosta, perché il modello non ha `hasRole()`.

### Prima schermata

La lista e il form non arrivano con l’installazione. Il progetto aggiunge modello, l'entity in `app/Entities` (con `Index` per la lista), i controller in `app/Http/Controllers/Entities/{Classe}/`, Form Request, rotte `chikara.{slug}.*` e, se serve, la voce di menu. L’esempio completo è la sezione «Esempio: magazzini».

## Dipendenze

`packages/chikara/composer.json` suggerisce, ma non richiede:

- `yajra/laravel-datatables-oracle`
- `yajra/laravel-datatables-html`

`DatatablesAdapter` importa `Column`, `DataTables` e `EloquentDataTable`: un progetto che usa quel motore li mette nel `require` del proprio `composer.json`. Un’altra classe che implementa solo `Chikara\Http\Lists\Engine` senza `DatatablesAdapter` non li richiede. La config pubblicata di Yajra sta nel progetto, in `config/datatables.php`; `max_length` è `100`.

Il `composer.json` del progetto richiede `spatie/laravel-permission` `^8.5`. Questo progetto richiede anche i due pacchetti Yajra, perché la lista usa `DatatablesAdapter`.

L’utente del progetto usa `Spatie\Permission\Traits\HasRoles`. Senza quel trait, `$user->can()` e `$user->hasRole()` non esistono e i controlli di colonna per ruolo non passano.

Il frontend sta nel pacchetto: `packages/chikara/package.json` richiede Bootstrap 5, jQuery, Select2, DataTables 3, Buttons, ColumnControl, JSZip e `@tabler/icons-webfont`. Il progetto non li ridichiara. Il suo `package.json` ha il workspace `packages/chikara`, così `npm install` alla radice installa quelle dipendenze. Vite del progetto compila gli entry del pacchetto. `vite.config.js` ha `resolve.preserveSymlinks: true` e questi input, oltre a skin Bootstrap e file in `resources/css/skins`:

- `vendor/dottwatson/chikara/resources/css/chikara.css`
- `vendor/dottwatson/chikara/resources/js/chikara.js`
- `vendor/dottwatson/chikara/resources/css/datatables.css`
- `vendor/dottwatson/chikara/resources/js/datatables.js`

Il layout del pannello chiama `@vite` solo con `chikara.css` e `chikara.js`. La pagina lista DataTables carica il secondo bundle dal componente tabella. Senza `preserveSymlinks` la chiave del manifest non coincide con la chiave chiesta da Blade, perché Composer espone il pacchetto come symlink sotto `vendor/dottwatson/chikara`. Il layout emette i tag Vite solo se esistono `public/build/manifest.json` oppure `public/hot`.

`packages/chikara/resources/js/jquery.js` importa il pacchetto npm `jquery`, assegna `window.$` e `window.jQuery` ed è il primo import sia di `chikara.js` sia di `datatables.js`. Vite risolve lo stesso modulo: una sola istanza in pagina, non un secondo caricamento di jQuery. `chikara.js` registra Select2 4.2.0 subito dopo (`select2(window, window.jQuery)`); subito dopo la registrazione il default del plugin è `theme: 'bootstrap-5'`, quindi `.select2()` senza opzioni usa quel tema. In `chikara.css` resta il CSS stock di Select2 ed è importato il CSS di `select2-bootstrap-5-theme`. Gli override su `.select2-container--bootstrap-5` usano le variabili Bootstrap (carattere, raggio, bordo, colori), anche per il dropdown appeso al `body`, così il controllo non resta sulle misure fisse del tema. Sfondo, padding e focus arrivano da `--chikara-input-bg`, `--chikara-input-padding-y`, `--chikara-input-padding-x`, `--chikara-input-focus-border` e `--chikara-input-focus-shadow` quando la skin le pubblica; altrimenti lo sfondo è `--bs-body-bg` e il padding resta quello di Bootstrap. Clean le pubblica: i suoi `.form-control` usano `--bs-secondary-bg`, un padding proprio e nessun anello di focus. Con `data-bs-theme='dark'` restano freccia e pulsante di clear, disegnati dal tema con un SVG a colore fisso. Se `document.documentElement.lang` inizia con `it` (stesso criterio di `calendar.js` e delle etichette DataTables), il default del plugin è `language: 'it'` con `select2/dist/js/i18n/it`; altrimenti resta l’inglese. Il pacchetto non chiama `.select2()` sulle select: switch, filtri e select nativi restano com’è; chi ne ha bisogno invoca `.select2()` sulla propria select, con `$.fn.select2` già presente sulle pagine del layout. DataTables 3 registra `$.fn.DataTable` nel momento in cui `datatables.js` viene valutato.

Oltre a quei due entry, `vite.config.js` compila `node_modules/bootstrap/dist/css/bootstrap.min.css` e ogni file in `vendor/dottwatson/chikara/resources/css/skins`. Sono i fogli della skin: il layout ne collega uno solo. `chikara.css` non importa più Bootstrap, perché la skin scelta è già un Bootstrap completo.

## Configurazione

Il pacchetto unisce `packages/chikara/config/chikara.php` sulla chiave `chikara`. L’applicazione può pubblicare il file con il tag `chikara-config`. In questo progetto `config/chikara.php` è la copia pubblicata: stesse chiavi del pacchetto, con `name` `Bicasbia` e `locale` `it`.

Le view si pubblicano con `php artisan chikara:publish view all`, oppure con i tipi separati da virgola: `auth`, `components`, `entity`, `errors`, `form`, `layouts`, `pages`, `tables`. Finiscono in `resources/views/vendor/chikara` e da lì hanno la precedenza sul pacchetto. Un file già presente resta com’è. `--force` elenca i file esistenti, avvisa che il lavoro fatto verrà sovrascritto e, dopo la conferma, li rigenera.

| Chiave | Default del pacchetto | Effetto |
| --- | --- | --- |
| `name` | `APP_NAME` oppure `Chikara` | Nome nel titolo e accanto al logo. Con topbar e sidebar, sta nella cella a sinistra, larga come la sidebar. Qui è `Bicasbia`. |
| `prefix` | `admin` | Prefisso URL di `routes/chikara.php`. |
| `locale` | `null` | Lingua del pannello se l’utente non ne ha una. `SetLocale` usa prima `users.locale` (per esempio `fr_FR`), poi questa chiave, poi la locale dell’applicazione. Date, ore e numeri delle colonne senza `render` proprio seguono quel codice tramite Intl. Un `render` resta com’è. Il valore salvato, filtri e ordinamento restano nel formato macchina. |
| `theme` | `light` | Tema iniziale se il browser non ha `localStorage.chikara-theme`. |
| `skin` | `neutral` | Skin di partenza se il browser non ha `localStorage.chikara-skin`. |
| `logo` | `null` | URL del logo in tema chiaro. |
| `logo_dark` | `null` | URL del logo in tema scuro. Se manca, si usa `logo`. |
| `topbar` | `true` | Disegna la barra in alto. `false` la toglie. Le voci restano registrate. |
| `sidebar` | `true` | Disegna la colonna a sinistra. `false` la toglie. Le voci restano registrate. |
| `log.enabled` | `true` | Accende il canale di log del pacchetto. `false` lo spegne. Valore letterale nel config del pacchetto, non env. |
| `log.retention` | `14` | Numero di file giornalieri tenuti quando il log è attivo. Intero letterale nel config del pacchetto, non env. |

All’avvio `ChikaraServiceProvider::boot()` chiama `Chikara\Logging\Channel::register()`. Il pacchetto registra da solo il canale Laravel `logging.channels.chikara`. Non si modifica `config/logging.php` dell’applicazione e `chikara:install` non lo patcha.

Con `chikara.log.enabled` a `true` (default) il driver è `daily`, il path è `storage_path('logs/chikara.log')`, il livello è `debug`. Laravel scrive in `storage/logs/chikara-YYYY-MM-DD.log`. La chiave `days` del canale è l’intero `config('chikara.log.retention')` (default `14`). Non c’è una chiave di configurazione per il livello.

Con `chikara.log.enabled` a `false` il canale `chikara` esiste comunque e il driver è `null`. `Log::channel('chikara')` non scrive file e non lancia un’eccezione per canale mancante. Laravel non ha un driver `null` nativo: il pacchetto registra un creator per quel nome così i messaggi si scartano e non finiscono nel log di emergenza.

In questo progetto `config/chikara.php` riporta anche `log.enabled` e `log.retention`, con gli stessi valori del pacchetto. Per questa API non è stata aggiunta una chiave di configurazione nuova; `config/logging.php` e `config/chikara.php` dell’applicazione non sono stati modificati.

La classe `Chikara` espone cinque metodi statici che scrivono sul canale già registrato (`Chikara\Logging\Channel::NAME`, valore `chikara`), equivalenti a `Log::channel('chikara')` con il livello indicato:

- `Chikara::logDebug(string|\Stringable $message, array $context = []): void` — livello `debug`
- `Chikara::logInfo(string|\Stringable $message, array $context = []): void` — livello `info`
- `Chikara::logWarning(string|\Stringable $message, array $context = []): void` — livello `warning`
- `Chikara::logError(string|\Stringable $message, array $context = []): void` — livello `error`
- `Chikara::log(string|\Stringable $message, array $context = []): void` — livello preso da `logging.channels.chikara.level`; se la chiave manca, il fallback è `debug`. Oggi il canale attivo ha livello `debug` (come sopra).

Con `chikara.log.enabled` a `false` i metodi chiamano comunque il canale a driver `null`: non scrivono file e non lanciano eccezioni, come `Log::channel('chikara')`.

Logo e nome stanno nel config. La skin non li contiene.

### Skin

La skin è il CSS di Bootstrap. Il tema chiaro/scuro sta sopra, con `data-bs-theme`.

Nel pacchetto, `resources/css/skins/` tiene i CSS. `neutral.css` è solo la palette (colori, navbar, sidebar) e si carica dopo Bootstrap.

Quattordici skin sono compilate nel pacchetto, sopra Bootstrap 5.3, con chiaro e scuro nello stesso foglio. Nel select stanno subito dopo Neutral. Clean riprende palette, carattere e misure di base del tema Dhonu: Momo Trust Sans a 13px, primary blu, raggio 0.5rem, card bianche con un'ombra leggera. Il danger resta il rosso `#e74c5c`. Le altre tredici sono volutamente sobrie: un accento, grigi della stessa temperatura, angoli stretti, niente ombre, e un carattere proprio: Quill (bianco e nero, Source Serif 4), Quartz (Inter), Inkwell (IBM Plex Sans), Ledger (Source Sans 3), Harbor (Libre Franklin), North (Manrope), Mist (Karla), Atelier (Outfit), Grove (Nunito Sans), Vellum (Literata), Linen (Figtree), Cedar (Bitter), Parchment (Libre Baskerville). Le fonti Sass stanno in `resources/scss/skins/` e si ricompilano con `node packages/chikara/resources/scss/build-skins.mjs`. `clean.scss` è scritto a mano: lo script lo compila e non lo rigenera.

Le altre diciotto sono i temi Bootswatch 5.3.8, MIT, gli stessi della galleria di bootstrap.build: Superhero, Materia, Journal, Solar, Sandstone, Cerulean, Cyborg, Slate, United, Lumen, Pulse, Simplex, Cosmo, Flatly, Litera, Sketchy, Spacelab, Minty. Ognuna, studio o Bootswatch, è un `bootstrap.css` intero e sostituisce il foglio di Bootstrap. Cyborg, Slate, Solar e Superhero restano scuri anche col tema chiaro, perché la loro palette chiara è già scura. Le skin studio e le altre Bootswatch passano al scuro col pulsante Tema.

Lo script in testa al layout legge `localStorage.chikara-skin` e, se manca, `config('chikara.skin')`. Scrive il `<link>` della skin prima del disegno. Per `neutral` i link sono due: Bootstrap e `neutral.css`. Il select Skin, accanto al pulsante Tema, salva la scelta e cambia il foglio senza ricaricare la pagina. La topbar usa `--bs-primary` della skin attiva. La sidebar usa lo stesso colore, scurito. Il testo delle barre è bianco, oppure il contrasto calcolato sul colore della skin. Cambiare skin cambia le barre, non solo la pagina.

Una skin PHP resta possibile per un nome che non ha un CSS nel pacchetto. `Chikara\Support\Skin` la cerca in `resources/chikara/skins/{nome}.php` e poi in `packages/chikara/resources/skins/{nome}.php`. Il file ritorna `light` e `dark`. Il layout la stampa in `<style id="chikara-php-skin">` e la tiene attiva solo quando la scelta è quel nome. `neutral.php` ripete i valori di `neutral.css` per chi vuole copiarli: con la skin `neutral` il pannello usa il CSS.

Il pulsante Tema alterna `data-bs-theme` tra `light` e `dark` e salva la scelta in `localStorage` con chiave `chikara-theme`. Lo stesso script in testa applica anche il tema e la sidebar compressa prima del disegno della pagina.

## Rotte

`bootstrap/app.php` carica `routes/chikara.php` nel `then` di `withRouting`. Il gruppo usa il middleware `web`, `Chikara\Http\Middleware\SetLocale` e il prefisso `config('chikara.prefix')`.

Le rotte guest usano i nomi che Laravel si aspetta per login e reset password:

| Metodo e path | Azione | Nome |
| --- | --- | --- |
| `GET login` | `SessionController@create` | `login` |
| `POST login` | `SessionController@store` | `chikara.login.store` |
| `GET password/forgot` | `PasswordController@request` | `password.request` |
| `POST password/forgot` | `PasswordController@email` | `password.email` |
| `GET password/reset/{token}` | `PasswordController@reset` | `password.reset` |
| `POST password/reset` | `PasswordController@update` | `password.update` |

Le rotte autenticate usano `Chikara\Http\Middleware\Authenticate`. Una richiesta ajax o che si aspetta JSON non viene rediretta: Laravel risponde 401. Il JS del pannello, su 401, manda il browser a `route('login')`.

| Metodo e path | Azione | Nome |
| --- | --- | --- |
| `POST logout` | `SessionController@destroy` | `logout` |
| `GET /` | `DashboardController@index` | `dashboard` |
| `GET account` | `AccountController@edit` | `chikara.account` |
| `PUT account` | `AccountController@update` | `chikara.account.update` |

Il login riuscito rigenera la sessione e va a `redirect()->intended(route('dashboard'))`. Il logout invalida la sessione, rigenera il token e torna a `login`.

### Rotte di una risorsa

Per lo slug `warehouses` i nomi sono `chikara.warehouses.{azione}`. L’ordine nel file conta: i path fissi stanno prima di `{id}`.

| Metodo e path | Controller | Nome |
| --- | --- | --- |
| `GET` o `POST {slug}/rows` | `{Classe}IndexController@rows` | `chikara.{slug}.rows` |
| `GET {slug}` | `{Classe}IndexController@index` | `chikara.{slug}.index` |
| `GET {slug}/create` | `{Classe}CreateController@create` | `chikara.{slug}.create` |
| `POST {slug}/store` | `{Classe}CreateController@store` | `chikara.{slug}.store` |
| `GET {slug}/edit/{id}` | `{Classe}UpdateController@edit` | `chikara.{slug}.edit` |
| `PUT` o `PATCH {slug}/update/{id}` | `{Classe}UpdateController@update` | `chikara.{slug}.update` |
| `PATCH {slug}/inline/{id}` | `{Classe}UpdateController@inline` | `chikara.{slug}.inline` |
| `DELETE {slug}/soft-delete/{id}` | `{Classe}DeleteController@softDelete` | `chikara.{slug}.soft-delete` (solo se il modello usa `SoftDeletes` e il CRUD include cancella; nei permessi non c’è) |
| `DELETE {slug}/delete/{id}` | `{Classe}DeleteController@delete` | `chikara.{slug}.delete` |
| `GET {slug}/show/{id}` | `{Classe}ShowController@show` | `chikara.{slug}.show` |

Il parametro si chiama `{id}` ed è una stringa. Non c’è implicit binding. Il controller cerca con la chiave primaria del modello (`warehouse_id` per i magazzini).

`bootstrap/app.php` rende JSON le risposte di errore quando il path è `api/*`, la richiesta si aspetta JSON, oppure è ajax. L’endpoint `{slug}/rows` è ajax e riceve JSON. DataTables lo chiama in GET o POST: draw, colonne, ordinamento, ricerca e filtri stanno nel body, con l’header `X-CSRF-TOKEN`. Le pagine HTML sono `index`, `create`, `edit` e `show`.

## Entity e controller

L'entity, `app/Entities/{Classe}Entity.php`, implementa `Chikara\Http\Entities\Screen`. Descrive il soggetto: slug, modello, motore di lista, permesso, Form Request, operazioni, etichette, campi e layout. Non disegna pagine e non risponde alle rotte.

I controller della schermata stanno in `app/Http/Controllers/Entities/{Classe}/`, estendono `Chikara\Http\Controllers\EntityController` e dichiarano `entity()` con la class-string di `{Classe}Entity` (`Screen`). Il generatore `chikara:entity` scrive gli stessi nomi di `EntityScaffolder::routeBlock()`.

| File | Ruolo |
| --- | --- |
| `{Classe}IndexController` | `index()` è quello di `EntityController`: `page()` dell'adapter. `rows()` è il JSON DataTables, se l'adapter lo implementa. |
| `{Classe}CreateController` | `create()`: `chikara::entity.page` con `Definition::getCreateDefinition()->buildForm()`. `store()`: `getCreateDefinition()->persist($request)`. |
| `{Classe}UpdateController` | `edit()`: `chikara::entity.page` con `getEditDefinition()->buildForm($id)`. `update()`: `persist($request, $id)`. `inline()`: modifica in cella. |
| `{Classe}DeleteController` | `delete()` e, se previsto, `softDelete()`. |
| `{Classe}ShowController` | `show()`: `view('chikara::entity.show', ...)` con i campi di `getShowDefinition()->fields()`. |

`{Classe}Entity` resta l’identità `Screen`: slug, modello, permesso, Form Request, operazioni, etichette. `definition()` indica la classe `Definition`. Con `listing()` a `null` il controller legge l'`Index` da quella definizione. `listing()` valorizza un motore solo quando la tabella è scritta a mano.

| Metodo di `Screen` | Ruolo |
| --- | --- |
| `slug()` | Segmento URL e parte centrale del nome rotta `chikara.{slug}.{azione}`. |
| `model()` | Class-string Eloquent. |
| `listing()` | Class-string di `Chikara\Http\Lists\Engine`, risolta con `app()`, oppure `null`. `null` usa l'`Index` della definizione. |
| `definition()` | Class-string di `EntityDefinition`, oppure `null` se la lista è un motore scritto a mano. |
| `permission()` | Un permesso Spatie per tutta la schermata. `null` consente ogni operazione a chi è autenticato. |
| `formRequest()` | Class-string della Form Request, oppure `null`. |
| `operations()` | Elenco di operazioni consentite. `null` le consente tutte. |
| `singular()` / `plural()` | Titolo di scheda e form, titolo della lista. |
| `fields()` | Obbligatorio sull'interfaccia. Elenco di `Chikara\Form\Field`. Le pagine create, edit e show di un'`EntityDefinition` non lo leggono: i campi arrivano da `Create::scheme()`, `Update::scheme()` e `Show::scheme()`. |
| `layout()` | Stringa schema della disposizione, oppure `null`. Il form di `EntityCreate` / `EntityUpdate` legge `layout()` sul contesto, non questo metodo di `Screen`. |

`abilities()` riconosce le chiavi `list`, `create`, `update`, `delete`, `softDelete`, `show`. Il default, su `EntityController`, usa `permission()` per tutte. Per permessi diversi si sovrascrive `abilities()` sul controller. `store` usa l'abilità `create`. `list` usa l'abilità `list`.

### Metodi su `EntityController`

Non sono rotte a sé: i metodi sotto li espongono i controller sopra. `EntityController` non importa Yajra né `DatatablesAdapter` direttamente nel contratto pubblico dei metodi di pagina.

| Azione | Cosa fa |
| --- | --- |
| `table` | Autorizza `list`. Ritorna l'array della tabella. Le `EntityAction` passate come argomenti entrano nell'header, accanto a quelle dell'entity. |
| `rows` | Autorizza `list`. Se il motore non implementa `Chikara\Http\Lists\ServesRows`, risponde 404. Altrimenti imposta `Chikara\Http\Lists\Context` sulla richiesta e ritorna `rows()`. |
| `inlineRecord` | Autorizza `update`. Se il motore non implementa `Chikara\Http\Lists\EditsCells`, risponde 404. Altrimenti `saveCell()` sul modello trovato con `find()`. |

Creazione, modifica, scheda e cancellazione non stanno su `EntityController`. Il controller del verbo autorizza l'operazione e chiama la definizione: `buildForm()` e `persist()` su `EntityCreate` / `EntityUpdate`, `fields()` su `EntityShow`, `remove()` e `archive()` su `EntityDelete`. `archive()` risponde 404 se `isSoftDelete()` è falso. `remove()` chiama `forceDelete()` quando il modello lo ha, altrimenti `delete()`.

`alterQuery()` e `headerActions()` si sovrascrivono sul controller.

`find()` esegue `query()->where(chiavePrimaria, $id)->firstOrFail()`. Un record soft-deleted non viene trovato, perché la query Eloquent lo esclude.

`listingContext()` passa al motore il titolo plurale, `query()` e gli URL già filtrati dai permessi: rotte `create`, `show`, `edit`, `soft-delete` o `delete`, JSON `rows` e `inline`, con `__ID__` dove serve. Non passa colonne, filtri, classi o `responsivePriority`.

`EntityController::index()` chiama `page()` sull'adapter, con le azioni di `headerActions()` nel contesto. DataTables rende `chikara::entity.index`. `blank()` apre il link in una nuova scheda.

Il form della pagina scrive `return_index`, `return_stay` e `return_create` verso le rotte `index`, `edit` e `create`. Dopo `store` e `update` il redirect va all'URL scelto da `after`, se appartiene all'host della richiesta. `__ID__` diventa la chiave del record salvato. `delete` e `soft-delete` usano `return` se c'è, altrimenti la pagina precedente sullo stesso host.

La query della lista, con motore DataTables, arriva da `DatatablesAdapter::query()`, che delega a `EntityList::query()`: su una schermata con `index()` è la closure prodotta da `Index::query(Builder)`; su una tabella scritta a mano è il `query()` sovrascritto sull’adapter; con il solo `entity()` legacy è `listQuery` del blueprint. La query di scheda, crea, modifica e cancellazione è `query()` del controller. Sono percorsi distinti. Un vincolo che deve valere in entrambi i posti si scrive in entrambi, oppure si mette un global scope sul modello.

Dopo `store` e `update` il campo `after` del form decide il redirect:

| Valore di `after` | Destinazione |
| --- | --- |
| `stay` | Modifica del record salvato |
| `create` | Form di creazione |
| qualsiasi altro valore, compreso `index` | Lista |

Il flash di sessione `status` vale `chikara::chikara.saved` o, dopo una cancellazione, `chikara::chikara.deleted`. Il layout lo mostra in un alert.

Il bottone Elimina della lista punta a `softDelete` quando il modello usa `SoftDeletes` e l’operazione `softDelete` è consentita. Altrimenti, se `delete` è consentita, punta alla cancellazione definitiva. Se nessuna delle due è consentita, il bottone non c’è. Con il default di `abilities()` le due operazioni hanno lo stesso permesso, quindi su un modello con `SoftDeletes` il bottone è sempre il soft delete.

URL di scheda, modifica e cancellazione usano il segnaposto `__ID__`. Il JS lo sostituisce con la chiave della riga, già codificata.

## Tabella

La lista si costruisce come descritto in `packages/chikara/docs/tabella/`. Ogni capitolo dice cosa scrivere e cosa ottiene chi usa il pannello.

| Aspetto | File | Cosa ci si trova |
| --- | --- | --- |
| Colonne e azioni | [tabella/colonne.md](tabella/colonne.md) | `index()` o `columns()`/`query()`, opzioni colonna, `EntityAction`, default azioni. |
| Permessi | [tabella/permessi.md](tabella/permessi.md) | Schermata (`permission`, `abilities`), colonna, `see`, export dell'entity, matita, campo di form, menu, Form Request. |
| Filtri | [tabella/filtri.md](tabella/filtri.md) | `column(filter)` o `Index::filters()`, contenitore `options`, `logic`, `select`/`boolean` → `list`. |
| Render e locale | [tabella/render.md](tabella/render.md) | Testo e HTML della cella, date e numeri nella lingua dell’utente. |
| Ordinamento | [tabella/ordinamento.md](tabella/ordinamento.md) | `orderable`, ordine iniziale, `orderLogic` con la query e il verso del clic. |
| Export | [tabella/export.md](tabella/export.md) | `crud.export`, `:export`, `data-chikara-export`, colonne escluse, valore esportato. |
| Editing inline | [tabella/editing.md](tabella/editing.md) | Tipi, editor a classe, finestre, eventi, salvataggio. |

Il contratto lista sta in `Chikara\Http\Lists`: `Engine` (`page(Context)`), `ServesRows` (`rows(Request)`), `EditsCells` (`saveCell(Request, Model)`). L'astratto è `Chikara\Tables\Adapter`. Con `listing()` a `null`, `EntityController` apre la classe di `config('chikara.table')` (default `DatatablesAdapter`) e chiama `forIndex(Definition::getIndexDefinition())`. Il controller indice sovrascrive `tableAdapter()` per un'altra classe, anche una dell'applicazione che estende `Adapter`. `Chikara\Tables\StaticAdapter` dichiara `chikara::tables.static` e stampa tutte le righe, senza Ajax: `rows()` e `inline()` rispondono 404. La pagina è sempre `chikara::entity.index`: titolo, azioni e card non cambiano. Con `listing()` valorizzato, il controller risolve quella class-string con `app()` e non legge la config.

Il motore predefinito è `Chikara\DataTables\DatatablesAdapter`, che implementa le tre interfacce. `forIndex()` riceve l'`Index` dell'entità. `EntityList::fromIndex()` chiama `scheme(Listing)`, `order(Listing)`, `filters(Filters)` e `query(Builder)` sull’`Index`; l’ordine colonne sta in `order()`, non in `scheme()`. La matrice lista (`list`, filtri, `listQuery`) la produce `Chikara\IndexResource` a partire da quel contesto, non da `Entity::list`, `listFilters` e `listQuery`. Quei tre metodi restano su `Chikara\Entity` per `definition()`. Se l'adapter implementa ancora `entity()` e non ha un Index, vale `EntityList::from($entity)`. Una tabella scritta a mano estende `DatatablesAdapter` e implementa `columns()` e `query()`, e `listing()` punta a quella classe. `page()` rende `chikara::entity.index` e passa la classe dell’adapter; `rows()` è l’ajax; `saveCell()` è la modifica in cella (regole per tipo di editor incluse). Lo scaffolder non genera una DataTable: scrive `Index` e `definition()` sull'entità.

La vista lista usa `<x-chikara.table>` con la classe adapter, colonne, filtri, URL dati, righe, URL show/edit/destroy, editor inline e `:export` (boolean). Il componente include `adapter::view()`. Con `index()` o `entity()`, `createUrl` nel titolo è sostituito da `headerActions` HTML dall’adapter (`renderHeader()`).

## Form

`Chikara\Entities\Form` costruisce creazione e modifica quando la schermata usa `EntityCreate` / `EntityUpdate`. Il costruttore accetta, in ordine: `operation` (`FormOperation`), `action`, `method`, `attributes` (gli stessi `EntityBlueprintAttribute` di `scheme()`), `layout` (`?FormLayout` (`Chikara\Entities\FormLayout`), default `null`), `model` (`?Model`, default `null`), `returns` (`array`, default `[]`) e `view` (`string`, default `chikara::form`). `EntityCreate::buildForm()` passa `attributes` da `scheme()`.

`fields()` resta obbligatorio sull'interfaccia `Screen`. Le pagine create e edit non lo usano: disegnano gli attributi di `scheme()` dentro `chikara::entity.page`. La scheda non riusa il form di modifica: `EntityShow::fields()` crea `Chikara\Form\Field` disabilitati dagli attributi di `Show::scheme()` (in magazzini delega a `getCreateDefinition()->scheme()`) e il controller rende `chikara::entity.show`. `layout()` sul contesto `EntityCreate` / `EntityUpdate` dispone i nomi in crea e modifica. `formRequest()` resta dichiarato su `Screen`; `persist()` non lo legge.

Il form include la vista di `AttributeField::view()`: `chikara::form.fields.{tipo}`, con `{tipo}` uguale al nome passato a `field()`. Il file nel pacchetto è `form/fields/{tipo}.blade.php`. L’override Laravel è `resources/views/vendor/chikara/form/fields/{tipo}.blade.php` e sostituisce solo quel tipo. Un tipo nuovo è `field('nome')` più la blade `form/fields/nome.blade.php`; la vista può chiamare gli stessi metodi di `AttributeField` delle viste incluse. `field('stars')` senza classe dedicata risolve `chikara::form.fields.stars`. Se il file non c’è, la pagina fallisce per vista mancante. `AttributeField` non classifica i tipi: non esistono `CHOICE_TYPES`, `RELATION_TYPES`, `isChoice()`, `isRelation()`, `guardConfiguration()` né `options()`. Il type è solo il nome della blade; le sei voci sotto sono file Blade del pacchetto, non classi di comportamento nel PHP.

| Tipo campo | Vista | Controllo |
| --- | --- | --- |
| `boolean` | `form/fields/boolean` | Switch Bootstrap (`form-check form-switch`). Un input nascosto vale `0`, la checkbox vale `1`; non è un campo `check` a scelta multipla. |
| `date` | `form/fields/date` | Testo con `data-chikara-picker="date"`. |
| `datetime` | `form/fields/datetime` | Testo con `data-chikara-picker="datetime"`. |
| `money` | `form/fields/money` | Testo con `inputmode="decimal"`. |
| `text` | `form/fields/text` | Input di testo. `field('email')`, `field('password')` o `field('number')` mettono quel valore nel `type`. |
| `textarea` | `form/fields/textarea` | Area di testo. `setting('rows', 3)` fissa le righe; senza quella chiave sono 3. Il testo sta nel corpo del tag. |
| `select` | `form/fields/select` | Tendina su lista fissa da `setting('choices')`. |
| `search` | `form/fields/search` | Stessa tendina con Select2 sulle option già nel markup (`data-chikara-search`, senza URL Ajax). |
| `check` | `form/fields/check` | Scelta in chiaro (radio o checkbox) su `setting('choices')`. |
| `relation_select` | `form/fields/relation_select` | Tendina sui record del modello di `belongsTo()`. |
| `relation_search` | `form/fields/relation_search` | Tendina con Select2 e ricerca Ajax sul modello collegato (`data-chikara-search-url` da `settings['url']`). |
| `relation_check` | `form/fields/relation_check` | Scelta in chiaro sui record del modello collegato. |

Un `boolean()` dello schema è `boolean`. Un `date()` è `date`. Un `dateTime()` è `datetime`. Un `decimal()` è `money`. Una stringa è `text`. Un `foreignId` con `belongsTo()` e modello registrato ha default `relation_select`; un `foreignId` senza modello resta `text`. Gli altri tipi di colonna non diventano scelta da soli: in `Create::scheme()` e `Update::scheme()` si imposta il tipo con `$scheme->attribute('colonna')->field('select')` (o `search`, `check`, `relation_*`, ecc.). Lo schema della tabella non sceglie il controllo. `field()` senza argomento materializza il default della colonna; `field('select')` o un altro tipo sostituisce il `AttributeField` e azzera `settings`.

**Metodi comuni di `AttributeField`.** Rispondono qualunque sia il `type`; l’eccezione scatta solo quando il metodo è chiamato (render o regole). `allowsEmpty()`, `allowEmpty()`, `required()`: invariati; senza override il vuoto è ammesso se l’attributo è `nullable` o ha un default. `multiple(): bool` da `setting('multiple')`; assente = `false`; valore non booleano → eccezione che nomina il campo. `inputName(): string`: nome colonna, con `[]` se `multiple()`. `columns(): int` da `setting('cols')`; assente = `1`; chiave presente con valore che non è intero `>= 1` → eccezione alla chiamata; nessun controllo sul nome del tipo (una tendina che non invoca `columns()` ignora `cols`). `choices(): array`: mappa `setting('choices')`; mancanza, mappa vuota, lista senza chiavi o etichetta non stringa → eccezioni «Le scelte di [nome] …»; `rules()` non invoca `choices()` se la chiave `choices` manca in `settings`. `relations(): array`: voci `{value, label}` dal modello di `belongsTo()`, ordine sulla colonna etichetta, `setting('query')` se è una chiusura sul `Builder`; senza modello, o `query`/`text` non chiusure → eccezione alla chiamata. `relationLabel(mixed $id): string`: etichetta della riga o stringa vuota se l’id non c’è (sostituisce `relationText`). `relationMatches(string $term): array`: senza modello eccezione; nessun controllo sul nome del tipo. `relationUrl(): string`: URL di ricerca da `setting('url')`; se la vista lo chiede senza modello o senza url → eccezione; la vista `search` non lo chiama. `selected(mixed $value): list<string>`: chiavi già scelte da scalare o array (sostituisce `selectedKeys`). Restano `caption()`, `hint()`, `prefix()`, `suffix()`, `setting()`, `settings()`, `attr()`, `attrs()`, `html()`, `showsRequired()`; il contratto di `html()`, `attr()`, `attrs()` e `compiledAttributes()` è invariato (fusione default vista e `attr()` del dev: `class` accodata, `null` toglie, `true` attributo booleano, `name`/`id`/`value`/`type`/`checked` riservati).

**Quale vista chiama cosa.** `select.blade.php`: `choices()`, `allowsEmpty()`, `selected()`, `inputName()`, `html()`; non `relations()` né `relationUrl()`. `relation_select.blade.php`: `relations()` al posto di `choices()`; orfano con `relationLabel()`. `check.blade.php`: `choices()`, `columns()`, `multiple()` (radio se `false`, checkbox se `true`), griglia `--chikara-cols`; nessun attributo HTML `required` su ogni checkbox. `relation_check.blade.php`: come `check`, con `relations()` e orfano da `relationLabel()`. `search.blade.php`: `choices()` nelle option, `data-chikara-search` senza url; non `relationUrl()`. `relation_search.blade.php`: `data-chikara-search-url` da `relationUrl()`; option solo per i valori correnti con `relationLabel()`; non `relations()` (non carica tutta la tabella). Un valore già salvato che non è nella lista resta in pagina, selezionato. La vista a lista fissa usa la chiave come etichetta per l’orfano; la vista relazione chiede `relationLabel()`. `AttributeField` non decide l’etichetta orfana in base al type.

**Impostazioni.** `setting('choices', [valore => etichetta])` per le viste che chiamano `choices()`; etichette in pagina escapate. `setting('query', …)` filtra il `Builder` in `relations()` e `relationMatches()`; `setting('label', 'colonna')` è la colonna cercata e mostrata; senza chiave vale `$label` della definizione registrata per il modello. Un modello senza definizione e senza `label` solleva un’eccezione che nomina il campo. `setting('text', …)` è una chiusura sul modello per il testo mostrato (anche Ajax); la ricerca SQL resta sulla colonna etichetta. `EntityContext::withRelationUrls()` imposta `setting('url', route('chikara.relations', ['screen' => slug, 'column' => nome]))` su ogni attributo con `relatedModel` stringa, senza guardare il type; solo le viste che chiamano `relationUrl()` la consumano. La rotta è una sola, registrata dal pacchetto: `GET {prefix}/relations/{screen}/{column}`.

**`multiple`.** `setting('multiple', true)`; assente o `false` = singolo. Valore non booleano: eccezione alla chiamata di `multiple()`. `select` / `relation_select` multiplo: `<select multiple>`, `inputName()` con `[]`. `search` / `relation_search` multiplo: stesso select multiplo e Select2 a tag. `check` / `relation_check` senza `multiple`: `radio`, stesso `name`, un valore. Con `multiple`: `checkbox`, `inputName()` con `[]`, nessun input nascosto a `0`. In costruzione regole (`rules()` / `itemRules()`), con `multiple()` true: regola `array`; se il vuoto non è ammesso, `required` e `min:1`; vincoli su `colonna.*` da `itemRules()`. `multiple()` true su colonna `foreignId`: «Il foreignId [nome] tiene un solo id.» `multiple()` true su colonna che non è `json` (e non è il caso `foreignId` sopra): «Il campo [nome] multiplo vuole una colonna json.»

**Validazione** in `EntityBlueprintAttribute::rules()` e `itemRules()`, senza leggere il type del campo. Chiave `choices` presente in `settings`: `Rule::in` sulle chiavi (la mappa la valida `choices()` quando le regole la invocano). `relatedModel` è una stringa: `exists` sul modello; non dipende dal fatto che il type si chiami `relation_select` — un `field('text')` su colonna con modello riceve `exists` perché c’è il modello. Ci sono sia `choices` sia `relatedModel`: entrambe le regole. Con `multiple()` true, `in` o `exists` sta su `colonna.*`. Presenza: se `emptyIsOverridden()`, `nullable` oppure `required` secondo `allowsEmpty()`; altrimenti `nullable` se l’attributo è nullable, `required` se non è nullable e non ha default. `exists` e `Rule::in` non cambiano per l’override di presenza.

**`allowEmpty` e `required`.** `allowEmpty()` / `allowEmpty(true)`: vuoto ammesso. `allowEmpty(false)`: vuoto vietato. `required()` / `required(true)`: vuoto vietato. `required(false)`: vuoto ammesso. Senza chiamata, il vuoto è ammesso se l’attributo è `nullable` o ha un default. Voce bianca in tendina e ricerca solo se il vuoto è ammesso e non è `multiple` (`select` mostra la traduzione «Scegli»; `search` option vuota). Sui radio nessuna voce obbligatoria in HTML e nessuna opzione «nessuno». Sulle checkbox zero selezioni = vuoto. Asterisco (`data-chikara-required`) e attributo HTML `required` sulla tendina/ricerca seguono il divieto di vuoto; `attr('required')` sovrascrive solo l’attributo HTML.

**`cols`.** `setting('cols', n)`; solo le viste `check` e `relation_check` chiamano `columns()`. Intero `>= 1`, default `1` se la chiave manca; valore non valido con chiave presente → eccezione alla chiamata. Contenitore `chikara-choices` con `--chikara-cols: n`; sotto `md` una voce per riga, da `md` griglia `repeat(n, minmax(0, 1fr))` in `chikara.css`.

**Select2.** Solo `select[data-chikara-search]` in `chikara.js`. `relation_search`: Ajax su `data-chikara-search-url`, `allowClear` se il vuoto è ammesso, `minimumInputLength` `0` sull’endpoint. `search` semplice: option già nel select, `data-chikara-search` senza URL, `minimumInputLength` non impostato dal bundle, `allowClear` se il vuoto è ammesso. `multiple` è l’attributo `multiple` del select. La rotta `chikara.relations` risolve lo slug su una classe `Screen` in `app/Entities` e restituisce la colonna se il nome coincide e `relatedModel` è una stringa negli scheme Create e Update; non confronta il type con `relation_search`. Slug sconosciuto o colonna che non è una relazione: 404. Senza permesso di creazione o modifica su quella schermata: 403. `relationMatches()` sul campo trovato.

`Chikara\Entities\AttributeField` espone `public array $settings` (default `[]`). `setting(string $key, mixed $value): self` imposta una chiave; una chiave vuota solleva `InvalidArgumentException`. `settings(array $settings): self` sostituisce l’intero array. Sul campo non esistono `option()` né `options()`. Cambiare tipo con `field('…')` crea un nuovo `AttributeField` con `settings` vuoto.

Per gli attributi HTML del controllo entity, `attr(string $name, mixed $value = true): self` e `attrs(array $attributes): self` sostituiscono l’intero sacchetto come `settings()` rispetto a `setting()`, poi ogni coppia passa da `attr()`. Una stringa aggiunge o sostituisce il valore; un intero o un decimale diventa stringa; un array o un oggetto solleva `InvalidArgumentException`. `true`, o la chiamata senza secondo argomento, è un attributo booleano (si stampa solo il nome). `null` o `false` tolgono l’attributo, anche se la vista lo mette di default. Nome vuoto o nome che non rispetta `^[A-Za-z_:][A-Za-z0-9_.:-]*$` solleva `InvalidArgumentException`. Il confronto sui nomi riservati e sui booleani è case-sensitive (`NAME` non è bloccato). Su `name`, `id`, `value`, `type` o `checked`, `attr()` solleva sempre `InvalidArgumentException`: sono il contratto con salvataggio, etichetta, `old()` e tipo del campo (il tipo si cambia con `field('email')`, non con `attr`). Per `required`, `disabled`, `readonly`, `multiple`, `hidden`, `autofocus`, `checked` e `selected` si accetta solo `true`, `false` o `null`; una stringa solleva `InvalidArgumentException`. `class` si accoda alle classi della vista (`form-control`, `form-select`, `form-check-input`, `is-invalid`) senza duplicare i token; `attr('class', null)` toglie solo le classi aggiunte dal chiamante. `attr('group_class', …)` e `attr('label_class', …)` non finiscono sul controllo: la prima si accoda a `input-group has-validation` solo quando prefix o suffix creano il gruppo, la seconda a `form-label` oppure, sullo switch, a `form-check-label`. Sulle scelte in chiaro la classe sta sul titolo, non sulle singole voci. Accettano una stringa; `null`, `false` o stringa vuota le tolgono; un altro tipo solleva `InvalidArgumentException`. Le viste dei campi (text, password, email, number, money, date, datetime, boolean, select, search, check, file) passano i default a `html(array $defaults): Illuminate\Support\HtmlString` e stampano il risultato: `type`, `name`, `id`, `value`, `class` con `is-invalid`, `required` da `! nullable && ! hasDefault` se non sovrascritto, più gli attributi propri (`data-chikara-picker`, `data-chikara-search`, `data-chikara-search-url` da `relationUrl()` nella vista `relation_search`, `autocomplete`, `role`, `checked` sul boolean). Chiave assente nel sacchetto lascia il default; chiave `null` lo toglie; `class` si concatena. Valori escapati con `e()`; booleano `true` stampa solo il nome. `showsRequired(array $defaults): bool` segue il `required` risolto per l’asterisco `data-chikara-required`.

Un attributo non nullable e senza default è obbligatorio in HTML salvo override: `showsRequired()` e il `required` stampato seguono `html()`; `attr('required', false)` toglie asterisco e attributo, le regole server di `scheme()` restano. Lo switch non ha né asterisco né `required`: il nascosto `value=0` resta fisso fuori dal sacchetto, la checkbox visibile usa `html()`. `hint()` sta sotto il controllo, classe `form-text`. `null` non stampa nulla. `prefix()` e `suffix()` accettano testo o `Htmlable`; la vista lo stampa come HTML, senza escape. `null` o stringa vuota toglie l’addon. Un valore che non è testo solleva eccezione quando la vista chiama `prefixMarkup()` o `suffixMarkup()`. Il gruppo Bootstrap (`input-group`) sta sulle viste a controllo singolo; `has-validation` c’è solo se il campo ha un errore, così il lato del controllo che tocca prefix o suffix resta squadrato. Le viste sono: `text`, `email`, `password`, `number`, `money`, `date`, `datetime`, `textarea`, `file`, `select`, `search`, `relation_select`, `relation_search`. `boolean`, `check` e `relation_check` non lo stampano.

`Chikara\Form\Field` resta per la scheda. `can()` nasconde un figlio del repeatable in scheda: `null` o stringa vuota lo lascia visibile, altrimenti serve `$user->can($ability)`. Il form di crea e modifica non passa da quella lista: `persist()` valida gli attributi `manageable` di `scheme()`.

Il layout riguarda solo la disposizione in crea e modifica. `EntityContext::layout()` è opzionale e ritorna `?FormLayout` (`Chikara\Entities\FormLayout`); il default sul contesto è `null`. `Form::$layout` ha lo stesso tipo. `chikara::entity.page` include la vista del form (`chikara::form`), che renderizza l’albero da `Chikara\Entities\Form::tree()`. I campi disposti sono gli attributi passati a `buildForm()`.

Il layout non è più una stringa con newline, `;`, `&` e `,`: si costruisce con metodi statici di `FormLayout`, ciascuno con argomenti variadici `string|array|self` e ritorno `self`. Un nodo è un argomento valido di `build`, `tab`, `col`, `row` e `section`; l’annidamento non ha tetto.

- `FormLayout::build(string|array|self ...$children): self` — radice. Usata da `app/Entities/Product/Create.php`, `Update.php` e da `app/Entities/Supplier/Create.php`, `Update.php`. Con `layout()` a `null`, `Form` costruisce lo stesso `build` impilando i nomi degli attributi nell’ordine di `scheme()`; il form ha classe `col-lg-7`. Con un `FormLayout` esplicito il form non usa `col-lg-7` e occupa la larghezza del contenuto.
- `FormLayout::tabs(self ...$tabs): self` — accetta solo nodi `tab`; un `html`, un `alert` o qualsiasi altro argomento solleva `InvalidArgumentException` con «tabs riceve solo schede.». Due chiamate `tabs` nello stesso contenitore verticale sono due barre distinte.
- `FormLayout::tab(string $name, string|array|self ...$children): self` — titolo della linguetta; vuoto solleva `InvalidArgumentException`. Più `tab` consecutivi in un contenitore verticale senza `tabs` formano una sola barra. Un `tab` isolato è comunque una scheda con la sua linguetta.
- `FormLayout::col(string|array|self ...$children): self` — impila i figli con le regole del contenitore verticale.
- `FormLayout::row(string|array|self ...$children): self` — ogni argomento è una colonna: una stringa è la colonna di quel campo; un array è la colonna con quei campi affiancati; un nodo è la colonna. Le colonne si dividono la larghezza (`col-12 col-lg`); sotto `lg` tornano in pila.
- `FormLayout::section(string $name, string|array|self ...$children): self` — titolo; vuoto solleva `InvalidArgumentException`. In pagina è un `h2` con classe `h5` e subito sotto un `<hr>`; i figli stanno sotto.
- `FormLayout::html(string|HtmlString|Closure $content): self` — markup del dev, stampato grezzo in pagina (`{!! … !!}`). Il contenuto è HTML fidato scritto nello scheme, non escapato. Stringa vuota o solo spazi: `InvalidArgumentException` con «Il contenuto «…» non è ammesso.» (il valore rifiutato compare tra « »). Una `Closure` non viene invocata in `placed()`: al render `markup()` la chiama con il model del form (`?Model`, `null` in creazione); il ritorno deve essere `string` o `HtmlString`, altrimenti «Il contenuto deve essere una stringa o un HtmlString, ricevuto …». Dopo l’invocazione vale lo stesso controllo sul vuoto. Default: nessuno (il contenuto è obbligatorio).
- `FormLayout::alert(string $type, string|HtmlString|Closure $content): self` — prima il tipo, poi il contenuto. Tipi ammessi: `info`, `warning`, `danger`, `success`. Il contenuto segue le stesse regole di `html()` (fidato, grezzo, stessa `Closure` e stesse eccezioni sul vuoto e sul tipo di ritorno). Tipo sconosciuto o tipo vuoto: «Il tipo di avviso «…» non è ammesso.». In pagina è un `div` con classi Bootstrap `alert alert-{tipo} mb-3` e `role="alert"`.

Un nodo `html` o `alert` non è un campo: resta dove lo hai scritto nell’albero, non ha `name` e non partecipa al POST. È ammesso dentro `build`, `tab`, `section`, `col` e `row` (in una `row` occupa una colonna come un campo). Non è ammesso come argomento diretto di `tabs()`. Nel `build` (o in un altro contenitore verticale), un `html` o un `alert` tra due `tab` spezza la barra delle schede in due barre distinte, come qualsiasi altro figlio che non è `tab`.

In un contenitore verticale (`build`, `tab`, `col`, `section`) i nomi sono quelli dell’attributo, case-sensitive, non le etichette; gli spazi intorno a una stringa vengono tagliati. Una stringa è un campo a tutta larghezza, a capo. Un array è una riga di campi affiancati: solo stringhe, in lista. Array vuoto, chiave stringa o elemento non stringa solleva `InvalidArgumentException`. Un nodo (`col`, `row`, `section`, `tab`, `html`, `alert`, …) è annidato.

`tree()` applica il layout agli attributi di `scheme()`. Un nome sconosciuto o ripetuto non lascia un buco: vale la prima occorrenza. Gli attributi di `scheme()` non citati finiscono in fondo al `build`, uno per riga a tutta larghezza, nell’ordine degli attributi. Nodi che dopo il filtro non contengono campi si tolgono; `html` e `alert` non sono campi e non spariscono per quella regola. Le colonne rimaste di una `row` si dividono lo spazio in parti uguali.

Sotto `lg` le colonne di una `row` vanno in pila; da `lg` in su restano affiancate. La scheda `show` non usa questo layout: resta l’elenco etichetta/valore. Salvataggio, menu `after` e Annulla restano sotto la griglia, invariati.

Esempio generico equivalente a tre righe con colonne, campi in linea e impilati:

```php
return FormLayout::build(
    FormLayout::row('campoA', 'campoB', FormLayout::col(['campoC', 'campoD'], 'campoE')),
    FormLayout::row('campoF', 'campoG'),
    'campoH',
);
```

In un layout di progetto `notes` omesso finisce in coda a tutta larghezza:

```php
return FormLayout::build(
    FormLayout::row('code', 'title', FormLayout::col(['quantity', 'amount'], 'starts_on')),
    FormLayout::row('user_id', 'published_at'),
    FormLayout::row(['active', 'status']),
);
```

Avvisi e markup statico nel layout (prima il tipo nell’`alert`):

```php
FormLayout::alert('warning', 'Un kit non movimenta il magazzino da solo.');
FormLayout::alert('info', '<strong>Attenzione</strong>, controlla i codici.');
FormLayout::html('<p class="text-muted mb-3">I codici a barre sono facoltativi.</p>');
```

`persist()` valida con le regole degli attributi `manageable` di `scheme()` e salva con `fill()`. Un attributo non `manageable` non entra nelle regole. `formRequest()` sulla schermata non partecipa a questo salvataggio.

Un vincolo in più si aggiunge sull'attributo con `validate()`. Le regole del tipo (obbligatorietà, stringa, lunghezza) restano quelle dell'attributo. Il nome fornitore è il caso minimo:

```php
$scheme->string('supplier_name')->label('Nome Fornitore')->validate('min:5');
```

Il form, per ogni attributo, rende la vista di `inputType()`. Il valore è `old($name, $model?->{$name})`. Login, password e account chiamano `<x-form.input>`: accetta `name`, `label`, `type` (`text`), `value`, `required` e gli attributi Blade extra, che finiscono sull’`<input>`. Il tipo `password` non ristampa il valore. L’errore di validazione usa `@error` e la classe `is-invalid`.

`form/fields/date` formatta un `DateTimeInterface` come `Y-m-d`; una stringa usa i primi 10 caratteri. `autocomplete` è `off`. All’avvio, `chikara.js` aggancia Flatpickr (`altInput: true`): il testo visibile segue la lingua di `document.documentElement.lang` (formato di `calendarAltFormat`); il valore inviato resta `Y-m-d`. Con `altInput`, `name` resta sull’input originale; `id` e `required` passano sull’input visibile perché il browser non valida un campo nascosto. `form/fields/datetime` usa `data-chikara-picker="datetime"`: un `DateTimeInterface` diventa `Y-m-d\TH:i`, una stringa con data e ora usa i primi 16 caratteri con la `T` al posto dello spazio. La stessa logica di lingua e di `altInput` vale per l’ora.

`form/fields/money` non arrotonda e non aggiunge un simbolo: stampa il valore del modello o di `old()`.

`form/fields/boolean` è uno switch Bootstrap (`div.mb-3`, `form-check form-switch`). Se acceso, il POST porta `1`; se spento, solo il nascosto e quindi `0`. Lo stato iniziale segue `Field::isOn()` (`true`, `1`, `'1'`, `'on'`, `'true'`). L’errore di validazione usa la stessa chiave degli altri campi.

All’invio il form resta sulla pagina finché i controlli HTML visibili non sono validi: attributo `required` e i vincoli del `type` dell’input (`email`, `number`). Un listener su `submit`, se `checkValidity()` è falso, chiama `preventDefault()` e `reportValidity()`. Il `<form>` non ha `novalidate`. Regole di `scheme()` come `max`, `exists`, `in` e `boolean` si applicano solo sul server dopo l’invio. Data e datetime sono input di testo con Flatpickr: il formato lo controlla il picker, non il `type` HTML.

Il salvataggio è un pulsante con menu. Il pulsante invia `after` con l’ultima azione scelta. Scegliere una voce del menu chiama `requestSubmit` sul pulsante submit principale, quindi passa dallo stesso controllo HTML5. Il menu elenca le tre azioni: sceglierne una la esegue e la ricorda nel browser, chiave `chikara-save-after`. La stessa scelta torna su ogni form di risorsa, in creazione e in modifica. Senza una scelta precedente il pulsante è «Salva e torna».

| Voce | `after` |
| --- | --- |
| Salva e torna | `index` |
| Salva e continua | `stay` |
| Salva e nuovo | `create` |

Annulla torna alla lista. L’unico componente form registrato è `form.input`, per login, password e account. Il form dell’entità include le viste `form/fields`.

La scheda stampa `label` e il valore per ogni campo visibile, senza schema di disposizione. Un booleano stampa `chikara::chikara.yes` o `chikara::chikara.no` (nelle linghe del pacchetto, per esempio Sì/No o Yes/No). `null` e stringa vuota restano vuoti; i valori non «accesi» (tra cui `0` e `false`) stampano il no; `true`, `1`, `'1'`, `'on'` e `'true'` stampano il sì. I campi scelta (`select`, `search`, `check` e i `relation_*`) stampano il valore salvato (chiave scalare, id o, se multiplo, la serializzazione grezza della colonna `json`), senza risolvere etichette da `choices` o dal modello collegato. Una data stampa `Y-m-d` quando il valore è un `DateTimeInterface` o una stringa che inizia con quella forma; un altro `DateTimeInterface` stampa `Y-m-d H:i:s`. Una riga ripetibile stampa, per ogni riga che è un array, etichetta e valore dei figli visibili. Gli altri tipi stampano il valore. Se l’update è consentito, mostra il link Modifica.

## Menu

Topbar e sidebar hanno ciascuna il proprio elenco. Una voce registrata in uno non compare nell’altro e non può essere spostata: la stessa istanza, o un suo figlio, passato all’altro menu solleva `InvalidArgumentException`. `Chikara::flush()` scioglie il legame. Il provider di Chikara lo chiama in `register()`, quindi le registrazioni stanno nel `boot` dell’applicazione.

`Chikara::topbar()` riempie la barra in alto. `Chikara::sidebar()` riempie la colonna a sinistra. `Chikara::menu()` è la topbar: il codice già scritto, e il blocco scritto da `chikara:entity`, continuano a usare quel metodo. `topbarItems()` e `menuItems()` ritornano la topbar. `sidebarItems()` ritorna la sidebar. Registrare due volte la stessa istanza nello stesso menu non la duplica.

`config('chikara.topbar')` e `config('chikara.sidebar')` decidono se la barra si disegna. Manca la chiave, oppure vale `null`: la barra c’è. `false` la nasconde e lascia le voci dov’erano. Spegnere entrambe lascia il contenuto e una striscia con tema, account e uscita. Il login, da ospite, non mostra né l’una né l’altra.

```php
Chikara::topbar(
    MenuItem::make('Magazzini')
        ->icon('building-warehouse')
        ->can('manage_warehouses')
        ->children(
            MenuItem::make('Elenco', fn () => route('chikara.warehouses.index'))->icon('list'),
            MenuItem::make('Aggiungi', fn () => route('chikara.warehouses.create'))->icon('plus'),
        ),
);

Chikara::sidebar(
    MenuItem::make('Pannello', fn () => route('dashboard'))->icon('layout-dashboard'),
);
```

`MenuItem::make($label, $url)`. `$url` è una stringa, una closure, o `null`. La closure viene chiamata al momento del render.

`icon($name)` è facoltativo. `$name` è il nome di un’icona Tabler, per esempio `building-warehouse`. Vanno bene anche `ti-building-warehouse` e `ti ti-building-warehouse`. Il pacchetto toglie il prefisso e tiene lettere, numeri e trattini. Un nome vuoto o con altri caratteri solleva `InvalidArgumentException`. In pagina l’icona è `<i class="ti ti-{nome}">`. Il font è `@tabler/icons-webfont`, dipendenza di `packages/chikara/package.json`, importato da `chikara.css`. Il progetto non lo ridichiara.

`can($ability)` usa la stessa regola dei campi: assenza di permesso vuol dire visibile, permesso inesistente vuol dire nascosto.

Una voce senza figli è visibile se il permesso passa e l’URL non è `null`. Una voce con figli è visibile se il suo permesso passa e almeno un figlio è visibile. Il permesso del padre non si copia sui figli: un figlio senza `can()` è visibile a chiunque superi il padre. Un figlio con `can()` proprio sparisce per chi non ha quel permesso, e se spariscono tutti i figli sparisce anche il padre. Il figlio prende il menu del padre quando il padre viene registrato, o quando `children()` è chiamato su un padre già registrato.

Le barre si vedono solo con un utente autenticato. Nella topbar una voce con figli è un dropdown; le altre sono link. Nella sidebar una voce con figli è un gruppo apribile; le altre sono link. L’icona, se c’è, sta prima dell’etichetta. Senza icona la sidebar mostra la prima lettera. La voce il cui path coincide con la richiesta ha la classe `active` e `aria-current="page"`. Il gruppo che contiene quella voce parte aperto.

Con topbar e sidebar insieme, il nome e il logo occupano la cella a sinistra della riga in alto, larga quanto la sidebar. Il menu della topbar parte dal bordo del contenuto. Se la sidebar è spenta, nome e logo tornano nella topbar. Se la topbar è spenta, stanno in cima alla sidebar.

Da `lg` in su la sidebar è una colonna di 16rem. Il bottone in cima la comprime a 4.25rem con una transizione sulla larghezza: restano le icone, e la cella del logo si restringe con lei. La scelta resta in `localStorage` con chiave `chikara-sidebar-collapsed`. Compressa, il mouse o il focus su un’icona apre un riquadro con l’etichetta e, se la voce ha figli, il sottomenu. Sotto `lg` la compressione non si applica: la sidebar è un offcanvas e un bottone nella topbar la apre. Tema, account e uscita stanno nella topbar. Se la topbar è spenta e la sidebar è accesa, stanno in fondo alla sidebar.

## Lista nel browser

`chikara::entity.index` non ha un form di filtri sopra la tabella. Dentro la card c’è `<x-chikara.table>`, che include la vista dell’adapter. Per DataTables è `packages/chikara/resources/views/tables/datatables.blade.php`: gli attributi `data-chikara-*` stanno su quella tabella e DataTables si inizializza su `[data-chikara-table]`.

Opzioni fisse:

| Opzione | Valore |
| --- | --- |
| `serverSide` | `true` |
| `processing` | `true` |
| `stateSave` | `true` |
| `stateDuration` | `0`, lo stato resta finché non si azzera |
| `searchDelay` | `400` |
| `scrollX` | `true`, salvo la lista con `useResponsive()` |
| `pageLength` | `25` |
| `lengthMenu` | `10`, `25`, `50`, `100` |
| `ajax` | URL `rows` dell'entity (`chikara.{slug}.rows`) |

Il layout è `topStart: pageLength` e poi `buttons`, `topEnd: search`, `bottomStart: info`, `bottomEnd: paging`. `pageLength` è il menu «Mostra _MENU_ elementi»: la scelta resta nello stato salvato della tabella.

Senza altre chiamate la lista è classica: si cambia pagina con i bottoni e le colonne scorrono in orizzontale. Se la vista `chikara::entity.index` riceve `scroll` a `true`, il componente tabella mette `data-chikara-scroll="1"`. I prodotti lo aggiungono in `ProductIndexController::index()`. Allora il corpo scorre, `scrollY` parte da `40vh` e poi occupa lo spazio rimasto nella finestra (almeno 240px), `scrollCollapse` è attivo e i bottoni di pagina non compaiono. La paginazione resta accesa, perché Scroller la usa per chiedere le righe al server. Al ricarico la barra torna sulla riga salvata e quel blocco viene ridisegnato sull’altezza definitiva del corpo.

Lo stesso array può portare `compact` a `true` (`data-chikara-compact="1"`, classi `table-sm` e `chikara-compact`). Il padding delle celle si riduce e il filtro non impone più i 10rem di larghezza minima: la colonna segue titolo, filtro e valore. Con `compact` a `false`, il filtro resta largo almeno 10rem.

Con `responsive` a `true` (`data-chikara-responsive="1"`), le colonne che non entrano nella finestra si chiudono: resta il controllo per riaprirle nella riga figlia, e il filtro resta sotto l’intestazione delle colonne ancora visibili. `scrollX` in quel caso è spento. Se la stessa lista chiede anche lo scorrimento, vale il responsive e lo scorrimento resta spento.

Lo stato salvato scrive `data.chikara = 6` e, se ci sono filtri, `data.chikaraFilters`. Al caricamento lo stato si tiene solo se quel valore è `6` e il numero di colonne salvate coincide con quelle della pagina. Uno stato di una versione precedente della tabella viene scartato.

Copia, CSV, Excel e Stampa compaiono solo con `data-chikara-export="1"` (da `:export` sul componente). Dettagli e permesso `crud.export` sono in [tabella/export.md](tabella/export.md). Colonne resta, salvo `data-chikara-colvis="0"` (`:colvis="false"` sul componente). Azzera filtri compare se `data-chikara-filters` non è vuoto: svuota confronti e tendine e ridisegna, senza toccare la ricerca globale né l’ordinamento. Con filtri attivi il bottone aggiunge il numero in un badge primario. La pagina può passare `filters` vuoto o senza alcune colonne: spariscono quei controlli, e con l’elenco vuoto sparisce anche Azzera filtri. Il JSON su `{slug}/rows` continua ad applicare un filtro se la richiesta lo porta.

Lista con **`index()`** (o legacy `entity()`): la colonna Azioni e i pulsanti con icone Tabler arrivano dal server se `actions()` sull’`Entity` collegata o il default CRUD producono azioni visibili; con il solo `index()` resta il default CRUD. Il layout è `ActionGroup` salvo `actionGroup()` su `Entity`. Vedi [tabella/colonne.md](tabella/colonne.md).

Lista **scritta a mano**: se la tabella non ha già una colonna con classe `chikara-actions` e almeno uno tra `data-chikara-show`, `data-chikara-edit` e `data-chikara-destroy` è impostato, il JS aggiunge in coda la colonna Azioni con etichette testuali. `data` è `id`, non è ordinabile né ricercabile, classi `text-end text-nowrap chikara-actions chikara-no-export chikara-no-print`. L’ordine è Scheda, Modifica, Elimina. Elimina è un form `POST` con `_token`, `_method=DELETE` e `data-chikara-delete`. Il confirm usa `data-chikara-confirm` (`chikara::chikara.delete_confirm`).

Le etichette di DataTables sono italiane quando `document.documentElement.lang` inizia con `it`. Altrimenti sono quelle inglesi. Date, numeri e nomi del calendario seguono la locale dell’utente, anche quando le etichette restano in inglese: vedi [tabella/render.md](tabella/render.md).

## Login, account, errori, lingua

Login: email e password obbligatorie. Remember è il checkbox `remember`. Credenziali sbagliate: errore sul campo email con `chikara::chikara.auth.failed`.

Reset password: i metodi di Laravel `Password::sendResetLink` e `Password::reset`. Il messaggio di stato è la traduzione Laravel della costante ritornata dal broker. La password nuova usa `Password::defaults()` e la conferma.

Account: nome obbligatorio, email obbligatoria unica sulla tabella `users` ignorando l’utente corrente, password opzionale con conferma e `Password::defaults()`. La password vuota non viene riscritta. Il cast `hashed` del modello `User` hasha il valore assegnato.

Pagine 403, 404 e 419 del pannello: `Chikara\Exceptions\Renderer` le disegna con le view del pacchetto solo se il path è il prefisso del pannello e la richiesta non si aspetta JSON. Una `TokenMismatchException` diventa 419. Una `AuthorizationException` diventa 403. Le altre eccezioni HTTP usano il loro status, e il renderer interviene solo per 403, 404 e 419. Fuori dal prefisso, e per le richieste JSON, la risposta resta quella di Laravel.

Le stringhe del pannello stanno in `packages/chikara/lang/it/chikara.php` e `lang/en/chikara.php`, gruppo `chikara::chikara`. Il codice le legge con `__('chikara::chikara.chiave')`.

## Comando `chikara:entity`

Crea una risorsa a partire da una tabella già migrata. Non accetta argomenti: le domande arrivano una dopo l’altra.

| Domanda | Risposta |
| --- | --- |
| `Tabella` | Elenco numerato delle tabelle del database, su tre colonne. Si risponde con il numero o con il nome. |
| `Nome dell'entity` | Etichetta singolare, per esempio `Prova campi`. Diventa la classe `ProvaCampi`. |
| `Slug` | Segmento URL, minuscolo con trattini, per esempio `field-samples`. `login`, `password` e `account` sono riservati. Il titolo plurale del menu è lo slug reso leggibile: `Field Samples`. |
| `Serve la lista?` | Sì crea `Index`, le rotte `index` e `rows`, e la voce Elenco verso `chikara.{slug}.index`. |
| `Cosa serve del CRUD?` | Scelta multipla: Scheda, Crea, Modifica, Cancella. Spazio seleziona, invio conferma. Invio senza scelte non crea il CRUD. |

Se la lista è no e non si sceglie nessuna operazione, il comando non scrive nulla. Se si sceglie almeno un’operazione e la lista è no, la lista viene creata lo stesso: scheda, form e cancellazione tornano all’elenco.

Scheda aggiunge `{Classe}ShowController` e la rotta `GET {slug}/show/{id}`. Crea aggiunge `{Classe}CreateController` (`create`, `store`) e la voce Aggiungi. Modifica aggiunge `{Classe}UpdateController` (`edit`, `update`, `inline`). Crea e modifica scrivono anche la Form Request, dichiarata da `formRequest()`. `persist()` valida `scheme()` e non la esegue. Cancella aggiunge `{Classe}DeleteController` con `delete` e, se la tabella ha `deleted_at`, anche `soft-delete`. Se manca crea oppure modifica, il salvataggio che chiederebbe la pagina assente torna all’elenco.

I file sono `app/Models/{Classe}.php`, `app/Entities/{Classe}Entity.php`, `app/Entities/{Classe}/Definition.php` e `Index.php`, più `Create.php`, `Update.php`, `Delete.php` e `Show.php` solo per le operazioni scelte. I controller stanno in `app/Http/Controllers/Entities/{Classe}/`. Con la lista, `definition()` dell'entità punta a `Definition` e il controller legge `Index` da lì. Con crea o modifica c'è `app/Http/Requests/{Classe}Request.php`. Le rotte seguono `EntityScaffolder::routeBlock()` nel gruppo autenticato di `routes/chikara.php`. Il menu si aggiunge in `AppServiceProvider::boot` con `Chikara::menu()`: Elenco punta a `chikara.{slug}.index`, Aggiungi a `chikara.{slug}.create`. Un file già presente non viene riscritto, e rotte o menu già presenti non vengono duplicati. `--force` elenca i file esistenti, avvisa che il lavoro fatto verrà sovrascritto e, dopo la conferma, li rigenera tutti.

La chiave primaria, `created_at`, `updated_at` e `deleted_at` non diventano campi. `deleted_at` aggiunge `SoftDeletes` e, se si è scelta la cancellazione, la rotta `soft-delete`. Una chiave primaria diversa da `id` viene dichiarata sul modello. Se la chiave non è autoincrement, il modello ha `$incrementing = false`.

`Definition::scheme()` descrive la tabella con `EntityBlueprint`. La chiave `id` è `$scheme->id()->form(false)->listable(false)`. Un'altra chiave è `integer` o `string`, con `form(false)` e `listable(false)`. Ogni colonna mappata diventa `string` (con la lunghezza del `varchar`), `integer`, `decimal`, `boolean`, `date`, `dateTime`, `json` o, per una chiave esterna a colonna singola, `foreignId`. Se il modello della tabella riferita esiste già, la colonna ha anche `belongsTo`. `text` e `time` restano `string` senza lunghezza. `created_at` e `updated_at` insieme diventano `timestamps()`, tenuti fuori dalla lista; se ne è presente solo una, resta un `dateTime` nullable. `deleted_at` diventa `softDeletes()`. Una colonna nullable ha `nullable()`. Un default letterale ha `default()` (`true` o `false` per i booleani). L'etichetta è il nome della colonna reso leggibile. Un enum aggiunge `validate(Rule::in(...))`. `Create` e `Update` restituiscono da `scheme()` gli attributi del form. `Index` dichiara `scheme`, `order`, `filters` e `query`. `Show` riusa gli attributi di `Create`.

Il permesso non viene impostato: `permission()` dell'entity è `null`, e la risorsa è aperta a chi è autenticato. `authorize()` della Form Request generata chiede solo un utente; il salvataggio non la chiama.

| Colonna | Campo | Regola |
| --- | --- | --- |
| `varchar`, `char` | `Field::text` | `string` e `max` pari alla lunghezza |
| `text` e `json` | `Field::text` | `string`, senza `max`. Non c’è un’area di testo. |
| interi, `year`, `tinyint` che non è `(1)` | `new Field(..., 'number')` | `integer` |
| `tinyint(1)` | `Field::boolean` | `boolean` |
| `decimal`, `numeric` | `Field::money` | `numeric`. Il cast è `decimal:{scala}`. |
| `float`, `double` | `Field::money` | `numeric`, senza cast |
| `date` | `Field::date` | `date`. Cast `date`. |
| `datetime`, `timestamp` | `new Field(..., 'datetime-local')` | `date`. Cast `datetime`. |
| `time` | `new Field(..., 'time')` | `date_format:H:i` |
| `enum` | `Field::select` con i valori dell’enum | `Rule::in` |
| `blob` e binari | ignorati | — |

Una colonna non nullable è `required`. Una nullable ha `nullable`. Il filtro segue il tipo della colonna: testo per `varchar`, `char`, `text` e `json`; numero per gli interi e per gli importi; data per `date`, `datetime` e `timestamp`; elenco per `tinyint(1)` e per gli `enum`, con le stesse opzioni del form. `time` non ha un filtro. Numero e data includono «Compreso tra».

Se manca almeno una fra scheda, crea, modifica e cancella, `operations()` dell'entity elenca solo `list` e le operazioni scelte. Con tutte e quattro, `operations()` ritorna `null`.

## Comando `chikara:man`

Apre questo manuale nel terminale. L’indice numera i capitoli di `packages/chikara/docs`: il titolo di un file, quando ha testo prima del primo capitolo, e i capitoli di secondo livello. Accanto al numero c’è il file. Il numero stampa quel capitolo nel terminale: titoli, elenchi, tabelle e codice, non il Markdown grezzo. Un titolo di terzo livello non sta nell’indice.

L’ultima voce è Cerca. Una o più parole, tutte lunghe almeno due lettere: il comando mostra gli estratti che le contengono tutte, con titolo, file e una riga intorno alle parole. Il numero di un estratto stampa quel capitolo. Invio vuoto annulla la ricerca. `0` chiude l’indice e annulla un risultato.

## Non implementato

Questi pezzi sono assenti. Una schermata non li simula dentro il proprio controller.

- Select2, ricerca ajax
- un filtro per le colonne `time`
- una chiave di `column()` per l’ordine iniziale: a stato vuoto parte la prima colonna, crescente
- un permesso sull’editor a classe, distinto dal permesso della colonna
- azioni di massa, modal di create e update
- FixedHeader, pdf

`responsivePriority` su `column()` decide quali colonne restano visibili quando la lista chiama `useResponsive()`. Senza quella chiamata il numero non cambia la pagina.

## Esempio: magazzini

File dell’applicazione:

| File | Contenuto |
| --- | --- |
| `app/Models/Warehouse.php` | Tabella `warehouses`, chiave `warehouse_id`, `SoftDeletes`, fillable `warehouse_reference` e `warehouse_name`. |
| `app/Entities/Warehouse/Index.php` | Colonne, ordine, filtri e query della lista. Il controller la passa a `DatatablesAdapter` con `forIndex()`. |
| `app/Entities/Warehouse/Definition.php` | Blueprint, route, modello; espone `Index`, `Create`, `Show`, … |
| `app/Entities/Warehouse/Show.php` | `scheme()` allineato a crea; `fields()` in sola lettura via `EntityShow`. |
| `app/Entities/WarehouseEntity.php` | `Screen`: slug, modello, `definition()` verso `Definition`, etichette, permesso, Form Request. `listing()` è `null`. |
| `app/Http/Controllers/Entities/Warehouse/` | `IndexController`, `CreateController`, `UpdateController`, `DeleteController`, `ShowController`. |
| `app/Http/Requests/WarehouseRequest.php` | `authorize()` su `manage_warehouses`. Reference obbligatorio, nome obbligatorio fra 5 e 255 caratteri. |
| `routes/chikara.php` | Le rotte della tabella sopra. |
| `app/Providers/AppServiceProvider.php` | Topbar: Magazzini, con icone, permesso `manage_warehouses`, ed Elenco e Aggiungi. Sidebar: Pannello. |

URL, con prefisso `admin`:

- lista `GET /admin/warehouses`
- JSON `GET|POST /admin/warehouses/rows`
- crea `GET /admin/warehouses/create` e `POST /admin/warehouses/store`
- scheda `GET /admin/warehouses/show/{id}`
- modifica `GET /admin/warehouses/edit/{id}` e `PUT|PATCH /admin/warehouses/update/{id}`
- soft delete `DELETE /admin/warehouses/soft-delete/{id}`
- hard delete `DELETE /admin/warehouses/delete/{id}`

Il bottone Elimina della lista chiama il soft delete. Il record sparisce dalle query normali e conserva `deleted_at`. La rotta `delete` esiste e fa `forceDelete()`.

## Verifica

I test di questa schermata stanno in `tests/Feature/WarehouseScreenTest.php` e `tests/Feature/WarehouseIntegrationTest.php`. Usano `DatabaseTransactions` sul MySQL dell’ambiente, non `RefreshDatabase` e non sqlite. Il permesso `manage_warehouses` viene creato nel setup.

Un filtro di colonna, nei test, si manda come `columns[i][columnControl][search]` con `logic` `contains` e `type` `text`.

Il test dei permessi di colonna costruisce una `DatatablesAdapter` anonima, senza toccare le colonne dei magazzini. L’utente senza ruolo `desk` e senza `manage_warehouses` non vede la colonna. Con il permesso, o con il ruolo, la vede. Il ruolo e il permesso vanno assegnati prima di chiamare `columns()`.
