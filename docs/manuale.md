# Manuale Chikara

Chikara è il pannello. Il progetto Laravel è l’applicazione. Il pacchetto fornisce layout, login, menu, form, lettura di una DataTable e le azioni di una risorsa. Il progetto mette rotte, modelli, query, colonne, regole e nomi dei permessi nei punti di Laravel.

Questo manuale descrive il comportamento del codice in `packages/chikara`. L’esempio concreto è la schermata magazzini di questo progetto. Un altro progetto, per esempio un CMS, consuma lo stesso pacchetto e sostituisce modello, DataTable, controller, rotte e permessi.

## Confine

Il pacchetto non conosce prodotti, magazzini, kit, cassa, prezzi, Magento o eBay. Non registra rotte. Non costruisce la query di una schermata. Richiede Yajra, perché senza quel pacchetto la lista non si carica. Spatie resta dell’applicazione: i nomi dei permessi e il trait sull’utente li decide il progetto.

| Pezzo | Dove sta |
| --- | --- |
| Pacchetto `dottwatson/chikara`, namespace `Chikara` | `packages/chikara` |
| Rotte del pannello | `routes/chikara.php`, caricato da `bootstrap/app.php` |
| Lista di una schermata | `app/DataTables/{Nome}DataTable.php` |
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

Nello stesso file, le risposte di errore ajax e JSON restano JSON. L’endpoint `data` di una lista è una richiesta ajax.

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

`packages/chikara/package.json` dichiara Bootstrap, jQuery, DataTables, Buttons, ColumnControl, JSZip e `@tabler/icons-webfont`. Il progetto non li ridichiara. jQuery sta nel client DataTables (`datatables.js`), non in `chikara.js`. `chikara:install` aggiunge nel `package.json` del progetto un solo workspace:

- sviluppo con repository `path`: `packages/chikara`
- installazione in cui i file stanno in vendor: `vendor/dottwatson/chikara`

Poi installa le dipendenze e compila, quando serve.

In `vite.config.js` il comando imposta `resolve.preserveSymlinks` a `true` e aggiunge gli input:

- `vendor/dottwatson/chikara/resources/css/chikara.css`
- `vendor/dottwatson/chikara/resources/js/chikara.js`
- `vendor/dottwatson/chikara/resources/css/datatables.css`
- `vendor/dottwatson/chikara/resources/js/datatables.js`

Il layout del pannello chiede a `@vite` solo `chikara.css` e `chikara.js` (shell, menu, form, Flatpickr). Il componente `<x-chikara.table>` carica `datatables.css` e `datatables.js`. Login, dashboard e form non includono DataTables. Un motore custom che estende `chikara::layouts.panel` non deve includere l’entry DataTables. `npm run build` (o `npm run dev`) produce il manifest. Senza manifest e senza `public/hot`, il layout non emette i tag e la pagina resta senza CSS del pannello.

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

La lista e il form non arrivano con l’installazione. Il progetto aggiunge modello, `app/DataTables`, l'entity in `app/Entities`, un controller per verbo e uno per pagina, Form Request, rotte `chikara.{slug}.*` e, se serve, la voce di menu. L’esempio completo è la sezione «Esempio: magazzini».

## Dipendenze

`packages/chikara/composer.json` suggerisce, ma non richiede:

- `yajra/laravel-datatables-oracle`
- `yajra/laravel-datatables-html`

`DatatablesAdapter` importa `Column`, `DataTables` e `EloquentDataTable`: un progetto che usa quel motore li mette nel `require` del proprio `composer.json`. Un’altra classe che implementa solo `Chikara\Http\Lists\Engine` senza `DatatablesAdapter` non li richiede. La config pubblicata di Yajra sta nel progetto, in `config/datatables.php`; `max_length` è `100`.

Il `composer.json` del progetto richiede `spatie/laravel-permission` `^8.5`. Questo progetto richiede anche i due pacchetti Yajra, perché `app/DataTables` estende `DatatablesAdapter`.

L’utente del progetto usa `Spatie\Permission\Traits\HasRoles`. Senza quel trait, `$user->can()` e `$user->hasRole()` non esistono e i controlli di colonna per ruolo non passano.

Il frontend sta nel pacchetto: `packages/chikara/package.json` richiede Bootstrap 5, jQuery, DataTables 3, Buttons, ColumnControl, JSZip e `@tabler/icons-webfont`. Il progetto non li ridichiara. Il suo `package.json` ha il workspace `packages/chikara`, così `npm install` alla radice installa quelle dipendenze. Vite del progetto compila gli entry del pacchetto. `vite.config.js` ha `resolve.preserveSymlinks: true` e questi input, oltre a skin Bootstrap e file in `resources/css/skins`:

