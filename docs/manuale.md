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

`packages/chikara/package.json` dichiara Bootstrap, jQuery, DataTables, Buttons, ColumnControl, JSZip e `@tabler/icons-webfont`. Il progetto non li ridichiara. `chikara:install` aggiunge nel `package.json` del progetto un solo workspace:

- sviluppo con repository `path`: `packages/chikara`
- installazione in cui i file stanno in vendor: `vendor/dottwatson/chikara`

Poi installa le dipendenze e compila, quando serve.

In `vite.config.js` il comando imposta `resolve.preserveSymlinks` a `true` e aggiunge gli input:

- `vendor/dottwatson/chikara/resources/css/chikara.css`
- `vendor/dottwatson/chikara/resources/js/chikara.js`

Il layout chiede a `@vite` queste stesse chiavi. `npm run build` (o `npm run dev`) produce il manifest. Senza manifest e senza `public/hot`, il layout non emette i tag e la pagina resta senza CSS e senza DataTables.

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

La lista e il form non arrivano con l’installazione. Il progetto aggiunge modello, `app/DataTables`, controller che estende `ResourceController`, Form Request, rotte `chikara.{slug}.*` e, se serve, la voce di menu. L’esempio completo è la sezione «Esempio: magazzini».

## Dipendenze

`packages/chikara/composer.json` richiede:

- `yajra/laravel-datatables-oracle` `^13.0`
- `yajra/laravel-datatables-html` `^13.0`

Installare Chikara installa questi due pacchetti. `ResourceTable` importa `Column`, `DataTables` e `EloquentDataTable`: senza di loro la classe della lista non parte. La config pubblicata di Yajra sta nel progetto, in `config/datatables.php`; `max_length` è `100`.

Il `composer.json` del progetto richiede `spatie/laravel-permission` `^8.5`. Questo progetto richiede anche i due pacchetti Yajra, perché `app/DataTables` importa `Column`.

L’utente del progetto usa `Spatie\Permission\Traits\HasRoles`. Senza quel trait, `$user->can()` e `$user->hasRole()` non esistono e i controlli di colonna per ruolo non passano.

Il frontend della lista sta nel pacchetto: `packages/chikara/package.json` richiede Bootstrap 5, jQuery, DataTables 3, Buttons, ColumnControl, JSZip e `@tabler/icons-webfont`. Il progetto non li ridichiara. Il suo `package.json` ha il workspace `packages/chikara`, così `npm install` alla radice installa quelle dipendenze. Vite del progetto compila gli entry del pacchetto. `vite.config.js` ha `resolve.preserveSymlinks: true` e questi input:

- `vendor/dottwatson/chikara/resources/css/chikara.css`
- `vendor/dottwatson/chikara/resources/js/chikara.js`

Il layout chiama `@vite` con le stesse chiavi. Senza `preserveSymlinks` la chiave del manifest non coincide con la chiave chiesta da Blade, perché Composer espone il pacchetto come symlink sotto `vendor/dottwatson/chikara`. Il layout emette i tag Vite solo se esistono `public/build/manifest.json` oppure `public/hot`.

`packages/chikara/resources/js/jquery.js` assegna `window.$` e `window.jQuery` ed è il primo import di `chikara.js`. DataTables 3 registra `$.fn.DataTable` nel momento in cui il suo modulo viene valutato. L’import di jQuery deve restare in un modulo eseguito prima.

Oltre a quei due entry, `vite.config.js` compila `node_modules/bootstrap/dist/css/bootstrap.min.css` e ogni file in `vendor/dottwatson/chikara/resources/css/skins`. Sono i fogli della skin: il layout ne collega uno solo. `chikara.css` non importa più Bootstrap, perché la skin scelta è già un Bootstrap completo.

## Configurazione

Il pacchetto unisce `packages/chikara/config/chikara.php` sulla chiave `chikara`. L’applicazione può pubblicare il file con il tag `chikara-config`. In questo progetto `config/chikara.php` sovrascrive solo `name` e `locale`. Le chiavi assenti restano quelle del pacchetto.

| Chiave | Default del pacchetto | Effetto |
| --- | --- | --- |
| `name` | `APP_NAME` oppure `Chikara` | Nome nel titolo e accanto al logo. Con topbar e sidebar, sta nella cella a sinistra, larga come la sidebar. Qui è `Bicasbia`. |
| `prefix` | `admin` | Prefisso URL di `routes/chikara.php`. |
| `locale` | `null` | Stringa non vuota: `SetLocale` la applica alle rotte del pannello. `null`: resta la locale dell’applicazione. Qui è `it`. |
| `theme` | `light` | Tema iniziale se il browser non ha `localStorage.chikara-theme`. |
| `skin` | `neutral` | Skin di partenza se il browser non ha `localStorage.chikara-skin`. |
| `logo` | `null` | URL del logo in tema chiaro. |
| `logo_dark` | `null` | URL del logo in tema scuro. Se manca, si usa `logo`. |
| `topbar` | `true` | Disegna la barra in alto. `false` la toglie. Le voci restano registrate. |
| `sidebar` | `true` | Disegna la colonna a sinistra. `false` la toglie. Le voci restano registrate. |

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