- `vendor/dottwatson/chikara/resources/css/chikara.css`
- `vendor/dottwatson/chikara/resources/js/chikara.js`
- `vendor/dottwatson/chikara/resources/css/datatables.css`
- `vendor/dottwatson/chikara/resources/js/datatables.js`

Il layout del pannello chiama `@vite` solo con `chikara.css` e `chikara.js`. La pagina lista DataTables carica il secondo bundle dal componente tabella. Senza `preserveSymlinks` la chiave del manifest non coincide con la chiave chiesta da Blade, perché Composer espone il pacchetto come symlink sotto `vendor/dottwatson/chikara`. Il layout emette i tag Vite solo se esistono `public/build/manifest.json` oppure `public/hot`.

`packages/chikara/resources/js/jquery.js` assegna `window.$` e `window.jQuery` ed è il primo import di `datatables.js`. DataTables 3 registra `$.fn.DataTable` nel momento in cui il suo modulo viene valutato.

Oltre a quei due entry, `vite.config.js` compila `node_modules/bootstrap/dist/css/bootstrap.min.css` e ogni file in `vendor/dottwatson/chikara/resources/css/skins`. Sono i fogli della skin: il layout ne collega uno solo. `chikara.css` non importa più Bootstrap, perché la skin scelta è già un Bootstrap completo.

## Configurazione

Il pacchetto unisce `packages/chikara/config/chikara.php` sulla chiave `chikara`. L’applicazione può pubblicare il file con il tag `chikara-config`. In questo progetto `config/chikara.php` è la copia pubblicata: stesse chiavi del pacchetto, con `name` `Bicasbia` e `locale` `it`.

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

Tredici skin sono compilate nel pacchetto, sopra Bootstrap 5.3, con chiaro e scuro nello stesso foglio. Sono volutamente sobrie: un accento, grigi della stessa temperatura, angoli stretti, niente ombre, e un carattere proprio. Nel select stanno subito dopo Neutral: Quill (bianco e nero, Source Serif 4), Quartz (Inter), Inkwell (IBM Plex Sans), Ledger (Source Sans 3), Harbor (Libre Franklin), North (Manrope), Mist (Karla), Atelier (Outfit), Grove (Nunito Sans), Vellum (Literata), Linen (Figtree), Cedar (Bitter), Parchment (Libre Baskerville). Le fonti Sass stanno in `resources/scss/skins/` e si ricompilano con `node packages/chikara/resources/scss/build-skins.mjs`.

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
| `GET {slug}/list` | `{Classe}ListController` | `chikara.{slug}.list` |
| `GET {slug}/view/list` | `{Classe}ViewListController` | `chikara.{slug}.view.list` |
| `GET {slug}/create` | `{Classe}CreateController` | `chikara.{slug}.create` |
| `GET {slug}/view/create` | `{Classe}ViewCreateController` | `chikara.{slug}.view.create` |
| `POST {slug}/store` | `{Classe}StoreController` | `chikara.{slug}.store` |
| `GET {slug}/edit/{id}` | `{Classe}EditController` | `chikara.{slug}.edit` |
| `GET {slug}/view/edit/{id}` | `{Classe}ViewEditController` | `chikara.{slug}.view.edit` |
| `PUT` o `PATCH {slug}/update/{id}` | `{Classe}UpdateController` | `chikara.{slug}.update` |
| `PATCH {slug}/inline/{id}` | `{Classe}UpdateController@inline` | `chikara.{slug}.inline` |
| `DELETE {slug}/soft-delete/{id}` | `{Classe}SoftDeleteController` | `chikara.{slug}.soft-delete` |
| `DELETE {slug}/delete/{id}` | `{Classe}DeleteController` | `chikara.{slug}.delete` |
| `GET {slug}/show/{id}` | `{Classe}ShowController` | `chikara.{slug}.show` |
| `GET {slug}/view/show/{id}` | `{Classe}ViewShowController` | `chikara.{slug}.view.show` |

Il parametro si chiama `{id}` ed è una stringa. Non c’è implicit binding. Il controller cerca con la chiave primaria del modello (`warehouse_id` per i magazzini).

`bootstrap/app.php` rende JSON le risposte di errore quando il path è `api/*`, la richiesta si aspetta JSON, oppure è ajax. L’endpoint `list` è ajax e quindi riceve JSON. Gli endpoint `view/*` disegnano le pagine.

## Entity e controller

L'entity, `app/Entities/{Classe}Entity.php`, implementa `Chikara\Http\Entities\Screen`. Descrive il soggetto: slug, modello, motore di lista, permesso, Form Request, operazioni, etichette, campi e layout. Non disegna pagine e non risponde alle rotte.