| Metodo e path | Metodo del controller | Nome |
| --- | --- | --- |
| `GET {slug}/data` | `data` | `chikara.{slug}.data` |
| `GET {slug}` | `list` | `chikara.{slug}.list` |
| `GET {slug}/create` | `create` | `chikara.{slug}.create` |
| `POST {slug}` | `store` | `chikara.{slug}.store` |
| `GET {slug}/{id}/edit` | `edit` | `chikara.{slug}.edit` |
| `PUT` o `PATCH {slug}/{id}` | `update` | `chikara.{slug}.update` |
| `DELETE {slug}/{id}/soft` | `softDelete` | `chikara.{slug}.softDelete` |
| `DELETE {slug}/{id}` | `delete` | `chikara.{slug}.delete` |
| `GET {slug}/{id}` | `show` | `chikara.{slug}.show` |

Il parametro si chiama `{id}` ed è una stringa. Non c’è implicit binding. Il controller cerca con la chiave primaria del modello (`warehouse_id` per i magazzini).

`bootstrap/app.php` rende JSON le risposte di errore quando il path è `api/*`, la richiesta si aspetta JSON, oppure è ajax. L’endpoint `data` è ajax e quindi riceve JSON.

## Controller di risorsa

La classe dell’applicazione estende `Chikara\Http\Controllers\ResourceController`. Il costruttore chiama `initialize()`. Le proprietà si assegnano lì, non con metodi getter.

```php
protected function initialize(): void
{
    $this->slug = 'warehouses';
    $this->model = Warehouse::class;
    $this->dataTable = WarehouseDataTable::class;
    $this->singular = 'Magazzino';
    $this->plural = 'Magazzini';
}
```

| Proprietà | Ruolo |
| --- | --- |
| `$slug` | Segmento URL e parte centrale del nome rotta `chikara.{slug}.{azione}`. |
| `$model` | Class-string Eloquent. `newModel()` fa `new $class`. |
| `$dataTable` | Class-string risolta con `app()`. |
| `$singular` | Titolo di scheda, crea e modifica. |
| `$plural` | Titolo della lista. |

Metodi che la schermata implementa:

| Metodo | Obbligo | Ruolo |
| --- | --- | --- |
| `initialize()` | astratto | Assegna le cinque proprietà. |
| `fields()` | astratto | Elenco di `Chikara\Form\Field` per form e scheda. |
| `permission()` | opzionale, default `null` | Un permesso Spatie per tutta la schermata. |
| `abilities()` | opzionale | Mappa operazione → permesso. Il default usa `permission()` per tutte. |
| `formRequest()` | opzionale, default `null` | Class-string della Form Request. |
| `query()` | opzionale | Query di lettura e scrittura del controller. Il default è `newModel()->newQuery()`. |

`permission()` a `null` rende consentite tutte le operazioni: `Authorizes::can(null)` ritorna vero. Le rotte restano dietro l’autenticazione. Un permesso inesistente è negato e non produce un 500.

`abilities()` riconosce le chiavi `list`, `create`, `update`, `delete`, `softDelete`, `show`. Per dare permessi diversi alle operazioni si sovrascrive questo metodo. `store` usa l’abilità `create`. `data` usa l’abilità `list`.

### Azioni pubbliche

I metodi pubblici sono `list`, `data`, `create`, `store`, `show`, `edit`, `update`, `delete`, `softDelete`. Si sovrascrivono quando la schermata deve fare qualcosa di diverso. Il controller dei magazzini li riscrive tutti e chiama `parent`, così il file mostra l’intera superficie. Chiamare `parent` è il comportamento standard.

| Azione | Cosa fa |
| --- | --- |
| `list` | Autorizza `list`. Costruisce la DataTable, passa a `chikara::resource.index` colonne visibili, filtri delle colonne visibili, URL dati e URL delle azioni consentite. |
| `data` | Autorizza `list`. Ritorna `$this->makeDataTable()->ajax()`. |
| `create` | Autorizza `create`. Form vuoto, `POST` verso `store`. |
| `store` | Autorizza `create`. Crea con i campi validati e visibili. |
| `show` | Autorizza `show`. Scheda in sola lettura sui campi visibili. |
| `edit` | Autorizza `update`. Form compilato, `PUT` verso `update`. |
| `update` | Autorizza `update`. Aggiorna il record trovato. |
| `delete` | Autorizza `delete`. Se il modello usa `SoftDeletes`, chiama `forceDelete()`. Altrimenti `delete()`. |
| `softDelete` | Autorizza `softDelete`. Se il modello non usa `SoftDeletes`, risponde 404. Altrimenti chiama `delete()`, che valorizza `deleted_at`. |

`find()` esegue `query()->where(chiavePrimaria, $id)->firstOrFail()`. Un record soft-deleted non viene trovato, perché la query Eloquent lo esclude.

La query della lista è `query()` della DataTable. La query di scheda, crea, modifica e cancellazione è `query()` del controller. Sono due metodi. Un vincolo che deve valere in entrambi i posti si scrive in entrambi, oppure si mette un global scope sul modello.

Dopo `store` e `update` il campo `after` del form decide il redirect:

| Valore di `after` | Destinazione |
| --- | --- |
| `stay` | Modifica del record salvato |
| `create` | Form di creazione |
| qualsiasi altro valore, compreso `index` | Lista |

Il flash di sessione `status` vale `chikara::chikara.saved` o, dopo una cancellazione, `chikara::chikara.deleted`. Il layout lo mostra in un alert.

Il bottone Elimina della lista punta a `softDelete` quando il modello usa `SoftDeletes` e l’operazione `softDelete` è consentita. Altrimenti, se `delete` è consentita, punta alla cancellazione definitiva. Se nessuna delle due è consentita, il bottone non c’è. Con il default di `abilities()` le due operazioni hanno lo stesso permesso, quindi su un modello con `SoftDeletes` il bottone è sempre il soft delete.

URL di scheda, modifica e cancellazione usano il segnaposto `__ID__`. Il JS lo sostituisce con la chiave della riga, già codificata.

## DataTable

La lista sta in una classe che estende `Chikara\DataTables\ResourceTable`. Due metodi sono astratti: `columns()` e `query()`.

```php
public function columns(): array
{
    return [
        $this->column('warehouse_reference', [
            'label' => 'Riferimento',
            'filter' => [
                'type' => 'text',
                'placeholder' => 'Riferimento',
            ],
        ]),
    ];
}

public function query(): Builder
{
    return Warehouse::query();
}
```

`dataTable(Builder $query)` ritorna `DataTables::eloquent($query)`. Si sovrascrive per chiamare un metodo Yajra (`filterColumn`, `orderColumn`, `addColumn`). Ricerca globale, ordinamento e paginazione restano di Yajra. `ajax()` passa comunque il risultato da `prepare()`.

`prepare()` fa tre cose sulle colonne ancora visibili:

- applica le closure `render` con `editColumn`
- aggiunge la colonna JSON `id` con `$model->getKey()`
- limita l’output con `only()` ai `data` visibili più `id`, e la whitelist di ricerca/ordinamento ai `name` delle colonne `searchable` o `orderable`

`columns()` viene chiamato più di una volta nella stessa richiesta (`tableColumns()`, `filters()` e `editors()`). Il metodo deve poter rieseguire senza accumulare stato. Filtri e editor sono indicizzati per nome colonna, quindi una seconda chiamata sostituisce la definizione.

### `column()`

```php
protected function column(string $name, array|string $options = []): Column
```

Una stringa al posto dell’array vale come etichetta: `$this->column('name', 'Nome')` è `['label' => 'Nome']`.

La colonna è un `Yajra\DataTables\Html\Column` creato con `Column::make($name)`. Yajra imposta `searchable`, `orderable`, `exportable` e `printable` a `true` quando la chiave non c’è. `data` e `name` partono dal nome passato a `column()`.

| Chiave | Tipo | Se manca | Effetto |
| --- | --- | --- | --- |
| `label` | stringa | il titolo resta il nome colonna | `title` della colonna. |
| `data` | stringa | uguale a `$name` | Campo JSON e attributo letto da `only()`. |
| `searchable` | bool | `true` | Ricerca globale Yajra. `false` toglie la colonna anche dalla whitelist, salvo che sia `orderable`. |
| `orderable` | bool | `true` | Ordinamento. `false` toglie la colonna dalla whitelist, salvo che sia `searchable`. |
| `exportable` | bool | `true` | `false` aggiunge la classe `chikara-no-export`. Copia, CSV ed Excel saltano quella colonna. |
| `printable` | bool | `true` | `false` aggiunge la classe `chikara-no-print`. La stampa la salta. |
| `width` | stringa | nessuna larghezza | Attributo `width` di DataTables, per esempio `12rem`. |
| `addClass` | stringa | nessuna classe | Yajra la accoda a `className`. |
| `responsivePriority` | int | assente | Viene inoltrato a DataTables. L’estensione Responsive non è caricata: il numero non cambia il layout. |
| `permissions` | stringa oppure array | nessun vincolo | Vedi sotto. |
| `permission` | stringa o lista | — | Scorciatoia storica. Si somma ai permessi di `permissions`. |
| `render` | closure | valore grezzo del campo | Eseguita sul model, lato server, con `editColumn`. Il testo lungo si accorcia qui. |
| `filter` | array | colonna visibile, senza campo sotto l’header | Filtro di colonna. |
| `editable` | `true`, stringa o array | colonna non modificabile in lista | Editing inline. Vedi sotto. |

`exportable` e `printable` si leggono dall’oggetto `Column`. `toArray()` di Yajra li toglie dal JSON, insieme a `footer`.

`render` riceve il model. Yajra invoca la closure con la riga Eloquent come primo parametro:

```php
'render' => fn (Warehouse $warehouse) => strtoupper((string) $warehouse->warehouse_reference),
```

La closure non va messa tra gli attributi del `Column`, perché finirebbe nel JSON della pagina. `ResourceTable` la conserva a parte e la applica solo se la colonna resta visibile.

Ogni colonna modificabile in lista porta anche `{nome}__chikara_raw` con l’attributo del model. È il valore dell’input e quello che il `PATCH` salva. `{nome}` resta il testo mostrato, già passato da `render` quando c’è. Senza editor inline il campo grezzo non c’è. Il `PATCH` di ritorno ha la stessa forma: `{nome}` è il testo della cella, `{nome}__chikara_raw` è l’attributo salvato.

### Permessi di colonna

La colonna resta se l’utente ha uno dei ruoli oppure uno dei permessi. Le due liste sono in OR. Se è presente solo una delle due chiavi, si controlla solo quella.

```php
$this->column('warehouse_reference', [
    'label' => 'Riferimento',
    'permissions' => [
        'roles' => 'admin',
        'permissions' => ['see_warehouse_reference', 'manage_warehouses'],
    ],
]);
```

Forme accettate:

| Scrittura | Significato |
| --- | --- |
| `'permissions' => ['roles' => 'admin', 'permissions' => 'see_x']` | Un ruolo e un permesso. |
| `'permissions' => ['roles' => ['admin', 'buyer']]` | Solo ruoli. |
| `'permissions' => ['permissions' => ['see_x', 'see_y']]` | Solo permessi. |
| `'permissions' => 'see_x'` | Un solo permesso, nessun ruolo. |
| `'permission' => 'see_x'` | Stesso effetto, chiave singolare. |
| liste vuote, o chiavi assenti | Nessun vincolo: la colonna resta. |