Ogni verbo e ogni pagina è un controller invocabile che estende l’astratto di Chikara e dichiara solo `entity()`. Gli stub sono `packages/chikara/stubs/entities/entity.stub` e `operation.controller.stub`.

| File | Astratto |
| --- | --- |
| `app/Http/Entities/{Classe}/{Classe}ListController.php` | `Chikara\Http\Entities\ListController` |
| `.../ShowController.php` | `ShowController` |
| `.../CreateController.php` | `CreateController` |
| `.../StoreController.php` | `StoreController` |
| `.../EditController.php` | `EditController` |
| `.../UpdateController.php` | `UpdateController` |
| `.../DeleteController.php` | `DeleteController` |
| `.../SoftDeleteController.php` | `SoftDeleteController` |
| `app/Http/Entities/{Classe}/View/{Classe}ViewListController.php` | `Chikara\Http\Entities\View\ViewListController` |
| `.../ViewShowController.php` | `ViewShowController` |
| `.../ViewCreateController.php` | `ViewCreateController` |
| `.../ViewEditController.php` | `ViewEditController` |

I verbi `list`, `show`, `create` e `edit` rispondono JSON. `store`, `update`, `delete` e `soft-delete` reindirizzano. `view/*` rendono le viste piene. `inline` sta su `UpdateController`.

| Metodo di `Screen` | Ruolo |
| --- | --- |
| `slug()` | Segmento URL e parte centrale del nome rotta `chikara.{slug}.{azione}`. |
| `model()` | Class-string Eloquent. |
| `listing()` | Class-string di `Chikara\Http\Lists\Engine`, risolta con `app()`. |
| `permission()` | Un permesso Spatie per tutta la schermata. `null` consente ogni operazione a chi è autenticato. |
| `formRequest()` | Class-string della Form Request, oppure `null`. |
| `operations()` | Elenco di operazioni consentite. `null` le consente tutte. |
| `singular()` / `plural()` | Titolo di scheda e form, titolo della lista. |
| `fields()` | Elenco di `Chikara\Form\Field` per form e scheda. |
| `layout()` | Stringa schema della disposizione, oppure `null`. |

`abilities()` riconosce le chiavi `list`, `create`, `update`, `delete`, `softDelete`, `show`. Il default usa `permission()` per tutte. Per permessi diversi si sovrascrive `abilities()` sull’astratto `Operation`. `store` usa l’abilità `create`. `list` usa l’abilità `list`.

### Azioni dell’astratto

`Chikara\Http\Entities\Operation` non è una rotta. I controller di verbo e di pagina lo estendono. Non importa Yajra né `DatatablesAdapter`.

| Azione | Cosa fa |
| --- | --- |
| `table` | Autorizza `list`. Ritorna l'array della tabella. Le `EntityAction` passate come argomenti entrano nell'header, accanto a quelle dell'entity. |
| `rows` | Autorizza `list`. Se il motore non implementa `Chikara\Http\Lists\ServesRows`, risponde 404. Altrimenti imposta `Chikara\Http\Lists\Context` sulla richiesta e ritorna `rows()`. |
| `form` | Autorizza `create`, oppure `update` se riceve un id. Ritorna campi, disposizione, URL e metodo. |
| `record` | Autorizza `show`. Ritorna titolo, modello e campi visibili. |
| `inlineRecord` | Autorizza `update`. Se il motore non implementa `Chikara\Http\Lists\EditsCells`, risponde 404. Altrimenti `saveCell()` sul modello trovato con `find()`. |
| `storeRecord` | Autorizza `create`. Crea con i campi validati e visibili. |
| `updateRecord` | Autorizza `update`. Aggiorna il record trovato. |
| `deleteRecord` | Autorizza `delete`. Se il modello usa `SoftDeletes`, chiama `forceDelete()`. Altrimenti `delete()`. |
| `softDeleteRecord` | Autorizza `softDelete`. Se il modello non usa `SoftDeletes`, risponde 404. Altrimenti chiama `delete()`, che valorizza `deleted_at`. |

Gli hook `alterFields`, `alterQuery`, `alterAttributes`, `saved`, `deleting` e `headerActions` partono dall’identità. Si sovrascrivono sul controller del verbo o della pagina.

`find()` esegue `query()->where(chiavePrimaria, $id)->firstOrFail()`. Un record soft-deleted non viene trovato, perché la query Eloquent lo esclude.

`listingContext()` passa al motore il titolo plurale, `query()` e gli URL già filtrati dai permessi: le pagine `view.create`, `view.show` e `view.edit`, la cancellazione `soft-delete` o `delete`, il JSON `list` e `inline`, con `__ID__` dove serve. Non passa colonne, filtri, classi o `responsivePriority`.

`ViewListController` chiama `table(...headerActions())` e disegna `chikara::entity.index`. Le azioni di `headerActions()` si sommano all'header dell'entity. `blank()` apre il link in una nuova scheda.

Il form della pagina scrive `return_index`, `return_stay` e `return_create` verso le pagine `view.list`, `view.edit` e `view.create`. Dopo `store` e `update` il redirect va all'URL scelto da `after`, se appartiene all'host della richiesta. `__ID__` diventa la chiave del record salvato. `delete` e `soft-delete` usano `return` se c'è, altrimenti la pagina precedente sullo stesso host.

La query della lista, con motore DataTables, è `query()` della classe che estende `DatatablesAdapter`. La query di scheda, crea, modifica e cancellazione è `query()` del controller. Sono due metodi. Un vincolo che deve valere in entrambi i posti si scrive in entrambi, oppure si mette un global scope sul modello.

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
| Colonne e azioni | [tabella/colonne.md](tabella/colonne.md) | `entity()` o `columns()`/`query()`, opzioni colonna, `EntityAction`, default azioni. |
| Permessi | [tabella/permessi.md](tabella/permessi.md) | Schermata (`permission`, `abilities`), colonna, `see`, export dell'entity, matita, campo di form, menu, Form Request. |
| Filtri | [tabella/filtri.md](tabella/filtri.md) | `column(filter)` o `listFilters`, contenitore `options`, `logic`, `select`/`boolean` → `list`. |
| Render e locale | [tabella/render.md](tabella/render.md) | Testo e HTML della cella, date e numeri nella lingua dell’utente. |
| Ordinamento | [tabella/ordinamento.md](tabella/ordinamento.md) | `orderable`, ordine iniziale, colonna calcolata, ordinare una relazione. |
| Export | [tabella/export.md](tabella/export.md) | `crud.export`, `:export`, `data-chikara-export`, colonne escluse, valore esportato. |
| Editing inline | [tabella/editing.md](tabella/editing.md) | Tipi, editor a classe, finestre, eventi, salvataggio. |

Il contratto lista sta in `Chikara\Http\Lists`: `Engine` (`page(Context)`), `ServesRows` (`rows(Request)`), `EditsCells` (`saveCell(Request, Model)`). Il controller assegna `$listing` a una class-string che implementa almeno `Engine`.

Il motore predefinito è `Chikara\DataTables\DatatablesAdapter`, che implementa le tre interfacce. Una schermata con entity lo estende e implementa solo `entity()`. Una schermata scritta a mano implementa `columns()` e `query()`. `page()` rende `chikara::entity.index`; `rows()` è l’ajax; `saveCell()` è la modifica in cella (regole per tipo di editor incluse). `Entity`, `Listing` e `EntityList` non cambiano ruolo: il motore li legge quando la schermata nasce da un'entity. Lo scaffolder, per una lista DataTables, genera una sottoclasse di `DatatablesAdapter` e assegna `$this->listing`.

La vista lista usa `<x-chikara.table>` con colonne JSON, filtri, URL dati, URL show/edit/destroy per le tabelle manuali, editor inline e `:export` (boolean). Con lista da entity, `createUrl` nel titolo è sostituito da `headerActions` HTML dall’adapter (`renderHeader()`).

## Form

`fields()` ritorna i campi di creazione, modifica e scheda. Ogni campo è un `Chikara\Form\Field`. Il `type` sceglie la vista.

| Costruttore | `type` | Vista |
| --- | --- | --- |
| `Field::text($name, $label)` | `text` | `form.input` |
| `new Field($name, $label, $type)` | terzo argomento, default `text` | `form.input`, se `type` non è `select`, `date`, `money`, `boolean` o `repeatable`. Quel valore diventa il `type` dell’`<input>` (`email`, `password`, `number`). |
| `Field::select($name, $label, $options = [])` | `select` | `form.select` |
| `Field::boolean($name, $label)` | `boolean` | `form.switch` |
| `Field::date($name, $label)` | `date` | `form.date` |
| `Field::money($name, $label)` | `money` | `form.money` |
| `Field::repeatable($name, $label, $fields)` | `repeatable` | `form.repeatable` |

`$options` è un array valore => etichetta. Senza opzioni la tendina ha solo la voce vuota. La voce vuota c’è anche quando le opzioni ci sono, salvo che esista già la chiave `''`. Il testo è `chikara::chikara.choose`.