`roles` e `permissions` accettano una stringa o una lista di stringhe. Le stringhe vuote si scartano.

Senza utente autenticato, e con almeno un ruolo o un permesso richiesto, la colonna sparisce. Un ruolo inesistente (`Spatie\Permission\Exceptions\RoleDoesNotExist`) conta come non posseduto. I ruoli si controllano uno per uno: un nome mancante non impedisce di riconoscere un altro ruolo della lista. Un permesso inesistente (`PermissionDoesNotExist`) conta come non posseduto. Un’eccezione diversa risale.

Il controllo gira quando `columns()` costruisce la colonna. Yajra esegue subito la closure di `authorized()` e conserva il bool. Assegnare il ruolo dopo quella chiamata non cambia la colonna già costruita.

Il controller, in `tableColumns()`, tiene le colonne con `isAuthorized()` vero. `filters()` fa lo stesso: il filtro di una colonna nascosta non arriva alla pagina. Il JSON di `data` non include i campi delle colonne nascoste, perché `only()` elenca solo le colonne visibili, più `id`.

Le colonne dei magazzini non hanno questo vincolo. La schermata intera è già dietro `manage_warehouses`.

### Filtri

`filter` è opzionale. Senza questa chiave la colonna c’è e non ha un input sotto l’header. La ricerca globale Cerca continua a interrogarla finché `searchable` è `true`.

```php
'filter' => [
    'type' => 'text',
    'placeholder' => 'Riferimento',
],
```

| Chiave | Default | Effetto |
| --- | --- | --- |
| `type` | `text` | `text` è l’input di testo. `number` e `date` sono il confronto, con la voce «Compreso tra». `list` è la tendina a selezione multipla. Un tipo sconosciuto non disegna nulla. |
| `placeholder` | stringa vuota | Placeholder dell’input singolo. Numero e data lo usano. L’elenco no. |
| `options` | lista vuota | Solo per `list`. Mappa valore → etichetta, oppure una lista di `{value, label}`. |
| `logic` | assente | Closure PHP. Non entra nel JSON della pagina. Sostituisce la query di Yajra per quella colonna. |

L’etichetta del filtro è `label` della colonna, altrimenti il titolo Yajra.

Gli input stanno nella seconda riga di `<thead>`. ColumnControl, in questa applicazione, non inserisce quella riga da solo. `chikara.js`, sull’evento `i18n.dt`, aggiunge un `<tr data-dt-order="disable">` con una `<td>` per colonna quando una colonna ha `columnControl` con `target: 1` e la seconda riga manca. Quel listener resta.

Testo, numero e data usano lo stesso blocco, su due righe: il menu del confronto sta sopra, i valori sotto. Il testo parte con Invio. Le voci sono contiene, non contiene, uguale, diverso, inizia con, finisce con, vuoto, non vuoto. Il menu applica al cambio.

Il numero parte con Invio. Le voci sono uguale, diverso, maggiore, maggiore o uguale, minore, minore o uguale, compreso tra, vuoto, non vuoto. «Compreso tra» mostra due campi, Da e A, sulla riga dei valori: un solo estremo lascia l’altro lato aperto.

La data e la data-ora usano Flatpickr, dipendenza di `packages/chikara`. Il confronto resta sul giorno, anche se la colonna ha l’ora. Le voci sono uguale, diverso, dopo, prima, compreso tra, vuoto, non vuoto. Una data singola apre un calendario. «Compreso tra» apre due calendari affiancati e parte quando sono scelti entrambi i giorni. La data mostrata è `gg/mm/aaaa`; il valore inviato resta `aaaa-mm-gg`.

Un enum, come un sì/no, usa una tendina a selezione multipla. Chiusa mostra «Tutti», oppure quanti valori sono segnati; sotto compaiono le etichette scelte. Si possono segnare più voci. Nessuna voce segnata non filtra. Il protocollo è `columns[i][columnControl][list]` e Yajra lo applica con `whereIn`.

Il protocollo del valore singolo è `columns[i][columnControl][search]` con `value`, `logic` e `type`. La logica predefinita del testo è `contains`. Yajra 13 la applica in `columnControlSearch()`. Non si aggiunge un `LIKE` manuale sullo stesso campo: filtrerebbe due volte. L’intervallo manda `search.value` uguale a `range` e i due estremi in `columns[i][columnControl][range]`, con `from` e `to`. `ResourceTable` registra `filterColumn` solo in quel caso, così Yajra non confronta la colonna con la parola `range`.

`logic` è una closure e resta sul server. Il widget non cambia: testo, numero, data e tendina restano quelli del `type`. Quando il filtro di colonna ha un valore, la closure viene chiamata una volta. Yajra non applica anche il confronto standard sulla stessa colonna, e l’intervallo predefinito non si somma al `between` della closure. Senza valore, oppure con la tendina su Tutti, la closure non parte. La ricerca globale Cerca non passa dalla closure: su quella colonna resta il contiene, insieme alle altre colonne.

```php
'filter' => [
    'type' => 'text',
    'placeholder' => 'Code',
    'logic' => function ($query, string $type, string $name, string $condition, string|array|null $value) {
        $query->where($name, 'like', '%'.$value.'%');
    },
],
```

Gli argomenti, dopo la query, sono il tipo di filtro, il nome della colonna, la condizione e il valore. Il ritorno è ignorato: i vincoli si scrivono sulla query ricevuta.