`$fields` è una lista di `Field`. Un figlio il cui `can()` non passa non viene disegnato, né nel form né in scheda.

| Metodo | Effetto |
| --- | --- |
| `required(bool $required = true)` | Su `Field`, default `false`. Se vero: attributo HTML `required` su input, select, date e money; accanto all’etichetta, uno `span` con classe `text-danger`, `data-chikara-required` e `aria-hidden="true"` che mostra `*`. Su `boolean` non mette né attributo `required` né asterisco: lo switch invia sempre `0` o `1` e un `required` HTML obbligherebbe ad accenderlo. Su `repeatable` il contenitore non mette asterisco né `required` sull’etichetta di gruppo; i figli con `required()` si comportano come gli altri tipi. Le regole server della Form Request restano sul server. |
| `can($ability)` | `null` o stringa vuota: il campo si vede. Altrimenti serve `$user->can($ability)`. Un permesso inesistente nasconde il campo. |

`visibleFields()` toglie i campi il cui permesso non passa. Quei campi non compaiono nel form, non compaiono in scheda, e il loro nome non entra nei dati passati a `create()` o `update()`.

Lo schema riguarda solo la disposizione in crea e modifica. `fields()` resta il catalogo: tipo, etichetta, `required`, permesso. Accanto a `fields()`, `layout()` è opzionale e ritorna `?string`; sull'entity il default è `null`. Le pagine `view/create` e `view/edit` passano a `chikara::entity.form` la struttura già risolta da `Chikara\Form\Layout::resolve($this->layout(), $fields)`; la vista non interpreta la stringa.

Nello schema i nomi sono quelli del `Field` (`$name`), case-sensitive, non le etichette. Una riga di testo è una riga del form; le righe vuote si ignorano. `;` separa le colonne. `&` mette i campi affiancati sulla stessa riga, dentro la colonna. `,` impila il gruppo successivo sotto, a tutta la larghezza di quella colonna. Gli spazi intorno ai nomi vengono tagliati. Un `;` o una `,` finale non creano colonna o gruppo vuoto.

Esempio generico:

```
campoA;campoB;campoC&campoD,campoE
campoF;campoG
campoH
```

Risultato: `campoA` | `campoB` | colonna con `campoC` e `campoD` affiancati e `campoE` sotto; poi `campoF` | `campoG`; poi `campoH` a tutta larghezza.

Il parser parte dai campi di `visibleFields()`: se `can()` non passa, il campo non esiste nello schema né in coda e non lascia un buco. Un nome nello schema che non corrisponde a un campo visibile non disegna una cella. Un nome ripetuto vale solo la prima volta. I campi visibili non citati nello schema vanno in fondo, uno per riga a tutta larghezza, nell’ordine di `fields()`. Se dopo il filtro una riga, una colonna o un gruppo `&` resta vuoto, si toglie e le colonne rimaste della riga si dividono lo spazio in parti uguali.

Senza schema (`layout()` a `null` o stringa vuota, quindi `resolve` ritorna `null`) il form ha classe `col-lg-7` e i campi visibili sono impilati. Con schema il form non usa `col-lg-7` e occupa la larghezza del contenuto. Sotto `lg` le colonne vanno in pila; da `lg` in su stanno affiancate con larghezze uguali (`col-12 col-lg`). I gruppi `&` sono una riga annidata con le stesse regole. La scheda `show` non usa lo schema: resta l’elenco etichetta/valore. Salvataggio, menu `after` e Annulla restano sotto la griglia, invariati. Un campo `repeatable` occupa la sua cella come gli altri.

Field Samples (`field-samples`, `FieldSamplesEntity`) usa questo schema; `notes` è fuori di proposito e finisce in coda a tutta larghezza:

```
code;title;quantity&amount,starts_on
user_id;published_at
active&status
```

Con `formRequest()` a `null`, `store` e `update` salvano `$request->only(...)` sui nomi dei campi visibili, senza altre regole.

Con una Form Request, il controller la valida e poi prende `safe()->only(...)` sempre limitato ai campi visibili. `authorize()` della Form Request è un controllo aggiuntivo. Nei magazzini richiede di nuovo `manage_warehouses`.

Le regole dei magazzini sono il modello da copiare quando il campo ha un vincolo vero:

```php
return [
    'warehouse_reference' => ['required', 'string', 'max:255'],
    'warehouse_name' => ['required', 'string', 'min:5', 'max:255'],
];
```

Il form, per ogni campo visibile, rende la vista del suo `type`. Il valore è `old($name, $model?->{$name})`. Login, password e account continuano a chiamare `<x-form.input>` direttamente.