| Caso | Condizione | Valore |
| --- | --- | --- |
| Testo, numero, data | la voce del menu: `contains`, `equal`, `greater`, `empty`, … | stringa. `empty` e `notEmpty` passano `null` |
| Compreso tra | `between` | array `[from, to]`. L’estremo non compilato è `''` |
| Tendina | `in` | array dei valori segnati |

La ricerca globale è il campo Cerca di DataTables, con `searchDelay: 400`. È indipendente dai filtri di colonna.

I filtri di colonna restano quando si torna sulla stessa pagina. Ogni widget scrive il proprio stato in `chikaraFilters`, indicizzato col nome della colonna: per testo, numero e data salva `logic`, `value`, `from` e `to`; per la tendina salva `list`. Al caricamento il widget rilegge quello stato e la prima richiesta lo rimanda. `stateDuration` è `0`, quindi lo stato non scade. Azzera filtri svuota questi valori e ridisegna.

### Editing inline

`editable` rende il valore modificabile nella lista. La cella resta in lettura. La matita apre il controllo e, premuta di nuovo, salva e lo chiude. Esc chiude senza salvare. Invio salva, tranne che nel testo lungo. Data e data con ora aprono lo stesso calendario dei filtri; la data con ora include anche l’orario.

DataTables Editor non entra nel pacchetto: è un prodotto a parte, con licenza e con un protocollo diverso da quello di Yajra. Il salvataggio è una richiesta `PATCH` verso `chikara.{slug}.inline`, con `column` e `value`. Lo scaffold la registra insieme a `update`. Senza quella route, o senza il permesso di `update`, la matita non c’è.

```php
$this->column('title', [
    'label' => 'Title',
    'editable' => true,
]);

$this->column('status', [
    'label' => 'Status',
    'editable' => [
        'type' => 'select',
        'options' => [
            'draft' => 'draft',
            'published' => 'published',
            'archived' => 'archived',
        ],
        'permission' => 'edit_status',
    ],
]);
```

`true` lascia scegliere il tipo al pacchetto. Una stringa è il tipo: `'editable' => 'textarea'`. Se la stringa è una sottoclasse di `Chikara\DataTables\InlineEditor`, quella classe è l’editor: disegna il controllo e salva il valore. L’array accetta `type`, `options`, `permission` e `permissions`. `permission` e `permissions` usano le stesse forme dei permessi di colonna e, se non passano, la matita non c’è e il `PATCH` risponde 404. Il permesso di `update` della risorsa resta necessario in ogni caso.

`php artisan chikara:inline-editor nomeMioEditor` crea `app/DataTables/InlineEditor/NomeMioEditor.php` e `resources/views/chikara/inline-editor/nome-mio-editor.blade.php`. Nel costruttore, dopo `parent::__construct()`, si sceglie la finestra. `modal()` apre una modale; l’argomento opzionale è `sm`, `lg` o `xl`. `offcanvas()` apre un pannello; il primo argomento opzionale è il lato (`start` / `sx` / `left`, oppure `end` / `dx` / `right`, default a destra) e il secondo è la larghezza in percentuale, da 1 a 100. Senza una chiamata resta la modale a misura predefinita. L’ultima chiamata vince.

`render()` restituisce l’HTML del controllo. Lo stub rende quella view, con `name`, `label` e `value`. Il pacchetto non sceglie l’editor visuale: la view è una textarea, e il progetto ci mette quello che gli serve (Summernote, Dropzone, jsTree, uno script proprio). I tag `script` e `link` della view, compreso `@vite`, non restano nel corpo della finestra: la pagina li stampa in fondo, e solo nelle liste che usano quell’editor.

Un elemento con `data-chikara-editor-input` riceve il valore salvato (`{nome}__chikara_raw`) prima dell’apertura. Subito dopo la pagina emette `chikara-inline-open`, con `detail.name`, `detail.label`, `detail.pane`, `detail.input` e `detail.value`. Al salvataggio emette `chikara-inline-sync`: lo script copia lo stato del widget dentro l’input, poi il pacchetto legge `input.value`. Alla chiusura emette `chikara-inline-close`. Senza uno script, il valore resta quello della textarea. `validate()` sono le regole Laravel di quel valore. `save()` scrive sul model.

La matita apre la finestra. Salva chiude la finestra e ricarica la pagina della tabella, così la cella mostra il `render` aggiornato. Annulla chiude senza scrivere.

Senza `type`, il tipo esce dal cast del model e, se il cast non dice nulla, dalla colonna sul database.

| Origine | Tipo di editing |
| --- | --- |
| `varchar`, `char` | `text` |
| `text`, `json` | `textarea` |
| interi, decimali, `decimal:*` | `number` |
| `date` | `date` |
| `datetime`, `timestamp` | `datetime` |
| `time` | `time` |
| `tinyint(1)`, cast `boolean` | `boolean`, tendina No / Sì |
| `enum` | `select`, con i valori dell’enum |

`options` vale per `select` e, se c’è, sostituisce i valori dell’enum. Una `select` senza opzioni non diventa modificabile. Il valore inviato deve appartenere alle opzioni. Un testo rispetta la lunghezza della colonna, quando il database la dichiara. Un campo nullable accetta il vuoto; gli altri no. Si può scrivere solo una colonna `editable` e presente in `$fillable`.

## Form

`fields()` ritorna i campi di creazione, modifica e scheda. Ogni campo è un `Chikara\Form\Field`. Il `type` sceglie la vista.

| Costruttore | `type` | Vista |
| --- | --- | --- |
| `Field::text($name, $label)` | `text` | `form.input` |
| `new Field($name, $label, $type)` | terzo argomento, default `text` | `form.input`, se `type` non è `select`, `date`, `money` o `repeatable`. Quel valore diventa il `type` dell’`<input>` (`email`, `password`, `number`). |
| `Field::select($name, $label, $options = [])` | `select` | `form.select` |
| `Field::date($name, $label)` | `date` | `form.date` |
| `Field::money($name, $label)` | `money` | `form.money` |
| `Field::repeatable($name, $label, $fields)` | `repeatable` | `form.repeatable` |

`$options` è un array valore => etichetta. Senza opzioni la tendina ha solo la voce vuota. La voce vuota c’è anche quando le opzioni ci sono, salvo che esista già la chiave `''`. Il testo è `chikara::chikara.choose`.

`$fields` è una lista di `Field`. Un figlio il cui `can()` non passa non viene disegnato, né nel form né in scheda.

| Metodo | Effetto |
| --- | --- |
| `required()` | Attributo HTML `required` su input, select, data e money. Su `repeatable` la proprietà resta impostata e la vista non la usa. Le regole server stanno nella Form Request. |
| `can($ability)` | `null` o stringa vuota: il campo si vede. Altrimenti serve `$user->can($ability)`. Un permesso inesistente nasconde il campo. |

`visibleFields()` toglie i campi il cui permesso non passa. Quei campi non compaiono nel form, non compaiono in scheda, e il loro nome non entra nei dati passati a `create()` o `update()`.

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

`form.date` è un `<input type="date">`. Un `DateTimeInterface` diventa `Y-m-d`. Una stringa usa i primi 10 caratteri. Flatpickr non c’è.

`form.money` è un `<input type="text" inputmode="decimal">`. Non arrotonda e non aggiunge un simbolo: stampa il valore del modello o di `old()`.

`form.repeatable` disegna un blocco per riga. Il valore è un array di righe; se non è un array, non ci sono righe. Ogni riga è un array indicizzato col `name` del figlio. I nomi inviati sono `{campo}[{indice}][{figlio}]`. L’errore del figlio sta sulla chiave con i punti, `campo.indice.figlio`, e lo stesso vale per un input annidato dentro la riga. Aggiungi copia il template e sostituisce un segnaposto con l’indice successivo (`data-chikara-next`, che parte da zero o da `massimo indice + 1`). Rimuovi toglie quella riga e non rinumera le altre. Select2 non c’è: la riga nuova non reinizializza un widget.

Il salvataggio è un pulsante con menu. Il pulsante invia `after` con l’ultima azione scelta. Il menu elenca le tre azioni: sceglierne una la esegue e la ricorda nel browser, chiave `chikara-save-after`. La stessa scelta torna su ogni form di risorsa, in creazione e in modifica. Senza una scelta precedente il pulsante è «Salva e torna».

| Voce | `after` |
| --- | --- |
| Salva e torna | `index` |
| Salva e continua | `stay` |
| Salva e nuovo | `create` |

Annulla torna alla lista. I componenti registrati sono `form.input`, `form.select`, `form.date`, `form.money`, `form.repeatable` e `form.field`. `form.field` è il passaggio dal `Field` alla vista del type: il form della risorsa e la riga ripetibile passano da lì.

La scheda stampa `label` e il valore per ogni campo visibile. Una select stampa l’etichetta dell’opzione, se la chiave c’è, altrimenti il valore. Una data stampa `Y-m-d` quando il valore è un `DateTimeInterface` o una stringa che inizia con quella forma; un altro `DateTimeInterface` stampa `Y-m-d H:i:s`. Una riga ripetibile stampa, per ogni riga che è un array, etichetta e valore dei figli visibili. Gli altri tipi stampano il valore. Se l’update è consentito, mostra il link Modifica.

## Menu

Topbar e sidebar hanno ciascuna il proprio elenco. Una voce registrata in uno non compare nell’altro e non può essere spostata: la stessa istanza, o un suo figlio, passato all’altro menu solleva `InvalidArgumentException`. `Chikara::flush()` scioglie il legame. Il provider di Chikara lo chiama in `register()`, quindi le registrazioni stanno nel `boot` dell’applicazione.

`Chikara::topbar()` riempie la barra in alto. `Chikara::sidebar()` riempie la colonna a sinistra. `Chikara::menu()` è la topbar: il codice già scritto, e il blocco scritto da `chikara:resource`, continuano a usare quel metodo. `topbarItems()` e `menuItems()` ritornano la topbar. `sidebarItems()` ritorna la sidebar. Registrare due volte la stessa istanza nello stesso menu non la duplica.

`config('chikara.topbar')` e `config('chikara.sidebar')` decidono se la barra si disegna. Manca la chiave, oppure vale `null`: la barra c’è. `false` la nasconde e lascia le voci dov’erano. Spegnere entrambe lascia il contenuto e una striscia con tema, account e uscita. Il login, da ospite, non mostra né l’una né l’altra.