`form.input` accetta `name`, `label`, `type` (`text`), `value`, `required`, e gli attributi Blade extra, che finiscono sull’`<input>`. Il tipo `password` non ristampa il valore. L’errore di validazione usa `@error` e la classe `is-invalid`.

`form.select` è un `<select class="form-select">`. L’opzione il cui valore, confrontato come stringa, coincide con quello corrente è selezionata. Un valore assente dalle opzioni resta in una opzione aggiunta in coda, con il valore stesso come testo.

`form.date` è un `<input type="text">` con `data-chikara-picker="date"` e `autocomplete="off"`. Un `DateTimeInterface` diventa `Y-m-d`; una stringa usa i primi 10 caratteri. All’avvio, `chikara.js` aggancia Flatpickr (`altInput: true`): il testo visibile segue la lingua di `document.documentElement.lang` (formato di `calendarAltFormat`); il valore inviato resta `Y-m-d`. Con `altInput`, `name` resta sull’input originale (valore per il POST); `id` e `required` passano sull’input visibile perché il browser non valida un campo nascosto. Sul `Field` con `type` `datetime-local`, `form.input` rende un controllo `type="text"` con `data-chikara-picker="datetime"`: Flatpickr mostra anche l’ora e invia `Y-m-d\TH:i` con la stessa logica di lingua e di `altInput`.

`form.money` è un `<input type="text" inputmode="decimal">`. Non arrotonda e non aggiunge un simbolo: stampa il valore del modello o di `old()`.

`form.switch` è uno switch Bootstrap (`div.mb-3`, `form-check form-switch`). Invia sempre un valore: un `input` nascosto con lo stesso `name` e valore `0`, più una `checkbox` con `role="switch"`, stesso `name`, valore `1`, e `label.form-check-label` legata all’`id` del controllo. Se accesa, il POST porta `1`; se spenta, solo il nascosto e quindi `0`. Lo stato iniziale segue `Field::isOn()` (`true`, `1`, `'1'`, `'on'`, `'true'`). Riceve `required` da `form.field` ma non mette asterisco né attributo `required` sul controllo. L’errore di validazione usa la stessa chiave degli altri campi.

`form.repeatable` disegna un blocco per riga. Il valore è un array di righe; se non è un array, non ci sono righe. Ogni riga è un array indicizzato col `name` del figlio. I nomi inviati sono `{campo}[{indice}][{figlio}]`. L’errore del figlio sta sulla chiave con i punti, `campo.indice.figlio`, e lo stesso vale per un input annidato dentro la riga. Aggiungi copia il template e sostituisce un segnaposto con l’indice successivo (`data-chikara-next`, che parte da zero o da `massimo indice + 1`). Rimuovi toglie quella riga e non rinumera le altre. Select2 non c’è: la riga nuova non reinizializza un widget.

All’invio il form resta sulla pagina finché i controlli HTML visibili non sono validi: attributo `required` e i vincoli del `type` dell’input (`email`, `number`, `date`, `datetime-local`, `time`, `url`). Un listener su `submit`, se `checkValidity()` è falso, chiama `preventDefault()` e `reportValidity()`. Il `<form>` non ha `novalidate`. Regole della Form Request come `max`, `exists`, `in` e `boolean` si applicano solo sul server dopo l’invio. In un `repeatable`, il markup del template sta in `<template>` e non è nel documento: i `required` lì non bloccano l’invio; sulle righe già in pagina sì.

Il salvataggio è un pulsante con menu. Il pulsante invia `after` con l’ultima azione scelta. Scegliere una voce del menu chiama `requestSubmit` sul pulsante submit principale, quindi passa dallo stesso controllo HTML5. Il menu elenca le tre azioni: sceglierne una la esegue e la ricorda nel browser, chiave `chikara-save-after`. La stessa scelta torna su ogni form di risorsa, in creazione e in modifica. Senza una scelta precedente il pulsante è «Salva e torna».

| Voce | `after` |
| --- | --- |
| Salva e torna | `index` |
| Salva e continua | `stay` |
| Salva e nuovo | `create` |

Annulla torna alla lista. I componenti registrati sono `form.input`, `form.select`, `form.date`, `form.money`, `form.switch`, `form.repeatable` e `form.field`. `form.field` è il passaggio dal `Field` alla vista del type: il form dell'entity e la riga ripetibile passano da lì.