```php
Chikara::topbar(
    MenuItem::make('Magazzini')
        ->icon('building-warehouse')
        ->can('manage_warehouses')
        ->children(
            MenuItem::make('Elenco', fn () => route('chikara.warehouses.list'))->icon('list'),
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

Da `lg` in su la sidebar è una colonna di 16rem. Il bottone in fondo la comprime a 4.25rem: restano le icone, e la cella del logo si restringe con lei. La scelta resta in `localStorage` con chiave `chikara-sidebar-collapsed`. Compressa, il mouse o il focus su un’icona apre un riquadro con l’etichetta e, se la voce ha figli, il sottomenu. Sotto `lg` la compressione non si applica: la sidebar è un offcanvas e un bottone nella topbar la apre. Tema, account e uscita stanno nella topbar. Se la topbar è spenta e la sidebar è accesa, stanno in fondo alla sidebar.

## Lista nel browser

`chikara::resource.index` non ha un form di filtri sopra la tabella. La tabella porta i dati in `data-chikara-*`. DataTables viene inizializzato su `[data-chikara-table]`.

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
| `ajax` | URL `data` della risorsa |
| `responsive` | non impostato; l’estensione non è installata |

Il layout è `topStart: buttons`, `topEnd: search`, `bottomStart: info`, `bottomEnd: paging`. Non c’è il menu del numero di righe.

Lo stato salvato scrive `data.chikara = 6` e, se ci sono filtri, `data.chikaraFilters`. Al caricamento lo stato si tiene solo se quel valore è `6` e il numero di colonne salvate coincide con quelle della pagina. Uno stato di una versione precedente della tabella viene scartato.

I bottoni sono Copia, CSV, Excel, Stampa, Colonne. Se la tabella ha almeno un filtro di colonna, dopo Colonne c’è Azzera filtri. Svuota confronti e tendine e ridisegna la tabella. Non tocca la ricerca globale né l’ordinamento. Excel usa `window.JSZip`, assegnato in `chikara.js`. Copia, CSV ed Excel esportano le colonne visibili senza la classe `chikara-no-export`. La stampa esporta le visibili senza `chikara-no-print`. Il pdf non c’è.

Se almeno uno tra scheda, modifica e cancellazione è consentito, il JS aggiunge in coda la colonna Azioni. `data` è `id`, non è ordinabile né ricercabile, classi `text-end text-nowrap chikara-actions chikara-no-export chikara-no-print`. I bottoni stanno a destra. L’ordine è Scheda, Modifica, Elimina. Elimina è un form `POST` con `_method=DELETE` e il token CSRF. Il confirm usa `chikara::chikara.delete_confirm` («Eliminare questo record?»).

La lingua della tabella è italiana quando `document.documentElement.lang` inizia con `it`. Altrimenti usa le etichette inglesi di ricerca e bottoni. Le etichette del filtro di colonna in italiano sono: Contiene, Non contiene, Uguale, Diverso, Inizia con, Finisce con, Vuoto, Non vuoto.

## Login, account, errori, lingua

Login: email e password obbligatorie. Remember è il checkbox `remember`. Credenziali sbagliate: errore sul campo email con `chikara::chikara.auth.failed`.

Reset password: i metodi di Laravel `Password::sendResetLink` e `Password::reset`. Il messaggio di stato è la traduzione Laravel della costante ritornata dal broker. La password nuova usa `Password::defaults()` e la conferma.

Account: nome obbligatorio, email obbligatoria unica sulla tabella `users` ignorando l’utente corrente, password opzionale con conferma e `Password::defaults()`. La password vuota non viene riscritta. Il cast `hashed` del modello `User` hasha il valore assegnato.

Pagine 403, 404 e 419 del pannello: `Chikara\Exceptions\Renderer` le disegna con le view del pacchetto solo se il path è il prefisso del pannello e la richiesta non si aspetta JSON. Una `TokenMismatchException` diventa 419. Una `AuthorizationException` diventa 403. Le altre eccezioni HTTP usano il loro status, e il renderer interviene solo per 403, 404 e 419. Fuori dal prefisso, e per le richieste JSON, la risposta resta quella di Laravel.

Le stringhe del pannello stanno in `packages/chikara/lang/it/chikara.php` e `lang/en/chikara.php`, gruppo `chikara::chikara`. Il codice le legge con `__('chikara::chikara.chiave')`.

## Comando `chikara:resource`

Crea una risorsa a partire da una tabella già migrata. Non accetta argomenti: le domande arrivano una dopo l’altra.

| Domanda | Risposta |
| --- | --- |
| `Tabella` | Elenco numerato delle tabelle del database, su tre colonne. Si risponde con il numero o con il nome. |
| `Nome della risorsa` | Etichetta singolare, per esempio `Prova campi`. Diventa la classe `ProvaCampi`. |
| `Slug` | Segmento URL, minuscolo con trattini, per esempio `field-samples`. `login`, `password` e `account` sono riservati. Il titolo plurale del menu è lo slug reso leggibile: `Field Samples`. |
| `Serve la lista (DataTable)?` | Sì crea la DataTable, le rotte `data` e `list`, e la voce Elenco. |
| `Cosa serve del CRUD?` | Scelta multipla: Scheda, Crea, Modifica, Cancella. Spazio seleziona, invio conferma. Invio senza scelte non crea il CRUD. |

Se la lista è no e non si sceglie nessuna operazione, il comando non scrive nulla. Se si sceglie almeno un’operazione e la lista è no, la lista viene creata lo stesso: scheda, form e cancellazione tornano all’elenco.

Scheda crea la rotta `show` e i campi in sola lettura. Crea aggiunge `create`, `store` e la voce Aggiungi. Modifica aggiunge `edit` e `update`. Crea e modifica insieme usano la Form Request. Cancella aggiunge `delete` e, se la tabella ha `deleted_at`, anche `softDelete`. Se manca crea oppure modifica, il salvataggio che chiederebbe la pagina assente torna all’elenco.

I file, se non esistono già, sono `app/Models/{Classe}.php`, `app/DataTables/{Classe}DataTable.php`, `app/Http/Controllers/Admin/{Classe}Controller.php` e, con crea o modifica, `app/Http/Requests/{Classe}Request.php`. Le rotte si inseriscono nel gruppo autenticato di `routes/chikara.php`, con i path fissi prima di `{id}`. Il menu si aggiunge nella topbar, in `AppServiceProvider::boot`, con `Chikara::menu()`. Uno slug già presente nelle rotte, o un file già presente, ferma il comando prima di scrivere.

La chiave primaria, `created_at`, `updated_at` e `deleted_at` non diventano campi. `deleted_at` aggiunge `SoftDeletes` e, se si è scelta la cancellazione, la rotta `softDelete`. Una chiave primaria diversa da `id` viene dichiarata sul modello. Se la chiave non è autoincrement, il modello ha `$incrementing = false`.

Il permesso non viene impostato: `permission()` resta quello del controller base, quindi `null`, e la risorsa è aperta a chi è autenticato. `authorize()` della Form Request chiede solo un utente.

| Colonna | Campo | Regola |
| --- | --- | --- |
| `varchar`, `char` | `Field::text` | `string` e `max` pari alla lunghezza |
| `text` e `json` | `Field::text` | `string`, senza `max`. Non c’è un’area di testo. |
| interi, `year`, `tinyint` che non è `(1)` | `new Field(..., 'number')` | `integer` |
| `tinyint(1)` | `Field::select` con `0` → `No` e `1` → `Sì` | `boolean` |
| `decimal`, `numeric` | `Field::money` | `numeric`. Il cast è `decimal:{scala}`. |
| `float`, `double` | `Field::money` | `numeric`, senza cast |
| `date` | `Field::date` | `date`. Cast `date`. |
| `datetime`, `timestamp` | `new Field(..., 'datetime-local')` | `date`. Cast `datetime`. |
| `time` | `new Field(..., 'time')` | `date_format:H:i` |
| `enum` | `Field::select` con i valori dell’enum | `Rule::in` |
| `blob` e binari | ignorati | — |

Una colonna non nullable è `required`. Una nullable ha `nullable`. Il filtro segue il tipo della colonna: testo per `varchar`, `char`, `text` e `json`; numero per gli interi e per gli importi; data per `date`, `datetime` e `timestamp`; elenco per `tinyint(1)` e per gli `enum`, con le stesse opzioni del form. `time` non ha un filtro. Numero e data includono «Compreso tra».

Se manca almeno una fra scheda, crea, modifica e cancella, il controller consente solo `list` e le operazioni scelte. La lista non cerca le rotte assenti. Con tutte e quattro le operazioni il controller non sovrascrive `allows()`.

## Non implementato

Questi pezzi sono assenti. Una schermata non li simula dentro il proprio controller.

- Select2, ricerca ajax, Flatpickr nei form
- un filtro per le colonne `time`
- modifica in cella, azioni di massa, modal di create e update
- DataTables Responsive, FixedHeader, pdf
- effetto visivo di `responsivePriority`

`responsivePriority` si può già dichiarare. Il layout non cambia finché l’estensione non viene aggiunta di proposito.

## Esempio: magazzini

File dell’applicazione:

| File | Contenuto |
| --- | --- |
| `app/Models/Warehouse.php` | Tabella `warehouses`, chiave `warehouse_id`, `SoftDeletes`, fillable `warehouse_reference` e `warehouse_name`. |
| `app/DataTables/WarehouseDataTable.php` | Due colonne testuali, entrambe con filtro `text`. |
| `app/Http/Controllers/Admin/WarehouseController.php` | Slug, modello, DataTable, etichette, permesso, Form Request, campi, override che chiamano `parent`. |
| `app/Http/Requests/WarehouseRequest.php` | `authorize()` su `manage_warehouses`. Reference obbligatorio, nome obbligatorio fra 5 e 255 caratteri. |
| `routes/chikara.php` | Le nove rotte della tabella sopra, path fissi prima di `{id}`. |
| `app/Providers/AppServiceProvider.php` | Topbar: Magazzini, con icone, permesso `manage_warehouses`, ed Elenco e Aggiungi. Sidebar: Pannello. |

URL, con prefisso `admin`:

- lista `GET /admin/warehouses`
- JSON `GET /admin/warehouses/data`
- crea `GET /admin/warehouses/create` e `POST /admin/warehouses`
- scheda `GET /admin/warehouses/{id}`
- modifica `GET /admin/warehouses/{id}/edit` e `PUT /admin/warehouses/{id}`
- soft delete `DELETE /admin/warehouses/{id}/soft`
- hard delete `DELETE /admin/warehouses/{id}`

Il bottone Elimina della lista chiama il soft delete. Il record sparisce dalle query normali e conserva `deleted_at`. La rotta `delete` esiste e fa `forceDelete()`.

## Verifica

I test di questa schermata stanno in `tests/Feature/WarehouseScreenTest.php` e `tests/Feature/WarehouseIntegrationTest.php`. Usano `DatabaseTransactions` sul MySQL dell’ambiente, non `RefreshDatabase` e non sqlite. Il permesso `manage_warehouses` viene creato nel setup.

Un filtro di colonna, nei test, si manda come `columns[i][columnControl][search]` con `logic` `contains` e `type` `text`.

Il test dei permessi di colonna costruisce una `ResourceTable` anonima, senza toccare le colonne dei magazzini. L’utente senza ruolo `desk` e senza `manage_warehouses` non vede la colonna. Con il permesso, o con il ruolo, la vede. Il ruolo e il permesso vanno assegnati prima di chiamare `columns()`.