La scheda stampa `label` e il valore per ogni campo visibile, senza schema di disposizione. Un booleano stampa `chikara::chikara.yes` o `chikara::chikara.no` (nelle linghe del pacchetto, per esempio Sì/No o Yes/No). `null` e stringa vuota restano vuoti; i valori non «accesi» (tra cui `0` e `false`) stampano il no; `true`, `1`, `'1'`, `'on'` e `'true'` stampano il sì. Una select stampa l’etichetta dell’opzione, se la chiave c’è, altrimenti il valore. Una data stampa `Y-m-d` quando il valore è un `DateTimeInterface` o una stringa che inizia con quella forma; un altro `DateTimeInterface` stampa `Y-m-d H:i:s`. Una riga ripetibile stampa, per ogni riga che è un array, etichetta e valore dei figli visibili. Gli altri tipi stampano il valore. Se l’update è consentito, mostra il link Modifica.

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
            MenuItem::make('Elenco', fn () => route('chikara.warehouses.view.list'))->icon('list'),
            MenuItem::make('Aggiungi', fn () => route('chikara.warehouses.view.create'))->icon('plus'),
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

Da `lg` in su la sidebar è una colonna di 16rem. Il bottone in fondo la comprime a 4.25rem: restano le icone, e la cella del logo si restringe con lei. La scelta resta in `localStorage` con chiave `chikara-sidebar-collapsed`. Compressa, il mouse o il focus su un’icona apre un riquadro con l’etichetta e, se la voce ha figli, il sottomenu. Sotto `lg` la compressione non si applica: la sidebar è un offcanvas e un bottone nella topbar la apre. Tema, account e uscita stanno nella topbar. Se la topbar è spenta e la sidebar è accesa, stanno in fondo alla sidebar.

## Lista nel browser

`chikara::entity.index` non ha un form di filtri sopra la tabella. La tabella della lista è il componente `<x-chikara.table>` (vista `packages/chikara/resources/views/components/table.blade.php`; `entity/index.blade.php` lo usa). Gli attributi `data-chikara-*` restano sulla tabella che il componente stampa; DataTables viene inizializzato su `[data-chikara-table]`.

Opzioni fisse:

| Opzione | Valore |
| --- | --- |
| `serverSide` | `true` |
| `processing` | `true` |
| `stateSave` | `true` |
| `stateDuration` | `0`, lo stato resta finché non si azzera |
| `searchDelay` | `400` |
| `scrollX` | `true` |
| `pageLength` | `25` |
| `ajax` | URL `list` dell'entity |
| `responsive` | non impostato; l’estensione non è installata |

Il layout è `topStart: buttons`, `topEnd: search`, `bottomStart: info`, `bottomEnd: paging`. Non c’è il menu del numero di righe.

Lo stato salvato scrive `data.chikara = 6` e, se ci sono filtri, `data.chikaraFilters`. Al caricamento lo stato si tiene solo se quel valore è `6` e il numero di colonne salvate coincide con quelle della pagina. Uno stato di una versione precedente della tabella viene scartato.

Copia, CSV, Excel e Stampa compaiono solo con `data-chikara-export="1"` (da `:export` sul componente). Dettagli e permesso `crud.export` sono in [tabella/export.md](tabella/export.md). Colonne resta, salvo `data-chikara-colvis="0"` (`:colvis="false"` sul componente). Azzera filtri compare se `data-chikara-filters` non è vuoto: svuota confronti e tendine e ridisegna, senza toccare la ricerca globale né l’ordinamento. La pagina può passare `filters` vuoto o senza alcune colonne: spariscono quei controlli, e con l’elenco vuoto sparisce anche Azzera filtri. Il JSON `list` continua ad applicare un filtro se la richiesta lo porta.

Lista **da entity**: la colonna Azioni e i pulsanti con icone Tabler arrivano dal server se `actions()` o il default CRUD producono azioni visibili. Il layout è `ActionGroup` (pulsanti in fila) salvo override di `actionGroup()` con `ActionGroupDropdown` (menu a tendina). Vedi [tabella/colonne.md](tabella/colonne.md).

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
| `Serve la lista (DataTable)?` | Sì crea la DataTable, le rotte `list` e `view/list`, e la voce Elenco. |
| `Cosa serve del CRUD?` | Scelta multipla: Scheda, Crea, Modifica, Cancella. Spazio seleziona, invio conferma. Invio senza scelte non crea il CRUD. |

Se la lista è no e non si sceglie nessuna operazione, il comando non scrive nulla. Se si sceglie almeno un’operazione e la lista è no, la lista viene creata lo stesso: scheda, form e cancellazione tornano all’elenco.

Scheda crea i controller `show` e `view/show` e i campi in sola lettura. Crea aggiunge `create`, `view/create`, `store` e la voce Aggiungi. Modifica aggiunge `edit`, `view/edit`, `update` e `inline`. Crea e modifica insieme usano la Form Request. Cancella aggiunge `delete` e, se la tabella ha `deleted_at`, anche `soft-delete`. Se manca crea oppure modifica, il salvataggio che chiederebbe la pagina assente torna all’elenco.

I file, se non esistono già, sono `app/Models/{Classe}.php`, `app/Entities/{Classe}Entity.php`, `app/Http/Entities/{Classe}/` con un controller per verbo, `app/Http/Entities/{Classe}/View/` con un controller per pagina, `app/DataTables/{Classe}DataTable.php` e, con crea o modifica, `app/Http/Requests/{Classe}Request.php`. Le rotte si inseriscono nel gruppo autenticato di `routes/chikara.php`. Il menu si aggiunge nella topbar, in `AppServiceProvider::boot`, con `Chikara::menu()`, e punta a `view.list` e `view.create`. Uno slug già presente nelle rotte, o un file già presente, ferma il comando prima di scrivere.

La chiave primaria, `created_at`, `updated_at` e `deleted_at` non diventano campi. `deleted_at` aggiunge `SoftDeletes` e, se si è scelta la cancellazione, la rotta `soft-delete`. Una chiave primaria diversa da `id` viene dichiarata sul modello. Se la chiave non è autoincrement, il modello ha `$incrementing = false`.

Il permesso non viene impostato: `permission()` dell'entity è `null`, e la risorsa è aperta a chi è autenticato. `authorize()` della Form Request chiede solo un utente.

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

## Non implementato

Questi pezzi sono assenti. Una schermata non li simula dentro il proprio controller.

- Select2, ricerca ajax
- un filtro per le colonne `time`
- una chiave di `column()` per l’ordine iniziale: a stato vuoto parte la prima colonna, crescente
- un permesso sull’editor a classe, distinto dal permesso della colonna
- azioni di massa, modal di create e update
- DataTables Responsive, FixedHeader, pdf
- effetto visivo di `responsivePriority`

`responsivePriority` si può già dichiarare. Il layout non cambia finché l’estensione non viene aggiunta di proposito.

## Esempio: magazzini

File dell’applicazione:

| File | Contenuto |
| --- | --- |
| `app/Models/Warehouse.php` | Tabella `warehouses`, chiave `warehouse_id`, `SoftDeletes`, fillable `warehouse_reference` e `warehouse_name`. |
| `app/DataTables/WarehouseDataTable.php` | Due colonne testuali, entrambe con filtro `text`. |
| `app/Entities/WarehouseEntity.php` | Slug, modello, `WarehouseDataTable`, etichette, permesso, Form Request, campi. |
| `app/Http/Entities/Warehouse/` | Un controller per verbo. Le pagine stanno in `View/`. |
| `app/Http/Requests/WarehouseRequest.php` | `authorize()` su `manage_warehouses`. Reference obbligatorio, nome obbligatorio fra 5 e 255 caratteri. |
| `routes/chikara.php` | Le rotte della tabella sopra. |
| `app/Providers/AppServiceProvider.php` | Topbar: Magazzini, con icone, permesso `manage_warehouses`, ed Elenco e Aggiungi. Sidebar: Pannello. |

URL, con prefisso `admin`:

- lista `GET /admin/warehouses/view/list`
- JSON `GET /admin/warehouses/list`
- crea `GET /admin/warehouses/view/create` e `POST /admin/warehouses/store`
- scheda `GET /admin/warehouses/view/show/{id}`
- modifica `GET /admin/warehouses/view/edit/{id}` e `PUT /admin/warehouses/update/{id}`
- soft delete `DELETE /admin/warehouses/soft-delete/{id}`
- hard delete `DELETE /admin/warehouses/delete/{id}`

Il bottone Elimina della lista chiama il soft delete. Il record sparisce dalle query normali e conserva `deleted_at`. La rotta `delete` esiste e fa `forceDelete()`.

## Verifica

I test di questa schermata stanno in `tests/Feature/WarehouseScreenTest.php` e `tests/Feature/WarehouseIntegrationTest.php`. Usano `DatabaseTransactions` sul MySQL dell’ambiente, non `RefreshDatabase` e non sqlite. Il permesso `manage_warehouses` viene creato nel setup.

Un filtro di colonna, nei test, si manda come `columns[i][columnControl][search]` con `logic` `contains` e `type` `text`.

Il test dei permessi di colonna costruisce una `DatatablesAdapter` anonima, senza toccare le colonne dei magazzini. L’utente senza ruolo `desk` e senza `manage_warehouses` non vede la colonna. Con il permesso, o con il ruolo, la vede. Il ruolo e il permesso vanno assegnati prima di chiamare `columns()`.
