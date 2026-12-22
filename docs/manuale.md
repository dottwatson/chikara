# Manuale Chikara

Chikara è il pannello. Il progetto Laravel è l’applicazione. Il pacchetto fornisce layout, login, menu, form, lettura di una DataTable e le azioni di una risorsa. Il progetto mette rotte, modelli, query, colonne, regole e nomi dei permessi nei punti di Laravel.

Questo manuale descrive il comportamento del codice in `packages/chikara`. L’esempio concreto è una schermata «note», inventata per il manuale. Un progetto, per esempio un CMS, consuma lo stesso pacchetto e sostituisce modello, Index, controller, rotte e permessi.

## Confine

Il pacchetto non conosce il dominio dell’applicazione. Il service provider non registra rotte: le espone `Chikara::routes()` e il progetto le richiama in `routes/chikara.php`. Non costruisce la query di una schermata. Richiede Yajra nel proprio `composer.json`, perché senza quei pacchetti la lista predefinita non si carica. Spatie resta dell’applicazione: i nomi dei permessi e il trait sull’utente li decide il progetto.

| Pezzo | Dove sta |
| --- | --- |
| Pacchetto `dottwatson/chikara`, namespace `Chikara` | `packages/chikara` |
| Rotte del pannello | `routes/chikara.php`, incluso da `routes/web.php` del progetto |
| Lista di una schermata | `app/Entities/{Nome}/Index.php`, classe che estende `Chikara\EntityIndex` |
| Pagine della schermata | `resources/views/{slug}/index.blade.php`, `create`, `edit`, `show` |
| Controller della schermata | `app/Http/Controllers/Entities/{Classe}/` |
| Regole di validazione | `Definition::scheme()` (attributi `manageable` con `validate()`) |
| Voci di menu | `config/menu/top.php` e `config/menu/sidebar.php`, letti all’avvio |
| Permessi e ruoli | Gate Laravel nel progetto; ruoli via `RoleChecker`; controlli pannello via `Access` |

Composer lo richiede come path repository con symlink. Il service provider è `Chikara\ChikaraServiceProvider` ed è scoperto da Composer.

In questo progetto i comandi Artisan, Pint e i test vanno con `/usr/bin/php8.4`. Il `php` di default della macchina è 8.3 e il lock dell’applicazione richiede PHP `>= 8.4.1`.

## Installazione su un progetto nuovo

Il progetto è un Laravel 13, con PHP che soddisfa `^8.3`, utenti e sessioni già migrati. Chikara non crea le tabelle dell'applicazione; con la migrazione del pacchetto crea solo `entity_attachments` e `entity_attachment_refs`. Il service provider `Chikara\ChikaraServiceProvider` si registra da Composer.

Finché il pacchetto sta in `packages/chikara`, Composer lo risolve con un repository `path`. Su un repository git pubblico si usa un repository `vcs` e un tag di versione.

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
composer require dottwatson/chikara
php artisan chikara:install
```

Composer installa anche `yajra/laravel-datatables-oracle`, `yajra/laravel-datatables-html` e `laravel/ai`, perché sono nel `require` del pacchetto. `chikara:install` pubblica `config/chikara.php` se manca, scrive `routes/chikara.php` con `Chikara::routes()` se manca, scrive `config/menu/top.php` e `config/menu/sidebar.php` se mancano, aggiunge `require __DIR__.'/chikara.php';` in `routes/web.php` se manca (salta il require se `web.php` o `bootstrap/app.php` carica già il pannello), e pubblica gli asset con il tag `chikara-assets` quando esiste la cartella `dist/` del pacchetto. Una seconda esecuzione non sovrascrive file già presenti. Con `--dry-run` stampa il piano senza scrivere. Il comando non modifica `bootstrap/app.php`, `vite.config.js` né `package.json`.

Spatie non viene installato dal comando. Gli stessi artefatti si pubblicano con `php artisan vendor:publish --tag=…` (`chikara-config`, `chikara-views`, `chikara-lang`, `chikara-routes`, `chikara-assets`).

### Configurazione

`chikara:install` copia `config/chikara.php` se il progetto non lo ha. Le chiavi che non si sovrascrivono restano quelle del pacchetto: prefisso `admin`, tema `light`, skin `neutral`. Nome e locale si impostano qui.

### Rotte

`Chikara::routes(?Closure $resources = null)` registra login, reset password, logout, dashboard, account, `chikara.relations` e, nella closure opzionale, le rotte delle risorse già dentro il gruppo autenticato. Middleware del gruppo: `web`, `Chikara\Http\Middleware\SetLocale`, poi ogni voce di `config('chikara.middleware')` (default array vuoto). Prefisso: `config('chikara.prefix')`. Sul gruppo vale `whereNumber('id')`: `{id}` accetta solo interi; un segmento non numerico è 404. Chiavi primarie non numeriche non sono supportate. Il gruppo autenticato usa `Chikara\Http\Middleware\Authenticate::middleware()` (guard da `config('chikara.auth.guard')`, `null` = guard di default dell’applicazione).

`chikara:install` scrive uno stub minimo:

```php
use Chikara\Chikara;

Chikara::routes(function (): void {
});
```

Il progetto include il file da `routes/web.php` con `require __DIR__.'/chikara.php';` (o un caricamento equivalente). I nomi di rotta del pacchetto sono tutti prefissati `chikara.`: `chikara.login`, `chikara.login.store`, `chikara.logout`, `chikara.dashboard`, `chikara.password.request`, `chikara.password.email`, `chikara.password.reset`, `chikara.password.update`, `chikara.account`, `chikara.account.update`, `chikara.relations`. Layout, link di reset (`ResetPassword::createUrlUsing`), redirect di login e logout, e `Authenticate::redirectTo()` usano questi nomi. Le rotte HTTP di una risorsa non si dichiarano a mano nel file: il direttorio comanda e `Chikara::routes()` le registra a runtime (path fissi prima di `{id}`, nomi `chikara.{slug}.{azione}`).

Il login usa il campo `email` (fisso). Il modello utente è quello del provider del guard scelto. `SetLocale` legge `locale` sull’utente solo se l’attributo esiste sul modello (Eloquent `hasAttribute` o proprietà pubblica).

A questo punto `GET /admin/login` mostra il login e, dopo l’accesso, `GET /admin` mostra il pannello. Topbar e sidebar sono accese. La topbar parte vuota in `config/menu/top.php`. La sidebar ha il link Pannello in `config/menu/sidebar.php`. Le altre voci si aggiungono lì, o con `chikara:entity`.

### Frontend

`packages/chikara/package.json` dichiara Bootstrap, jQuery, Select2, DataTables, Buttons, ColumnControl, JSZip e `@tabler/icons-webfont`. Il pacchetto compila il frontend con il proprio Vite: `packages/chikara/vite.config.js` elenca come input `resources/css/chikara.css`, `resources/js/chikara.js`, `resources/css/datatables.css`, `resources/js/datatables.js`, `resources/css/bootstrap.css` e ogni file `.css` in `resources/css/skins/`; `npm run build` nella cartella del pacchetto scrive `packages/chikara/dist/` e `dist/manifest.json`.

Il progetto ospite non aggiunge quegli entry al proprio `vite.config.js`. `chikara:install` pubblica con il tag `chikara-assets` quando esiste `dist/`; si ripete con `php artisan vendor:publish --tag=chikara-assets`, che copia `dist/` in `public/vendor/chikara`.

`Chikara\Support\Assets` legge `public/vendor/chikara/manifest.json` (cache in memoria per processo). Se manca il file, il JSON non è valido o un’entry richiesta non c’è, solleva `RuntimeException` con messaggio che indica `php artisan vendor:publish --tag=chikara-assets`. Gli URL pubblici passano da `asset('vendor/chikara/…')`.

Il layout `chikara::layouts.panel` emette `Assets::render([Assets::PANEL_STYLE, Assets::PANEL_SCRIPT])` (shell, menu, form, Flatpickr, jQuery, plugin Select2). `<x-chikara.table>` riceve la classe adapter e include la vista che quella classe dichiara con `view()`. La vista DataTables aggiunge `Assets::render([Assets::TABLE_STYLE, Assets::TABLE_SCRIPT])`. La vista statica, quando la colonna Azioni è attiva, aggiunge solo `Assets::render([Assets::TABLE_SCRIPT])` (conferma Elimina e handler `data-chikara-delete`) e `data-chikara-confirm` sulla tabella; senza azioni di riga non carica lo script tabella. Login, dashboard e form non caricano DataTables. Un layout custom che estende `chikara::layouts.panel` non deve includere gli entry DataTables. Lo script inline in testa al layout riceve l’attributo `nonce` solo se il container espone `csp-nonce` come stringa non vuota; senza binding l’attributo non c’è.

### Permessi

Dentro il pannello, `Chikara\Support\Access` è il motore per permesso, ruolo e superadmin. `Chikara\Support\Allowable` è il trait che dà al `$this` la verifica: `allowAny()`, `allowAll()`, `allowUntil()` e `isSuperadmin()` restituiscono un booleano. Non sostituisce Laravel Gate e non estende Gate. I permessi restano ability Gate: `Access::permission()` concede prima un ruolo in `config('chikara.superadmin_roles')`, altrimenti chiede `Gate::forUser($user)->check($ability)` (lo stesso esito di `$user->can($ability)` quando Gate risponde per quell’utente). `Access::define(string $ability, callable|array $callback)` registra un’ability con `Gate::define()`. I ruoli non sono ability Gate: `Access::role()` e `Access::anyRole()` passano da `RoleChecker`.

`Chikara\Support\RoleChecker` espone `hasRole(?Authenticatable $user, string $role): bool`. Il binding predefinito è `HasRoleChecker` (`ChikaraServiceProvider`): chiama `hasRole()` sul modello se il metodo esiste. Utente nullo, metodo assente, ruolo vuoto o ruolo sconosciuto → negato (nomi ruolo sconosciuti non interrompono la pagina). Il pacchetto non importa Spatie. Per ACL custom si ribinde `RoleChecker::class`; per i permessi il progetto risponde a Gate (Spatie, policy, AD, ecc.). Senza un modo di verificare i ruoli sul modello, i controlli ruolo del pannello restano negati; i permessi continuano a funzionare via Gate.

Superadmin è regola di pannello, non un `Gate::before` globale: `config('chikara.superadmin_roles')` (default `['developer']`). `Access::superadmin()` verifica quei nomi tramite `RoleChecker`. Chi passa superadmin supera ogni controllo del pannello (operazioni `EntityScreen`, colonne, menu, embed `allowAny()` / `allowAll()` / `allowUntil()`, assistente con `ai.permission`). Lista vuota in config: nessun bypass superadmin. Il pacchetto non crea né assegna i ruoli.

API pubblica di `Access` (utente nullo → negato; superadmin passa `permission()` e `role()`):

| Metodo | Effetto |
| --- | --- |
| `define(string $ability, callable\|array $callback): void` | `Gate::define` |
| `permission(?Authenticatable $user, string $ability): bool` | Ability vuota → negato |
| `role(?Authenticatable $user, string $role): bool` | Ruolo vuoto → negato |
| `superadmin(?Authenticatable $user): bool` | Uno dei ruoli in `superadmin_roles` |
| `anyPermission(?Authenticatable $user, array $abilities): bool` | OR tra ability |
| `anyRole(?Authenticatable $user, array $roles): bool` | OR tra ruoli |
| `allPermission(?Authenticatable $user, array $abilities): bool` | AND tra ability. Lista vuota → negato |
| `allRole(?Authenticatable $user, array $roles): bool` | AND tra ruoli. Lista vuota → negato |
| `allowsPermission(?string $ability): bool` | Utente corrente del guard Chikara; ability `null` o `""` → consentito |

`Allowable` chiede `Access`. Utente omesso: utente del guard Chikara. `user: null`: ospite. `allowAny()`: permessi e ruoli in OR; entrambe le liste assenti: negato. `allowAll()`: ogni permesso e ogni ruolo nominati; entrambe le liste assenti: negato. `allowUntil()`: liste assenti: consentito, anche per l’ospite; altrimenti `allowAny()`. `isSuperadmin()`: ruolo in `superadmin_roles`. `allowDeclared()` esegue uno di quei quattro controlli per nome. Negazione: `!allowAny()` / `!allowAll()`. Il chiamante sceglie il comportamento sul booleano (`abort_unless`, nascondere una voce, altro). Un controller custom usa il trait così: `abort_unless($this->allowAny(permissions: 'cashdesk'), 403)`. Superadmin di pannello passa `allowAny()` e `allowAll()`.

`Chikara\Support\OperationGate` resta il dispatcher delle operazioni Screen. Ogni `EntityScreen` espone `canList`, `canShow`, `canCreate`, `canStore`, `canEdit`, `canUpdate`, `canInline`, `canDelete`, `canSoftDelete`. Il default usa `$this->allowAny()` sul nome `{slug}_entity_{operazione}` in snake (`soft_delete` per `softDelete`, `inline` per la cella). `canStore` delega a `canCreate` salvo override; `canUpdate` delega a `canEdit` salvo override. `canInline` non segue `canEdit`.

Colonne `see()` e azioni di lista usano `allowUntil()` sull’utente corrente. Ability `null` → consentito. Menu, colonne manuali, embed e assistente passano da `Allowable` / `Access`.

Il middleware `Chikara\Http\Middleware\Authenticate` e `config('chikara.gate')` usano Laravel `can:` sul gruppo autenticato di `Chikara::routes()` come prima: non passano da `Access`. Nel pannello, un controller o un middleware custom usa `Allowable`.

Spatie non è richiesto dal pacchetto. Si aggiunge quando il progetto vuole permessi e ruoli in database con il pacchetto Spatie:

```sh
composer require spatie/laravel-permission
php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"
php artisan migrate
```

In questo magazzino il modello `User` usa `Spatie\Permission\Traits\HasRoles`; il `HasRoleChecker` predefinito basta: non serve un adapter Spatie nell’app. Senza Spatie (o senza `hasRole()` sul modello) i controlli ruolo del pannello negano; `Illuminate\Foundation\Auth\User` espone comunque `can()` tramite `Authorizable`, quindi Gate e `can*` entity funzionano se il progetto registra le ability.

`php artisan chikara:permissions` elenca in tabella i nomi dedotti dal direttorio (`bootstrap/chikara-entities.php`), ciascuno accanto allo slug dell’entity; non crea righe né parla con Spatie. Assegnare i nomi resta dell’applicazione.

### Schermata iniziale

La lista e il form non arrivano con l’installazione. Il progetto aggiunge modello, `{Classe}Entity` in `app/Entities` (con `Index` che estende `EntityIndex`), i controller in `app/Http/Controllers/Entities/{Classe}/`, le viste in `resources/views/{slug}/`, rotte `chikara.{slug}.*` e, se serve, la voce di menu. L’esempio completo è la sezione «Esempio: note».

## Dipendenze

`packages/chikara/composer.json` richiede `php` `^8.3`, `laravel/framework` `^13.0`, `dottwatson/cli-render-md` `^1.0`, `laravel/ai` `^1.6` (lock del pacchetto: `v1.6.0`), `yajra/laravel-datatables-oracle` `^13.0` e `yajra/laravel-datatables-html` `^13.0`. Non c’è `laravel/converse` né un frontend Vue, React o Inertia per l’assistente. Non ha campo `version` né sezione `suggest`. `chikara:man` usa `cli-render-md` per disegnare il capitolo nel terminale.

`DatatablesAdapter` importa le classi Yajra: il motore predefinito funziona appena si installa il pacchetto. Un’altra classe che implementa solo `Chikara\Http\Lists\Engine` senza `DatatablesAdapter` non usa quei import. Il tetto righe per pagina è `config('chikara.tables.max_length')` (default `100`): vale per l’ajax DataTables e per `StaticAdapter`, indipendentemente dalla config di Yajra nel progetto.

Il `composer.json` del progetto richiede `spatie/laravel-permission` `^8.5` quando usa permessi Spatie in database.

In questo progetto l’utente usa `HasRoles` di Spatie; Chikara usa `HasRoleChecker` e non importa Spatie. Senza `hasRole()` sul modello, i controlli ruolo del pannello (menu, colonne, embed) negano; `$user->can()` resta quello di Laravel Gate.

Il frontend sta nel pacchetto: `packages/chikara/package.json` richiede Bootstrap 5, jQuery, Select2, DataTables 3, Buttons, ColumnControl, JSZip e `@tabler/icons-webfont`. Il progetto non li ridichiara per servire il pannello: usa gli asset pubblicati in `public/vendor/chikara` tramite `Chikara\Support\Assets`, senza compilare gli entry Chikara nel proprio Vite.

Le chiavi del manifest seguono i path sorgente (`resources/css/chikara.css`, `resources/js/chikara.js`, `resources/css/datatables.css`, `resources/js/datatables.js`, `resources/css/bootstrap.css`, `resources/css/skins/{nome}.css`). Il layout del pannello richiede `PANEL_STYLE` e `PANEL_SCRIPT`; la vista DataTables richiede `TABLE_STYLE` e `TABLE_SCRIPT`; la vista statica con colonna Azioni richiede solo `TABLE_SCRIPT`.

`packages/chikara/resources/js/jquery.js` importa il pacchetto npm `jquery`, assegna `window.$` e `window.jQuery` ed è il primo import sia di `chikara.js` sia di `datatables.js`. Il bundle Vite del pacchetto condivide lo stesso modulo jQuery: una sola istanza in pagina, non un secondo caricamento di jQuery. `chikara.js` registra Select2 4.2.0 subito dopo (`select2(window, window.jQuery)`); subito dopo la registrazione il default del plugin è `theme: 'bootstrap-5'`, quindi `.select2()` senza opzioni usa quel tema. In `chikara.css` resta il CSS stock di Select2 ed è importato il CSS di `select2-bootstrap-5-theme`. Gli override su `.select2-container--bootstrap-5` usano le variabili Bootstrap (carattere, raggio, bordo, colori), anche per il dropdown appeso al `body`, così il controllo non resta sulle misure fisse del tema. Sfondo, padding e focus arrivano da `--chikara-input-bg`, `--chikara-input-padding-y`, `--chikara-input-padding-x`, `--chikara-input-focus-border` e `--chikara-input-focus-shadow` quando la skin le pubblica; altrimenti lo sfondo è `--bs-body-bg` e il padding resta quello di Bootstrap. Clean le pubblica: i suoi `.form-control` usano `--bs-secondary-bg`, un padding proprio e nessun anello di focus. Con `data-bs-theme='dark'` restano freccia e pulsante di clear, disegnati dal tema con un SVG a colore fisso. Se `document.documentElement.lang` inizia con `it` (stesso criterio di `calendar.js` e delle etichette DataTables), il default del plugin è `language: 'it'` con `select2/dist/js/i18n/it`; altrimenti resta l’inglese. Il pacchetto non chiama `.select2()` sulle select: switch, filtri e select nativi restano com’è; chi ne ha bisogno invoca `.select2()` sulla propria select, con `$.fn.select2` già presente sulle pagine del layout. DataTables 3 registra `$.fn.DataTable` nel momento in cui `datatables.js` viene valutato.

L’assistente AI nel pannello è solo Blade, CSS in `chikara.css` e JavaScript in `resources/js/chikara.js` (`mountChikaraAssistant` sul layout autenticato). Non aggiunge entry Vite separati né dipendenze npm dedicate.

Il build del pacchetto include anche `resources/css/bootstrap.css` e ogni skin in `resources/css/skins/`; le URL compaiono nel manifest pubblicato e il layout ne collega una sola per pagina. `chikara.css` non importa un Bootstrap completo: per le skin studio e Bootswatch il foglio della skin fa da Bootstrap; per `neutral` il head carica Bootstrap dal manifest e il supplemento `neutral.css`.

## Configurazione

Il pacchetto unisce `packages/chikara/config/chikara.php` sulla chiave `chikara`. L’applicazione può pubblicare il file con il tag `chikara-config`. In questo progetto `config/chikara.php` è la copia pubblicata: stesse chiavi del pacchetto, con `locale` `it`.

Le view si pubblicano con `php artisan vendor:publish --tag=chikara-views` (opzione `--force` per sovrascrivere). Finiscono in `resources/views/vendor/chikara` e da lì hanno la precedenza sul pacchetto. Le pagine Screen stanno in `resources/views/{slug}/` e si modificano lì. Le traduzioni usano il tag `chikara-lang` (`lang/vendor/chikara`). Lo stub rotte usa `chikara-routes`.

| Chiave | Default del pacchetto | Effetto |
| --- | --- | --- |
| `name` | `APP_NAME` oppure `Chikara` | Nome nel titolo e accanto al logo. Con topbar e sidebar, sta nella cella a sinistra, larga come la sidebar. |
| `gate` | `null` | Nome di ability Laravel sul gruppo già autenticato. `null` o non stringa: solo `Chikara\Http\Middleware\Authenticate`. Stringa non vuota dopo `trim`: `Authenticate::middleware()` aggiunge `can:{nome}` allo stesso gruppo. Stringa vuota o solo spazi: come `null`, senza `can:`. |
| `middleware` | `[]` | Middleware aggiuntivi nel gruppo di `Chikara::routes()`, dopo `web` e `SetLocale`. Se il valore non è un array, si tratta come array vuoto. |
| `prefix` | `admin` | Prefisso URL del gruppo registrato da `Chikara::routes()`. |
| `locale` | `null` | Lingua del pannello quando l’utente non ne ha una valida sull’account. `SetLocale` legge l’attributo `locale` del modello utente solo se esiste; il valore deve rispettare `^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})?$`. Altrimenti prova questa chiave con lo stesso controllo. Se nessuna è valida, il middleware non cambia la locale dell’applicazione. Date, ore e numeri delle colonne senza `render` proprio seguono la locale attiva tramite Intl. Un `render` resta com’è. Il valore salvato, filtri e ordinamento restano nel formato macchina. |
| `auth.guard` | `null` | Nome guard Laravel per login, logout e middleware autenticato. `null` o stringa vuota: guard di default. Il campo di login resta `email`. |
| `tables.max_length` | `100` | Massimo di righe per pagina lista. In ajax DataTables `length` `-1` o superiore al tetto diventa il tetto; `StaticAdapter` applica lo stesso limite sulla query. |
| `theme` | `light` | Preferenza tema quando `localStorage.chikara-theme` manca o non è uno tra `light`, `dark` e `system`. Valori ammessi: gli stessi tre. Il layout espone il valore su `<html>` come `data-default-theme` (fallback interno `light` se la chiave manca). Se nemmeno `data-default-theme` è valido, la preferenza diventa `system` e `data-bs-theme` segue `prefers-color-scheme`. |
| `superadmin_roles` | `['developer']` | Nomi ruolo che passano ogni controllo **del pannello** via `Access::superadmin()` (non un hook Gate globale). Solo stringhe non vuote; altra forma in config → lista vuota e nessun bypass. Il pacchetto non crea i ruoli. |
| `skin` | `neutral` | Skin di partenza se il browser non ha `localStorage.chikara-skin`. |
| `logo` | `null` | URL del logo in tema chiaro. |
| `logo_dark` | `null` | URL del logo in tema scuro. Se manca, si usa `logo`. |
| `topbar` | `true` | Disegna la barra in alto. `false` la toglie. Le voci restano registrate. |
| `sidebar` | `true` | Disegna la colonna a sinistra. `false` la toglie. Le voci restano registrate. |
| `log.enabled` | `true` | Accende il canale di log del pacchetto. `false` lo spegne (handler nullo, vedi sotto). Valore letterale nel config del pacchetto, non env. |
| `log.retention` | `14` | Numero di file giornalieri tenuti quando il log è attivo. Intero letterale nel config del pacchetto, non env. |
| `log.level` | `debug` | Livello del canale `chikara` quando il pacchetto registra il canale. Usato anche da `Chikara::log()`. |
| `table` | `Chikara\DataTables\DatatablesAdapter::class` | Adapter di lista quando `Screen::listing()` è `null`. L'`index()` generato e `rows()` lo leggono tramite `tableAdapter()`. Il controller indice può sostituirlo con `tableAdapter()`. |
| `screens` | `null` | Elenco di cartelle o class-string `Screen` usato solo da `chikara:refresh`. `null` equivale a `[app_path('Entities')]`. Slug duplicato o voce che non è una `Screen` istanziabile solleva `InvalidArgumentException`. |
| `entities` | `null` | Percorso del direttorio. `null` è `bootstrap/chikara-entities.php`. Lo legge e lo scrive solo `EntitiesDescriptor`. |
| `attachments.disk` | `public` | Disco Laravel che riceve il file permanente quando la sottoclasse di `EntityAttachment` non sovrascrive `disk()`. Stringa vuota o chiave assente: stesso effetto di `public`. La bozza Ajax resta sempre sul disco `local`, indipendente da questa chiave. |
| `attachments.chunk` | `1048576` | Pezzo in byte quando lo slot non sovrascrive `chunkBytes()` (`null`). Default 1 MiB se la chiave manca o non è un intero ≥ 1 (stringa solo cifre accettata). Il valore effettivo in upload è `EntityAttachment::chunk()`, che può ridurlo rispetto a `upload_max_filesize` e `post_max_size`. Copiabile in `config/chikara.php` dell’app. |
| `ai.enabled` | `false` (env `CHIKARA_AI_ENABLED`, letto solo in `config/chikara.php` con `filter_var(..., FILTER_VALIDATE_BOOLEAN)`) | `true`: pulsante assistente in barra strumenti, offcanvas nel layout autenticato, rotte `chikara.ai.*` nel gruppo autenticato. `false` o assente: nessun pulsante, rotte non registrate (404 su quei path). |
| `ai.permission` | `null` (env `CHIKARA_AI_PERMISSION`) | Ability controllata con `Access` / `Allowable`. Vuota o assente: ogni utente autenticato usa l’assistente. Valorizzata: pulsante, offcanvas e rotte solo se l’ability passa; altrimenti UI nascosta e rotte 403. Superadmin (`chikara.superadmin_roles`) passa. In questa applicazione `App\Providers\AppServiceProvider` imposta `assistant`. |
| `ai.profile` | `null` (env `CHIKARA_AI_PROFILE`) | Classe che implementa `Chikara\Ai\Contracts\Profile`. Vuota: `Chikara\Ai\DefaultProfile`, che legge `ai.instructions`. Una classe che non implementa il contratto solleva `InvalidArgumentException`. In questa applicazione `App\Providers\AppServiceProvider` imposta `App\Ai\AssistantProfile`. |
| `ai.instructions` | stringa da env `CHIKARA_AI_INSTRUCTIONS` con default nel file di config del pacchetto | System prompt di `DefaultProfile`. Stringa vuota o non stringa: fallback breve in codice. Con un profile impostato, il system prompt è `Profile::instructions()` e questa chiave non viene letta. |

`Chikara::aiEnabled()` restituisce `(bool) config('chikara.ai.enabled')`. Stesso criterio usato da rotte e `Chikara::packageRouteNames()`. `Chikara::aiAllowed()` è vero solo se l’assistente è acceso e, se `chikara.ai.permission` è valorizzato, l’utente corrente passa `Access::allowsPermission()`. Layout usa `aiAllowed()`. `AuthorizeAssistant` usa `Allowable::allowAny()`.

Il direttorio è un file PHP committato, una voce per slug. La presenza della chiave è l'esistenza dell'entità. `Screens::map()` legge quel file e non scorre le cartelle: se il file manca, la lettura solleva `InvalidArgumentException`. `php artisan chikara:refresh` ricostruisce il file dalle classi `Screen` che `Screens::discover()` trova nei percorsi di `config('chikara.screens')` e dalle classi operazione e controller sul disco; non legge `routes/chikara.php`. `chikara:entity edit` legge la voce dello slug e la riscrive; `chikara:entity remove` la toglie. Nessuno dei due comandi è agganciato a `optimize`.

All’avvio `ChikaraServiceProvider::boot()` chiama `Chikara\Logging\Channel::register()`. Se l’applicazione ha già definito `logging.channels.chikara` come array in config, il pacchetto non lo sovrascrive. Altrimenti registra il canale: con `chikara.log.enabled` a `true` (default) driver `daily`, path `storage/logs/chikara.log`, livello da `chikara.log.level` (default `debug`), `days` da `chikara.log.retention` (default `14`). Con `chikara.log.enabled` a `false` il canale esiste comunque e scarta i messaggi con `NullHandler` di Monolog, oppure con driver `null` dedicato solo se l’applicazione non ha già un creator globale per il driver `null` — così non serve un driver `null` globale in `config/logging.php`.

La classe `Chikara` espone cinque metodi statici che scrivono sul canale già registrato (`Chikara\Logging\Channel::NAME`, valore `chikara`), equivalenti a `Log::channel('chikara')` con il livello indicato:

- `Chikara::logDebug(string|\Stringable $message, array $context = []): void` — livello `debug`
- `Chikara::logInfo(string|\Stringable $message, array $context = []): void` — livello `info`
- `Chikara::logWarning(string|\Stringable $message, array $context = []): void` — livello `warning`
- `Chikara::logError(string|\Stringable $message, array $context = []): void` — livello `error`
- `Chikara::log(string|\Stringable $message, array $context = []): void` — livello preso da `logging.channels.chikara.level`; se la chiave manca, il fallback è `debug`. Oggi il canale attivo ha livello `debug` (come sopra).

Con `chikara.log.enabled` a `false` i metodi chiamano comunque il canale spento: non scrivono file e non lanciano eccezioni, come `Log::channel('chikara')`.

Logo e nome stanno nel config. La skin non li contiene.

### Skin

La skin è il CSS di Bootstrap. Il tema chiaro/scuro sta sopra, con `data-bs-theme`.

L’elenco delle skin con CSS nel manifest è statico in `Chikara\Support\Skin`: `compiled()` unisce `neutral`, le costanti `STUDIO` e `BOOTSWATCH`; `choices()` ripete quell’elenco e aggiunge `config('chikara.skin')` se il nome non c’è già. `stylesheets()` costruisce le URL con `Assets::url()` sul manifest pubblicato, senza leggere la cartella skin a ogni richiesta.

Nel pacchetto, `resources/css/skins/` tiene i sorgenti CSS. `neutral.css` è solo la palette (colori, navbar, sidebar) e si carica dopo Bootstrap.

Quattordici skin studio sono compilate nel pacchetto, sopra Bootstrap 5.3, con chiaro e scuro nello stesso foglio. Nel select stanno subito dopo Neutral. Clean riprende palette, carattere e misure di base del tema Dhonu: Momo Trust Sans a 13px, primary blu, raggio 0.5rem, card bianche con un'ombra leggera. Il danger resta il rosso `#e74c5c`. Le altre tredici sono volutamente sobrie: un accento, grigi della stessa temperatura, angoli stretti, niente ombre, e un carattere proprio: Quill (bianco e nero, Source Serif 4), Quartz (Inter), Inkwell (IBM Plex Sans), Ledger (Source Sans 3), Harbor (Libre Franklin), North (Manrope), Mist (Karla), Atelier (Outfit), Grove (Nunito Sans), Vellum (Literata), Linen (Figtree), Cedar (Bitter), Parchment (Libre Baskerville). Le fonti Sass stanno in `resources/scss/skins/` e si ricompilano con `node packages/chikara/resources/scss/build-skins.mjs`. `clean.scss` è scritto a mano: lo script lo compila e non lo rigenera.

Le altre diciotto sono i temi Bootswatch 5.3.8, MIT, gli stessi della galleria di bootstrap.build: Superhero, Materia, Journal, Solar, Sandstone, Cerulean, Cyborg, Slate, United, Lumen, Pulse, Simplex, Cosmo, Flatly, Litera, Sketchy, Spacelab, Minty. Ognuna, studio o Bootswatch, è un `bootstrap.css` intero e sostituisce il foglio di Bootstrap. Cyborg, Slate, Solar e Superhero restano scuri anche col tema chiaro, perché la loro palette chiara è già scura. Le skin studio e le altre Bootswatch passano al scuro se l’utente sceglie il tema scuro, o il tema di sistema con OS in modalità scura.

Lo script in testa al layout riceve la mappa da `Skin::stylesheets()`, legge `localStorage.chikara-skin` e, se manca, `config('chikara.skin')`. Scrive i `<link>` della skin prima del disegno. Per `neutral` i link sono due: Bootstrap e `neutral.css`. Il select Skin in `layouts/partials/tools.blade.php` enumera `Skin::choices()`, accanto al selettore tema salva la scelta e cambia il foglio senza ricaricare la pagina. La topbar usa `--bs-primary` della skin attiva. La sidebar usa lo stesso colore, scurito. Il testo delle barre è bianco, oppure il contrasto calcolato sul colore della skin. Cambiare skin cambia le barre, non solo la pagina.

Un nome fuori da `Skin::compiled()` può usare variabili CSS da file PHP: il pacchetto cerca prima `resources/chikara/skins/{nome}.php` nell’applicazione, poi `packages/chikara/resources/skins/{nome}.php`. Il file ritorna chiavi `light` e `dark`. In `stylesheets()` quel nome ha `php: true`; il layout stampa il risultato di `Skin::css()` in `<style id="chikara-php-skin">` e lo tiene attivo solo quando la scelta è quel nome. Con una skin in `compiled()`, `Skin::css()` restituisce stringa vuota e il blocco PHP resta disabilitato. `neutral.php` ripete i valori di `neutral.css` per chi vuole copiarli; con la skin `neutral` il pannello usa il CSS compilato, non il PHP.

### Tema

Il selettore tema sta in `layouts/partials/tools.blade.php`, nella barra strumenti accanto al select skin. Tre pulsanti icona Tabler con attributo `data-chikara-theme`: sole (`ti-sun`) per `light`, luna (`ti-moon`) per `dark`, desktop (`ti-device-desktop`) per `system`. Il contenitore ha `role="group"` e `aria-label` da `__('chikara::chikara.theme')` (chiave `theme` nelle traduzioni del pacchetto, con `theme_light`, `theme_dark` e `theme_system` sulle singole icone). La modalità scelta ha `aria-pressed="true"`; le altre `false`. Al click, `chikara.js` salva in `localStorage` con chiave `chikara-theme` uno tra `light`, `dark` e `system`, poi aggiorna `data-bs-theme` e `aria-pressed`. Se lo storage è bloccato, tema e pulsanti si aggiornano comunque senza persistere.

Su `document.documentElement`, `data-bs-theme` riceve solo `light` o `dark`, mai la stringa `system`. Con preferenza `light` o `dark` si usa quel valore. Con `system` si risolve con `window.matchMedia('(prefers-color-scheme: dark)')`: `dark` se corrisponde, altrimenti `light`.

Lo script inline in testa a `chikara::layouts.panel` applica skin, tema e sidebar compressa prima del primo paint. Legge `data-default-theme` su `<html>` (da `config('chikara.theme', 'light')`). Se `localStorage.chikara-theme` è `light`, `dark` o `system`, quella è la preferenza; altrimenti si usa `data-default-theme` quando è uno dei tre valori; se non lo è, la preferenza è `system`. Imposta subito `data-bs-theme` al valore risolto. Un listener su `change` dello stesso media query aggiorna `data-bs-theme` solo mentre la preferenza corrente resta `system`. Dopo il caricamento del bundle, `chikara.js` ripete la stessa regola di preferenza e sincronizza i pulsanti.

## Rotte

Il progetto carica `routes/chikara.php` da `routes/web.php` (o da un altro bootstrap che il progetto sceglie). Dentro il file si chiama `Chikara::routes()`: middleware `web`, `SetLocale`, `config('chikara.middleware')`, prefisso `chikara.prefix`, vincolo numerico su `{id}`. La closure opzionale registra solo rotte che non sono operazioni di entità (ricerche Ajax, schede custom, gruppi con middleware propri). Nel gruppo autenticato, dopo le rotte del pacchetto e quella closure, `EntityRoutes::register()` legge il direttorio (`EntitiesDescriptor`) e registra a runtime le rotte `chikara.{slug}.*` verso i controller generati sotto `App\Http\Controllers\Entities\`. Se una operazione è nel direttorio ma manca il controller corrispondente, l’avvio solleva `InvalidArgumentException` in italiano. `routes/chikara.php` non contiene blocchi `@chikara` per le entità: `chikara:entity` non scrive né ritira rotte lì. `create` e `edit` aggiornano classi, menu e direttorio; `remove` toglie i file e la voce. Una rotta custom nella closure si protegge con middleware che chiama `OperationGate::authorize(NoteEntity::class, 'edit')` (o l’operazione che quella rotta deve rispettare).

Un’operazione è «presente» se compare in `operations` della voce del direttorio: all’avvio viene registrata la rotta con lo stesso nome di prima. `list` richiede `index` e/o `rows`; `create` e `store` sono distinte come permessi ma nascono insieme col CRUD; `edit` e `update` compongono la scheda di modifica; `inline` è la cella in lista e non segue la scheda; `delete` e `soft-delete` (metodo controller `softDelete`) e `show` seguono le rispettive rotte.

Ospite (`RedirectIfAuthenticated` sul sotto-gruppo):

| Metodo e path | Azione | Nome |
| --- | --- | --- |
| `GET login` | `SessionController@create` | `chikara.login` |
| `POST login` | `SessionController@store` | `chikara.login.store` |
| `GET password/forgot` | `PasswordController@request` | `chikara.password.request` |
| `POST password/forgot` | `PasswordController@email` | `chikara.password.email` |
| `GET password/reset/{token}` | `PasswordController@reset` | `chikara.password.reset` |
| `POST password/reset` | `PasswordController@update` | `chikara.password.update` |

Autenticato (`Authenticate::middleware()`):

| Metodo e path | Azione | Nome |
| --- | --- | --- |
| `POST logout` | `SessionController@destroy` | `chikara.logout` |
| `GET /` | `DashboardController@index` | `chikara.dashboard` |
| `GET account` | `AccountController@edit` | `chikara.account` |
| `PUT account` | `AccountController@update` | `chikara.account.update` |
| `GET relations/{screen}/{column}` | `RelationController` | `chikara.relations` |
| `POST attachments/{draft}` | `AttachmentController@upload` | `chikara.attachments.upload` |
| `PUT attachments/{draft}/order` | `AttachmentController@order` | `chikara.attachments.order` |
| `PATCH attachments/{draft}/items/{item}` | `AttachmentController@meta` | `chikara.attachments.meta` |
| `DELETE attachments/{draft}/items/{item}` | `AttachmentController@destroy` | `chikara.attachments.destroy` |
| `GET attachments/{draft}/items/{item}` | `AttachmentController@download` | `chikara.attachments.download` |
| `GET attachments/files/{attachment}` | `AttachmentController@file` | `chikara.attachments.file` |

Con `chikara.ai.enabled` vero, nel gruppo autenticato si aggiungono le rotte dell’assistente (tabella nella sezione [Assistente AI](#assistente-ai)), dietro `AuthorizeAssistant`. Con l’assistente spento non si registrano: stesso path, 404. Con permesso configurato e utente senza ability: 403. I quattro nomi `chikara.ai.*` entrano in `Chikara::packageRouteNames()` solo quando sono registrati; `chikara:doctor` li controlla in quel caso.

Il segmento `{attachment}` sulla rotta file è vincolato numerico (`whereNumber('attachment')`). Il segmento `{draft}` non è `{id}`: il vincolo `whereNumber('id')` del gruppo non lo tocca. `{item}` è l’id locale della voce nel JSON della bozza (uuid per upload nuovi, id derivato per righe già permanenti).

`Authenticate` su richiesta ajax o `expectsJson()` risponde JSON `401` senza redirect; le altre richieste vanno a `route('chikara.login')`. Il JS del pannello, su `401`, manda il browser a `route('chikara.login')`.

Il login riuscito rigenera la sessione e va a `redirect()->intended(route('chikara.dashboard'))`. Il logout invalida la sessione, rigenera il token e torna a `route('chikara.login')`.

### Rotte di una risorsa

Per lo slug `notes` i nomi sono `chikara.notes.{azione}`. I path fissi stanno prima di `{id}` anche in registrazione runtime.

| Metodo e path | Controller | Nome |
| --- | --- | --- |
| `GET` o `POST {slug}/rows` | `{Classe}IndexController@rows` | `chikara.{slug}.rows` |
| `GET {slug}` | `{Classe}IndexController@index` | `chikara.{slug}.index` |
| `GET {slug}/create` | `{Classe}CreateController@create` | `chikara.{slug}.create` |
| `POST {slug}/store` | `{Classe}CreateController@store` | `chikara.{slug}.store` |
| `GET {slug}/edit/{id}` | `{Classe}EditController@edit` | `chikara.{slug}.edit` |
| `PUT` o `PATCH {slug}/update/{id}` | `{Classe}EditController@update` | `chikara.{slug}.update` |
| `PATCH {slug}/inline/{id}` | `{Classe}EditController@inline` | `chikara.{slug}.inline` |
| `DELETE {slug}/soft-delete/{id}` | `{Classe}DeleteController@softDelete` | `chikara.{slug}.soft-delete` (solo con `SoftDeletes` e operazione cancella nel CRUD; permesso `canSoftDelete` → `{slug}_entity_soft_delete`) |
| `DELETE {slug}/delete/{id}` | `{Classe}DeleteController@delete` | `chikara.{slug}.delete` |
| `GET {slug}/show/{id}` | `{Classe}ShowController@show` | `chikara.{slug}.show` |

Il parametro si chiama `{id}` ed è numerico nel router (`whereNumber('id')`). Non c’è implicit binding. Il controller cerca con la chiave primaria del modello (`note_id` se la tabella note non usa `id`). Un `{id}` non numerico non arriva al controller: 404. Chiavi primarie non numeriche non sono supportate.

`Chikara\Exceptions\Renderer` e `Authenticate` rispondono in JSON alle richieste ajax o che si aspettano JSON (403, 404, 419 sul prefisso del pannello; 401 per ospite). L’endpoint `{slug}/rows` è ajax e riceve JSON. DataTables lo chiama in GET o POST: draw, colonne, ordinamento, ricerca e filtri stanno nel body, con l’header `X-CSRF-TOKEN`. Le pagine HTML sono `index`, `create`, `edit` e `show`.

## Entity e controller

### Schema logico di una entity

Un'entity è un gruppo di file con ruoli separati. Ogni informazione ha un solo proprietario: se compare in due posti, uno dei due è sbagliato.

```text
rotta ─► Controller ──────────► {X}Entity (EntityScreen) ─── slug · model · can* per operazione
          (HTTP: autorizza,       singular/plural · permissionName()
           sceglie la vista)      definition() ─┐   listing() (motore a mano, alternativo)
                │                               ▼
                │                      {X}/Definition ─── che dati ha
                │                        scheme() · label · scopeRecords()
                │                        │
                ▼                        ├─ Index   ─► colonne, ordine, filtri, query
         pagina / JSON  ◄── contesti ◄───┼─ Create  ─► attributi del form, hook beforeSave/afterSave
                                         ├─ Edit     ─► idem, in modifica
                                         ├─ Show    ─► scheda in sola lettura
                                         └─ Delete  ─► cancellazione e soft delete
```

| Pezzo | File | Possiede | Non possiede |
| --- | --- | --- | --- |
| Entrypoint | `app/Entities/{X}Entity.php` (`EntityScreen`) | slug (URL e nomi rotta), modello, etichette singolare e plurale, `can*` e `permissionName()`, quale `Definition` o quale motore usare | colonne, campi, regole |
| Definizione | `app/Entities/{X}/Definition.php` | blueprint degli attributi in `scheme()` (tipi, etichette di campo, regole di validazione, cosa è in lista e nel form), colonna etichetta `$label`, `scopeRecords()` | nomi della schermata, slug, permessi |
| Contesti | `app/Entities/{X}/{Index,Create,Edit,Show,Delete}.php` | la forma di ciascuna pagina: colonne e filtri, campi e hook di salvataggio, scheda, cancellazione | identità e accesso |
| Controller | `app/Http/Controllers/Entities/{X}/{X}{Operazione}Controller.php` | il collegamento HTTP: `authorizeOperation()`, la vista, il redirect | regole di dominio |
| Pagine | `resources/views/{slug}/index.blade.php`, `create`, `edit`, `show` | guscio della pagina Screen: titolo, `$actions`, `{!! $listing !!}` / `{!! $form !!}` / `{!! $show !!}` | colonne, campi, permessi |
| Rotte HTTP entity | `bootstrap/chikara-entities.php` (operazioni) + registrazione in `Chikara::routes()` | gli URL `chikara.{slug}.*` | tutto il resto |
| Menu | `config/menu/top.php` e `config/menu/sidebar.php` | le voci e chi le vede (`canList` / `canCreate`, più `permission` e `roles`) | la protezione della rotta (sta nel controller) |
| Modello | `app/Models/{X}.php` | tabella, `$fillable`, casts, relazioni | niente di tutto sopra |

Regole che ne discendono:

- Titoli e nomi (`singular()`, `plural()`) e slug stanno solo sulla Screen. La `Definition` non li ripete: i controller leggono `$this->screen()->singular()` e `$this->routeName('index')`; i contesti ricavano lo slug da `EntityDefinition::slug()`, che chiede alla Screen che espone la definizione.
- Chi entra per operazione sta su `EntityScreen` (`can*` / override). Nessun contesto decide chi entra.
- Il modello compare due volte per scelta: `Screen::model()` serve a trovare le Screen di un modello senza istanziare nulla, `Definition::$model` serve allo `scheme()`. Devono coincidere.
- Una `Definition` senza Screen è ammessa per le viste incorporate (per esempio la lista righe dentro una scheda, servita da una rotta del controller). Non ha identità propria: sovrascrive `slug()` per dare il nome delle sue rotte e non ha titoli.
- Un motore di lista scritto a mano (`Screen::listing()`) sostituisce `Index` su `rows()` e `inlineRecord()`, non l'entrypoint: slug e `can*` restano sulla Screen. L'`index()` generato continua a stampare `Listing::of(Definition)` con `tableAdapter()`. Per mostrare quel motore in pagina, il controller indice autorizza `list`, assegna `$listing = $this->engine()->page($this->listingContext())` e `$actions = $this->indexHeading()`, poi rende `{slug}.index`. `Adapter::page()` restituisce `chikara::embed.listing`, cioè solo la tabella.

### Classi e file

`app/Entities/{Classe}Entity.php` estende `Chikara\Http\Entities\EntityScreen` (implementa `Screen`): slug, modello, `definition()`, motore di lista opzionale, etichette singolare e plurale, metodi `can*` per operazione. Non disegna pagine e non risponde alle rotte.

La definizione `app/Entities/{Classe}/Definition.php` estende `Chikara\EntityDefinition`: blueprint in `scheme()`, metadati statici (`$model`, `$label`) e contesti `Index`, `Create`, `Edit`, `Delete`, `Show` nel namespace adiacente. `Index` estende `Chikara\EntityIndex` (che estende `EntityContext`) e dichiara i metodi astratti `scheme(Listing)`, `order(Listing)`, `filters(Filters)` e `query(Builder)`. Non esiste una classe `Index` nel pacchetto da estendere al posto di `EntityIndex`.

`Chikara\Http\Entities\Screens`, `Chikara\Entities\EntitiesDescriptor` e `Chikara\Entities\DefinitionRegistry` sono singleton del container. La prima volta che serve la mappa, `Screens::map()` legge il direttorio tramite `EntitiesDescriptor` e registra nel registry le coppie modello↔`EntityDefinition` da `model()` e `definition()` su ogni voce. `chikara:refresh` è l'unico passaggio che scopre le classi con `ReflectionClass::implementsInterface` nei percorsi di `config('chikara.screens')`.

I controller stanno in `app/Http/Controllers/Entities/{Classe}/`, estendono `Chikara\Http\Controllers\EntityController` e dichiarano `entity()` con la class-string di `{Classe}Entity`. Le pagine stanno in `resources/views/{slug}/`. I controller crea, modifica, cancella e scheda type-hintano la `Definition` concreta; Laravel la risolve dal container. `chikara:entity` aggiorna la voce del direttorio tramite `EntitiesDescriptor`; all’avvio `EntityRoutes::register()` espone le stesse rotte `chikara.{slug}.{azione}` della tabella sotto.

| File | Ruolo |
| --- | --- |
| `{Classe}IndexController` | `index()`: `Listing::of(...)->adapter($this->tableAdapter())->forScreen($this->listingContext())`, `$actions = $this->indexHeading()` e la vista `{slug}.index`. `rows()` resta su `EntityController`. |
| `{Classe}CreateController` | `create()`: `Form::create(...)->forScreen()`, `$actions = $this->createHeading($form)` e la vista `{slug}.create`. `store()`: `persist($request)`. |
| `{Classe}EditController` | `edit()`: autorizza `edit`, `Form::update(...)->forScreen()`, `$actions = $this->editHeading($form)` e la vista `{slug}.edit`. `update()`: autorizza `update`, `persist($request, $id)`. `inline()`: autorizza `inline`, `inlineRecord()`. La classe `Edit` c’è se c’è la scheda oppure la cella. |
| `{Classe}DeleteController` | `delete()` e, se previsto, `softDelete()`. |
| `{Classe}ShowController` | `show()`: `Form::show(...)->forScreen()`, `$actions = $this->showHeading($id)` e la vista `{slug}.show`. |

| Metodo di `Screen` / `EntityScreen` | Ruolo |
| --- | --- |
| `slug()` | Segmento URL e parte centrale del nome rotta `chikara.{slug}.{azione}`. |
| `model()` | Class-string Eloquent. |
| `listing()` | Class-string di `Chikara\Http\Lists\Engine`, risolta con `app()`, oppure `null`. Con `null`, `rows()` e `inlineRecord()` aprono l'adapter di `tableAdapter()` su `EntityDefinition::getIndexDefinition()`. L'`index()` generato non legge `listing()`: costruisce l'embed lista della definizione. Per mostrare il motore in pagina, `index()` assegna `$listing = $this->engine()->page($this->listingContext())`. |
| `definition()` | Class-string di `EntityDefinition`, oppure `null` se la lista è solo un motore scritto a mano. |
| `singular()` / `plural()` | Istanza: titolo di scheda e form, titolo della lista. |
| `permissionName(string $operation)` | Nome ability default `{slug}_entity_{operazione}` in snake (`soft_delete` per `softDelete`). |
| `canList` … `canSoftDelete` | `bool` per utente (o `null` = ospite): default `$this->allowAny()` su `permissionName`. `canStore` → `canCreate`; `canUpdate` → `canEdit` salvo override. `canInline` resta sul permesso `inline`. |

### `scopeRecords` e autorizzazione

`Chikara\EntityDefinition::scopeRecords(Builder $query): void` è un no-op sul default. Lista (`EntityList::query()`), `find()` di modifica, cancellazione, inline e scheda (`EntityController::find()`, `EntityContext::find()`, embed), e query relazione in `AttributeField` lo invocano sul builder prima dei vincoli dell’app. Un record fuori scope non si trova: `firstOrFail()` risponde 404.

`Chikara\Support\OperationGate::allows($screen, $operation)` istanzia la Screen dal container e chiama `can{Operazione}` sullo stesso utente del guard `config('chikara.auth.guard')` (come `Chikara::guardName()`). Operazioni controller: `index`/`rows` → `list`; `create` → `create`; `store` → `store`; `edit` → `edit`; `update` → `update`; `inline` → `inline`; `delete` → `delete`; `softDelete` → `softDelete`; `show` → `show`. `EntityController::listingContext()` mette gli URL solo se `allows()` per quell’operazione è vero e la rotta esiste.

Su una class-string di `EntityDefinition`, `allowsDefinition()` / `authorizeDefinition()` risolvono la Screen con `Screens::forDefinition()`: se c’è, valgono le stesse regole di `allows()` / `authorize()` su quella Screen. Se la definizione non ha una Screen registrata, il gate guarda le Screen dello stesso modello: con almeno una Screen sul modello serve `list` concessa su una di quelle; senza Screen sul modello la definizione nominata dall’app passa senza quel controllo.

Colonne `see()` e azioni di lista usano `Allowable::allowUntil()` sull’utente corrente, non `OperationGate`. Ability `null` → consentito. Le operazioni entity restano `OperationGate` → `can*` → `Allowable::allowAny()`.

### Metodi su `EntityController`

Non sono rotte a sé: i metodi sotto li espongono i controller sopra. `EntityController` non importa Yajra né `DatatablesAdapter` direttamente nel contratto pubblico dei metodi di pagina.

| Azione | Cosa fa |
| --- | --- |
| `rows` | Autorizza `list`. Se il motore non implementa `Chikara\Http\Lists\ServesRows`, risponde 404. Altrimenti imposta `Chikara\Http\Lists\Context` sulla richiesta e ritorna `rows()`. |
| `inlineRecord` | Autorizza `inline`. Se il motore non implementa `Chikara\Http\Lists\EditsCells`, risponde 404. Altrimenti `saveCell()` sul modello trovato con `find()`. Se la colonna ha un attributo nello `scheme()` di `Edit`, il salvataggio passa da `EntityEdit::writeAttribute()` (stesse regole e `writeModel()` del form); altrimenti serve una classe `InlineEditor` dichiarata sulla colonna: il pacchetto valida con il suo `validate()` e chiama `save()` dentro `DB::transaction`, senza hook `beforeSave` / `afterSave`. Una colonna senza attributo e senza `InlineEditor` risponde 404: il pacchetto non scrive valori non validati. |

Creazione, modifica, scheda e cancellazione non stanno su `EntityController`. Il controller del verbo autorizza l'operazione, costruisce l'embed Screen (`Form::create()`, `Form::update()` o `Form::show()` con `forScreen()`) e rende la vista `{slug}` corrispondente. Il salvataggio resta `persist()` su `EntityCreate` / `EntityEdit`; la cancellazione resta `remove()` e `archive()` su `EntityDelete`. `EntityDefinition::isSoftDelete()` è vero solo se il modello usa il trait `SoftDeletes` (`class_uses_recursive`); la colonna `deleted_at` da sola non conta. `archive()` risponde 404 se `isSoftDelete()` è falso. `remove()` e `archive()` caricano il record, poi `deleteModel()` in `DB::transaction` con `beforeDelete(Model, bool $permanent): void` e `afterDelete(Model, bool $permanent): void` (default vuoti): su `remove()` il bool è vero e la rimozione usa `forceDelete()` se esiste, altrimenti `delete()`; su `archive()` il bool è falso e si usa `delete()`. Un’eccezione in `afterDelete` annulla la transazione. Il pacchetto non emette eventi di cancellazione. I segni frammento restano sui metodi pubblici `remove()` e `archive()`.

`headerActions()` si sovrascrive sul controller indice. `indexHeading()` restituisce un `ActionGroup` già pieno: quegli extra, più Crea se `canCreate` e la rotta ci sono. L'`index()` generato assegna quel gruppo a `$actions`. Il dev può poi `$actions->add(...)` o `$actions->remove('create')`. L'embed lista Screen non stampa quegli header: la testata della vista `{slug}.index` stampa `{!! $actions !!}`. `showHeading($id)`, `createHeading($form)` e `editHeading($form)` fanno lo stesso per scheda, crea e modifica.

`find()` applica `scopeRecords()` su un builder del modello, poi `where(chiavePrimaria, $id)->firstOrFail()`. Un record soft-deleted non viene trovato, perché la query Eloquent lo esclude.

`listingContext()` passa al motore il titolo plurale e gli URL di riga già filtrati dai permessi: rotte `show`, `edit`, `soft-delete` o `delete`, JSON `rows` e `inline`, con `__ID__` dove serve. Non passa colonne, filtri, classi o `responsivePriority`. L'`index()` generato passa quel contesto a `forScreen()`. Crea sta nel gruppo di `indexHeading()`.

Il controller indice scrive `index()`, costruisce `$listing` con `Listing::of(...)->adapter($this->tableAdapter())->forScreen($this->listingContext())` e `$actions` con `indexHeading()`, poi rende `resources/views/{slug}/index.blade.php`. `blank(true)` apre il link in una nuova scheda.

Il form della pagina scrive `return_index`, `return_stay` e `return_create` solo quando le rotte `index`, `edit` e `create` sono registrate. Il menu Salva mostra «resta» e «nuovo» solo se il campo corrispondente c’è. Dopo `store` e `update` il valore di `after` sceglie `return_index`, `return_stay` o `return_create`; se quel campo manca, vale `return`. Il redirect va a quell’URL se appartiene all’host della richiesta. `__ID__` diventa la chiave del record salvato. `delete` e `soft-delete` usano `return` se c’è, altrimenti la pagina precedente sullo stesso host.

La query della lista, con motore DataTables, arriva da `DatatablesAdapter::query()`, che delega a `EntityList::query()`: prima `scopeRecords()` sulla definizione, poi con `listing()` a `null` la closure di `EntityIndex::query(Builder)`; su una tabella scritta a mano il `query()` sovrascritto sull’adapter dopo lo stesso `scopeRecords` quando passa da `EntityList`. Se quella closure non restringe le colonne, Eloquent legge tutte quelle della tabella (`select *`): colonne `TEXT`, `MEDIUMTEXT`, `LONGTEXT`, `BLOB` e simili entrano nel risultato anche se la griglia non le mostra; per escluderle si chiama `select()` (o un equivalente esplicito) dentro `query()`. Scheda, crea, modifica, cancellazione e inline caricano il record con `find()`, che applica di nuovo `scopeRecords()`. Un vincolo comune si mette in `scopeRecords()` sulla `Definition`, oppure in un global scope sul modello.

Dopo `store` e `update` il campo `after` del form decide il redirect:

| Valore di `after` | Destinazione |
| --- | --- |
| `stay` | Modifica del record salvato, se `return_stay` è nel form |
| `create` | Form di creazione, se `return_create` è nel form |
| qualsiasi altro valore, compreso `index` | Lista |

Il flash di sessione `status` vale `chikara::chikara.saved` o, dopo una cancellazione, `chikara::chikara.deleted`. Il layout lo mostra in un alert.

Il bottone Elimina della lista punta a `softDelete` quando il modello usa `SoftDeletes` e `canSoftDelete` è vero. Altrimenti, se `canDelete` è vero, punta alla cancellazione definitiva. Se nessuna delle due è consentita, il bottone non c’è. Ogni operazione ha il proprio permesso `{slug}_entity_*`; il pulsante Elimina segue `canSoftDelete` o `canDelete`, non un permesso unico di risorsa.

URL di scheda, modifica e cancellazione usano il segnaposto `__ID__`. Il JS lo sostituisce con la chiave della riga, già codificata.

## Tabella

La lista si costruisce come descritto in `packages/chikara/docs/tabella/`. Ogni capitolo dice cosa scrivere e cosa ottiene chi usa il pannello.

| Aspetto | File | Cosa ci si trova |
| --- | --- | --- |
| Colonne e azioni | [tabella/colonne.md](tabella/colonne.md) | `EntityIndex` o `columns()`/`query()`, opzioni colonna, `Action`, azioni predefinite dagli URL. |
| Permessi | [tabella/permessi.md](tabella/permessi.md) | Operazioni `EntityScreen` (`can*`), colonna, `see`, matita, export UI, menu. |
| Filtri | [tabella/filtri.md](tabella/filtri.md) | `column(filter)` o `EntityIndex::filters()`, contenitore `options`, `logic`, `select`/`boolean` → `list`. |
| Render e locale | [tabella/render.md](tabella/render.md) | Testo e HTML della cella, date e numeri nella lingua dell’utente. |
| Ordinamento | [tabella/ordinamento.md](tabella/ordinamento.md) | `orderable`, ordine iniziale, `orderLogic` con la query e il verso del clic. |
| Export | [tabella/export.md](tabella/export.md) | `DatatablesAdapter::exports()`, `:export`, `data-chikara-export`, colonne escluse, valore esportato. |
| Editing inline | [tabella/editing.md](tabella/editing.md) | Editor di default del pacchetto, `Column::editor()` e closure, select in tabella, superfici, eventi, salvataggio. |

Colonne con `render`: una chiusura che restituisce `string` finisce escapata in cella (`e()`); HTML grezzo solo con `Illuminate\Contracts\Support\Htmlable` (per esempio `HtmlString`). `StaticAdapter` applica la stessa distinzione nel markup HTML.

Il contratto lista sta in `Chikara\Http\Lists`: `Engine` (`page(Context)`), `ServesRows` (`rows(Request)`), `EditsCells` (`saveCell(Request, Model)`). L'astratto è `Chikara\Tables\Adapter`. Con `listing()` a `null`, `rows()` e `inlineRecord()` aprono l'adapter di `tableAdapter()` (default `config('chikara.table')`) con `Adapter::open($definition, ...)`, che a sua volta chiama `forIndex()` con `EntityDefinition::getIndexDefinition()`. La pagina Screen sta nel controller indice dell'applicazione: quel controller scrive `index()`, costruisce `Listing::of(...)->adapter($this->tableAdapter())->forScreen($this->listingContext())`, assegna `$actions = $this->indexHeading()` e rende `{slug}.index`. Il controller indice sovrascrive `tableAdapter()` per un'altra classe che estende `Adapter`. `Chikara\Tables\StaticAdapter` dichiara `chikara::tables.static` e stampa le righe in HTML senza Ajax, con `limit` al tetto `chikara.tables.max_length`: `rows()` e `inline()` rispondono 404. `Adapter::page()` resta per un motore `listing()` scritto a mano e rende `chikara::embed.listing`. Con `listing()` valorizzato, `rows()` e `inlineRecord()` risolvono quella class-string con `app()` e non leggono `chikara.table`. L'`index()` generato continua a costruire `Listing::of(Definition)->adapter($this->tableAdapter())->forScreen($this->listingContext())` e `$actions = $this->indexHeading()`. Per un motore scritto a mano, `index()` assegna `$listing = $this->engine()->page($this->listingContext())` e tiene `$actions = $this->indexHeading()`.

Il motore predefinito è `Chikara\DataTables\DatatablesAdapter`, che implementa le tre interfacce. `EntityList::fromIndex()` invoca `scheme`, `order`, `filters` e `query` sull’`EntityIndex`; l’ordine colonne sta in `order()`, non in `scheme()`. `exports()` restituisce `true` con lista da adapter manuale quando il plugin `export` è acceso; con `EntityIndex` chiama `canExport()` sull’indice (default `true`) solo in quel caso. Copia, CSV, Excel e Stampa dipendono da quel valore e da `:export` sulla tabella. Chi non passa `canList` non raggiunge la lista; l’export è solo UI client-side sullo stesso JSON `rows`: chi vede la lista può comunque copiare i dati (vedi [tabella/export.md](tabella/export.md)). Una tabella scritta a mano estende `DatatablesAdapter`, sovrascrive `columns()` e `query()`, e `Screen::listing()` punta a quella classe. `rows()` e `inlineRecord()` usano quel motore. La pagina lista resta quella scritta dal controller indice: per mostrare quel motore, `index()` assegna `$listing = $this->engine()->page($this->listingContext())` e `$actions = $this->indexHeading()`. Lo scaffolder scrive `Index extends EntityIndex` e collega `definition()` sulla screen.

### Plugin e impostazioni

`availablePlugins()` e `availableSettings()` stanno sull’adapter e sono l’elenco di ciò che un dev può accendere o sovrascrivere. `Chikara\Tables\Adapter` ritorna liste vuote: nessun plugin né setting, e un nome o una chiave passati dall’indice si ignorano. `StaticAdapter` non ha plugin (`availablePlugins()` vuoto) e accetta solo il setting `actions`. L’elenco di `DatatablesAdapter` è questo.

`plugins()` sull’`Index`, oppure sull’adapter quando l’indice non ha il metodo o ritorna `null`, è l’elenco dei plugin accesi. `null` lascia i default. Un array accende solo i nomi di `availablePlugins()` che contiene, e spegne gli altri di quell’elenco. Un nome assente dall’elenco dell’adapter si ignora. L’array dell’indice sostituisce quello dell’adapter.

| Plugin | Default | Acceso | Spento |
| --- | --- | --- | --- |
| `filters` | acceso | Campi sotto le intestazioni e Azzera filtri. La richiesta `rows` applica quei confronti. | Spariscono i campi e Azzera filtri. La richiesta `rows` non applica quei confronti, anche se il body li porta. Il campo Cerca resta. |
| `columns` | acceso | Bottone Colonne. | La tabella porta `data-chikara-colvis="0"` e il bottone non c’è. |
| `export` | acceso | Copia, CSV, Excel e Stampa, se `canExport($user)` è vero. Il default di `canExport()` è vero. | I quattro pulsanti spariscono per tutti, anche se `canExport()` è vero. |

`settings()` è un override: si scrivono solo le chiavi da cambiare. `[]`, o il metodo assente, lascia i default, compresi quelli di `settings()` sull’adapter. Una chiave di `availableSettings()` sostituisce il default quando il valore è uno di quelli elencati. Un’altra chiave, o un valore fuori elenco, si ignora. Le chiavi dell’indice sostituiscono le stesse chiavi dell’adapter; una chiave che l’indice non scrive resta quella dell’adapter.

| Setting | Default | Valori | Effetto |
| --- | --- | --- | --- |
| `paging` | `bottom` | `bottom`, `top`, `both` | `bottom`: paginatore in basso a destra. `top`: sulla riga subito sopra la tabella, a destra; in basso resta il conteggio. `both`: in basso e sulla riga sopra. Lunghezza pagina, bottoni e ricerca restano sulla riga più in alto. Con lo scorrimento verticale i bottoni di pagina restano nascosti: Scroller chiede le righe da solo. |
| `scroll` | `false` | `true`, `false` | `true`: il corpo scorre in verticale (`data-chikara-scroll="1"`). `false`: si cambia pagina con i bottoni. Un valore che non è booleano si ignora. |
| `compact` | `false` | `true`, `false` | `true`: celle più strette (`data-chikara-compact="1"`, classi `table-sm` e `chikara-compact`). `false`: padding ordinario e filtro largo almeno 10rem. Un valore che non è booleano si ignora. |
| `actions` | `tail` | `tail`, `head` | `tail`: colonna Azioni dopo le altre colonne mostrate. `head`: colonna Azioni prima delle altre. Vale su `DatatablesAdapter` e `StaticAdapter`. Chiave o valore sconosciuto si ignora. |

```php
public function plugins(): ?array
{
    return ['filters', 'export'];
}

public function settings(): array
{
    return [
        'paging' => 'both',
    ];
}
```

Qui Colonne è spento e il paginatore sta sopra e sotto. `filters` e `export` restano accesi.

Le azioni di riga predefinite (Scheda, Modifica, Elimina) nascono in `DatatablesAdapter` e in `StaticAdapter` dagli URL che `EntityController::listingContext()` imposta quando esistono le rotte e i permessi per show, update e delete (o soft-delete). Scheda, Modifica ed Elimina stanno nel gruppo della colonna, con i nomi `show`, `edit` e `delete`. I due adapter disegnano lo stesso `ActionGroup`. **Ordine:** le tre predefinite quando gli URL ci sono, poi `EntityIndex::rowActions()`, poi il metodo protetto `Chikara\Tables\Adapter::rowActions()` (default vuoto), che `DatatablesAdapter` e `StaticAdapter` chiamano dopo l’Index così una sottoclasse dell’adapter può ancora aggiungere, togliere o cambiare il layout sullo stesso gruppo (`layout()`, `add()`, `prepend()`, `remove()`, gruppi annidati). Firma hook: `rowActions(ActionGroup $actions, ?object $row = null)` su `EntityIndex` e su `Adapter`; la chiamata passa sempre due argomenti. L’adapter ricostruisce un gruppo nuovo per ogni record e passa quel record in `$row`. Nella probe DataTables (senza record) `$row` è `null`. Gli override dell’app devono dichiarare `?object $row = null`: su PHP 8.4 una firma con il solo `ActionGroup` non è compatibile col genitore. Negli URL di azione può restare `__ID__`, sostituito al render della riga. La posizione della colonna Azioni viene solo da `settings()` risolti: prima `settings()` sull’adapter, poi le stesse chiavi da `EntityIndex::settings()` (default `actions` → `tail`; `head` mette la colonna in testa). `Chikara\Embed\Listing` non espone un metodo per la posizione; un embed con `context()` applica il `settings()` dell’Index legato. `StaticAdapter` toglie la colonna se nessuna riga corrente ha azioni visibili; `DatatablesAdapter` la tiene se la probe (senza record) può ancora mostrare azioni. `Listing::actions(false)` e `Adapter::useRowActions(false)` nascondono la colonna e non chiamano gli hook. Sulla pagina Screen, Crea e i pulsanti di `headerActions()` stanno nel `ActionGroup` di `indexHeading()`, passato come `$actions` alla vista `{slug}.index`. Dettaglio in [tabella/colonne.md](tabella/colonne.md).

La pagina Screen stampa `{!! $listing !!}`. L'embed rende `chikara::embed.listing`, che usa `<x-chikara.table>` con la classe adapter, colonne, filtri, URL dati, righe, URL show/edit/destroy, editor inline e `:export` (boolean). Il componente include `adapter::view()`. In `forScreen()` il token è vuoto e Crea sta in `$actions` della pagina.

`Chikara\Entities\Column` nasce con l’editor spento, anche da attributo listable. In `Index::scheme()` si accende con `->editor()`, `->editor(true)` o `->editor(Classe::class)` sulle colonne entity; il default istanzia le classi in `Chikara\DataTables\Editors` e manda al browser un payload `surface`, non HTML generato in JS. Opzionale una closure su `editor()` (o come unico argomento) per chiamare `inline()`, `offcanvas()` e simili sull’istanza. Su `Column::custom`, `editor()` e `editor(true)` non cambiano lo stato memorizzato. `EntityList` spegne comunque l’editor se il campo non è `manageable` in `Edit`. Lo scaffolder di `chikara:entity` non emette più `->editor(false)` sulle colonne generate: spento è già il default. Dettaglio in [tabella/editing.md](tabella/editing.md) e [tabella/colonne.md](tabella/colonne.md).

### Ricerca globale, filtri colonna e conteggio

`DatatablesAdapter` resta il motore; su `{slug}/rows` applica filtri di colonna e ricerca globale tramite `ColumnFilters`, che delega il campo Cerca a `GlobalSearch` e i confronti su date con ora a `DateBound`.

La ricerca globale interroga solo le colonne che, dopo `SearchableColumn`, restano ricercabili. Su `Listing::column()` e su `Column` il flag parte `false`, per un campo dello scheme e per `custom`: la colonna entra solo con `searchable()` o `searchable(true)`. `searchable(false)` non cambia il default. In `column()` dell’adapter, se la chiave `searchable` manca, la richiesta è ancora accesa e restano solo le colonne di tipo testo lette da `SchemaInspector` (tra cui `varchar`, `text`, `enum`, `citext`); tipi numerici, data e gli altri restano fuori. Con la chiave presente, `true` o `false` vale così com’è e si può forzare un intero nella ricerca o escludere un testo. Su `Chikara\Entities\Column` non c’è `searchLogic()`.

`GlobalSearch` costruisce un `OR` di `LIKE` con pattern da `LikePattern::likePattern()` (il valore passa da `addcslashes` su `%`, `_` e `\`); segue `config('datatables.search')` per `multi_term` (default `true`), `smart` (default `true`) e `starts_with` (default `false`). Con `smart` false confronta con `=` senza `LIKE`. Se la collation della colonna termina con `_ci`, la colonna non è avvolta in `lower()`; altrimenti, con `datatables.search.case_insensitive` a `true` (default), colonna e termine vengono abbassati prima del `LIKE`.

I filtri colonna predefiniti con operatore `like` (`contains`, `notContains`, `starts`, `ends`) usano lo stesso `LikePattern`; una `logic` personalizzata in `filter` è responsabilità del dev.

I confronti su colonne `date` passano operatore e valore `Y-m-d` a `where` senza `whereDate()`. Su `datetime` o `timestamp`, con valore giorno valido `Y-m-d`, `DateBound` traduce uguaglianza e intervalli in un intervallo semiaperto di giornata: da `Y-m-d 00:00:00` fino a mezzanotte del giorno successivo (escluso); operatori `>`, `>=`, `<`, `<=` e `!=` usano le stesse estremità.

Con almeno un filtro attivo — testo nel campo Cerca, confronto sotto intestazione, tendina `list` con voci scelte, intervallo numero o data con almeno un estremo, oppure `empty` / `notEmpty` — `ColumnFilters` chiama `skipTotalRecords()` sulla tabella Yajra: il JSON non esegue il conteggio totale non filtrato e `recordsTotal` coincide con `recordsFiltered`. Senza filtri il totale della tabella resta il conteggio pieno. Dettagli sui controlli in pagina: [tabella/filtri.md](tabella/filtri.md).

## Form

`Chikara\Entities\Form` costruisce creazione e modifica quando la schermata usa `EntityCreate` / `EntityEdit`. Il costruttore accetta, in ordine: `operation` (`FormOperation`), `action`, `method`, `attributes` (gli stessi `EntityBlueprintAttribute` di `scheme()`), `layout` (`?FormLayout` (`Chikara\Entities\FormLayout`), default `null`), `model` (`?Model`, default `null`), `returns` (`array`, default `[]`) e `view` (`string`, default `chikara::form`). `EntityCreate::buildForm()` passa `attributes` da `scheme()`.

Le pagine create e edit disegnano gli attributi di `EntityCreate::scheme()` / `EntityEdit::scheme()` con `Chikara\Embed\Form::create(...)->forScreen()` / `Chikara\Embed\Form::update(...)->forScreen()` nella vista `{slug}.create` / `{slug}.edit`. I bottoni Annulla e Salva in testata arrivano da `createHeading($form)` / `editHeading($form)`: `Action::cancel()` e `Action::save()`, quest’ultimo legato a `id()` del form. La scheda usa `Chikara\Embed\Form::show(...)->forScreen()` e `EntityShow::fields()`, che crea `Chikara\Form\Field` in sola lettura dagli attributi di `Show::scheme()` (la scheda può delegare a `getCreateDefinition()->scheme()`). Modifica sta nel gruppo di `showHeading($id)`, passato come `$actions` alla vista `{slug}.show`. `EntityContext::layout()` su Create e Edit restituisce `?FormLayout` e dispone i nomi in crea e modifica. `persist()` valida solo le regole degli attributi `manageable` dello `scheme()`, non una Form Request generata dal comando entity.

Il form include la vista di `AttributeField::view()`: `chikara::form.fields.{tipo}`, con `{tipo}` uguale al nome passato a `field()`. Il file nel pacchetto è `form/fields/{tipo}.blade.php`. L’override Laravel è `resources/views/vendor/chikara/form/fields/{tipo}.blade.php` e sostituisce solo quel tipo. Un tipo nuovo è `field('nome')` più la blade `form/fields/nome.blade.php`; la vista può chiamare gli stessi metodi di `AttributeField` delle viste incluse. `field('stars')` senza classe dedicata risolve `chikara::form.fields.stars`. Se il file non c’è, la pagina fallisce per vista mancante. `AttributeField` non classifica i tipi: non esistono `CHOICE_TYPES`, `RELATION_TYPES`, `isChoice()`, `isRelation()`, `guardConfiguration()` né `options()`. Il type è solo il nome della blade; le sei voci sotto sono file Blade del pacchetto, non classi di comportamento nel PHP.

| Tipo campo | Vista | Controllo |
| --- | --- | --- |
| `boolean` | `form/fields/boolean` | Switch Bootstrap (`form-check form-switch`). Un input nascosto vale `0`, la checkbox vale `1`; non è un campo `check` a scelta multipla. |
| `date` | `form/fields/date` | Testo con `data-chikara-picker="date"`. |
| `datetime` | `form/fields/datetime` | Testo con `data-chikara-picker="datetime"`. |
| `decimal` | `form/fields/decimal` | Testo con `inputmode="decimal"`. È il controllo di `decimal()`. |
| `text` | `form/fields/text` | Input di testo. `field('email')`, `field('password')` o `field('number')` mettono quel valore nel `type`. |
| `textarea` | `form/fields/textarea` | Area di testo. `setting('rows', 3)` fissa le righe; senza quella chiave sono 3. Il testo sta nel corpo del tag. |
| `select` | `form/fields/select` | Tendina su lista fissa da `setting('choices')`. |
| `search` | `form/fields/search` | Stessa tendina con Select2 sulle option già nel markup (`data-chikara-search`, senza URL Ajax). |
| `check` | `form/fields/check` | Scelta in chiaro (radio o checkbox) su `setting('choices')`. |
| `relation_select` | `form/fields/relation_select` | Tendina sui record del modello di `belongsTo()`. |
| `relation_search` | `form/fields/relation_search` | Tendina con Select2 e ricerca Ajax sul modello collegato (`data-chikara-search-url` da `settings['url']`). |
| `relation_check` | `form/fields/relation_check` | Scelta in chiaro sui record del modello collegato. |

Un `boolean()` dello schema è `boolean`. Un `date()` è `date`. Un `dateTime()` è `datetime`. Un `decimal()` è `decimal`. Una stringa è `text`. Un `foreignId` con `belongsTo()` e modello registrato ha default `relation_select`; un `foreignId` senza modello resta `text`. Gli altri tipi di colonna non diventano scelta da soli: in `Create::scheme()` e `Edit::scheme()` si imposta il tipo con `$scheme->attribute('colonna')->field('select')` (o `search`, `check`, `relation_*`, ecc.). Lo schema della tabella non sceglie il controllo. `field()` senza argomento materializza il default della colonna; `field('select')` o un altro tipo sostituisce il `AttributeField` e azzera `settings`.

**Metodi comuni di `AttributeField`.** Rispondono qualunque sia il `type`; l’eccezione scatta solo quando il metodo è chiamato (render o regole). `allowsEmpty()`, `allowEmpty()`, `required()`: invariati; senza override il vuoto è ammesso se l’attributo è `nullable` o ha un default. `multiple(): bool` da `setting('multiple')`; assente = `false`; valore non booleano → eccezione che nomina il campo. `inputName(): string`: nome colonna, con `[]` se `multiple()`. `columns(): int` da `setting('cols')`; assente = `1`; chiave presente con valore che non è intero `>= 1` → eccezione alla chiamata; nessun controllo sul nome del tipo (una tendina che non invoca `columns()` ignora `cols`). `choices(): array`: mappa `setting('choices')`; mancanza, mappa vuota, lista senza chiavi o etichetta non stringa → eccezioni «Le scelte di [nome] …»; `rules()` non invoca `choices()` se la chiave `choices` manca in `settings`. `relations(): array`: voci `{value, label}` dal modello di `belongsTo()`, ordine sulla colonna etichetta, `setting('query')` se è una chiusura sul `Builder`; senza modello, o `query`/`text` non chiusure → eccezione alla chiamata. `relationLabel(mixed $id): string`: etichetta della riga o stringa vuota se l’id non c’è (sostituisce `relationText`). `relationMatches(string $term): array`: senza modello eccezione; nessun controllo sul nome del tipo; termine escapato con `LikePattern`; JSON Select2 con `text` e, per `Htmlable` da `setting('text')`, anche `html`. `relationUrl(): string`: URL di ricerca da `setting('url')`; se la vista lo chiede senza modello o senza url → eccezione; la vista `search` non lo chiama. `selected(mixed $value): list<string>`: chiavi già scelte da scalare o array (sostituisce `selectedKeys`). Restano `caption()`, `hint()`, `prefix()`, `suffix()`, `setting()`, `settings()`, `attr()`, `attrs()`, `html()`, `showsRequired()`; il contratto di `html()`, `attr()`, `attrs()` e `compiledAttributes()` è invariato (fusione default vista e `attr()` del dev: `class` accodata, `null` toglie, `true` attributo booleano, `name`/`id`/`value`/`type`/`checked` riservati).

**Quale vista chiama cosa.** `select.blade.php`: `choices()`, `allowsEmpty()`, `selected()`, `inputName()`, `html()`; non `relations()` né `relationUrl()`. `relation_select.blade.php`: `relations()` al posto di `choices()`; orfano con `relationLabel()`. `check.blade.php`: `choices()`, `columns()`, `multiple()` (radio se `false`, checkbox se `true`), griglia `--chikara-cols`; nessun attributo HTML `required` su ogni checkbox. `relation_check.blade.php`: come `check`, con `relations()` e orfano da `relationLabel()`. `search.blade.php`: `choices()` nelle option, `data-chikara-search` senza url; non `relationUrl()`. `relation_search.blade.php`: `data-chikara-search-url` da `relationUrl()`; option solo per i valori correnti con `relationLabel()`; non `relations()` (non carica tutta la tabella). Un valore già salvato che non è nella lista resta in pagina, selezionato. La vista a lista fissa usa la chiave come etichetta per l’orfano; la vista relazione chiede `relationLabel()`. `AttributeField` non decide l’etichetta orfana in base al type.

**Impostazioni.** `setting('choices', [valore => etichetta])` per le viste che chiamano `choices()`; etichette in pagina escapate. `setting('query', …)` filtra il `Builder` in `relations()` e `relationMatches()`; `setting('label', 'colonna')` è la colonna cercata e mostrata; senza chiave vale `$label` della definizione registrata per il modello. Un modello senza definizione e senza `label` solleva un’eccezione che nomina il campo. `setting('text', …)` è una chiusura sul modello per il testo mostrato in pagina e in Ajax Select2: una stringa è testo piano (escapata dal client); solo `Htmlable` produce HTML nel campo `html` del JSON. La ricerca SQL resta sulla colonna etichetta. I filtri `like` del pacchetto sulle liste, inclusi quelli colonna, usano lo stesso helper `LikePattern`. `EntityContext::withRelationUrls()` imposta `setting('url', route('chikara.relations', ['screen' => slug, 'column' => nome]))` su ogni attributo con `relatedModel` stringa, senza guardare il type; solo le viste che chiamano `relationUrl()` la consumano. La rotta è una sola, registrata dal pacchetto: `GET {prefix}/relations/{screen}/{column}`.

**`multiple`.** `setting('multiple', true)`; assente o `false` = singolo. Valore non booleano: eccezione alla chiamata di `multiple()`. `select` / `relation_select` multiplo: `<select multiple>`, `inputName()` con `[]`. `search` / `relation_search` multiplo: stesso select multiplo e Select2 a tag. `check` / `relation_check` senza `multiple`: `radio`, stesso `name`, un valore. Con `multiple`: `checkbox`, `inputName()` con `[]`, nessun input nascosto a `0`. In costruzione regole (`rules()` / `itemRules()`), con `multiple()` true: regola `array`; se il vuoto non è ammesso, `required` e `min:1`; vincoli su `colonna.*` da `itemRules()`. `multiple()` true su colonna `foreignId`: «Il foreignId [nome] tiene un solo id.» `multiple()` true su colonna che non è `json` (e non è il caso `foreignId` sopra): «Il campo [nome] multiplo vuole una colonna json.»

**Validazione** in `EntityBlueprintAttribute::rules(?Model $model = null)` e `itemRules()`, senza leggere il type del campo. Chiave `choices` presente in `settings`: `Rule::in` sulle chiavi (la mappa la valida `choices()` quando le regole la invocano). `relatedModel` è una stringa: `exists` sul modello; non dipende dal fatto che il type si chiami `relation_select` — un `field('text')` su colonna con modello riceve `exists` perché c’è il modello. Ci sono sia `choices` sia `relatedModel`: entrambe le regole. Con `multiple()` true, `in` o `exists` sta su `colonna.*`. Presenza: se `emptyIsOverridden()`, `nullable` oppure `required` secondo `allowsEmpty()`; altrimenti `nullable` se l’attributo è nullable, `required` se non è nullable e non ha default. `exists` e `Rule::in` non cambiano per l’override di presenza. `unique()` sul blueprint imposta il flag di unicità: `rules()` aggiunge `Rule::unique($model::class, $this->name)` e richiede un’istanza `Model`; se `$model->exists` la regola ignora quel record con `->ignore($model)`.

**`allowEmpty` e `required`.** `allowEmpty()` / `allowEmpty(true)`: vuoto ammesso. `allowEmpty(false)`: vuoto vietato. `required()` / `required(true)`: vuoto vietato. `required(false)`: vuoto ammesso. Senza chiamata, il vuoto è ammesso se l’attributo è `nullable` o ha un default. Voce bianca in tendina e ricerca solo se il vuoto è ammesso e non è `multiple` (`select` mostra la traduzione «Scegli»; `search` option vuota). Sui radio nessuna voce obbligatoria in HTML e nessuna opzione «nessuno». Sulle checkbox zero selezioni = vuoto. Asterisco (`data-chikara-required`) e attributo HTML `required` sulla tendina/ricerca seguono il divieto di vuoto; `attr('required')` sovrascrive solo l’attributo HTML.

**`cols`.** `setting('cols', n)`; solo le viste `check` e `relation_check` chiamano `columns()`. Intero `>= 1`, default `1` se la chiave manca; valore non valido con chiave presente → eccezione alla chiamata. Contenitore `chikara-choices` con `--chikara-cols: n`; sotto `md` una voce per riga, da `md` griglia `repeat(n, minmax(0, 1fr))` in `chikara.css`.

**Select2.** Solo `select[data-chikara-search]` in `chikara.js`. `relation_search`: Ajax su `data-chikara-search-url`, `allowClear` se il vuoto è ammesso, `minimumInputLength` `0` sull’endpoint. `search` semplice: option già nel select, `data-chikara-search` senza URL, `minimumInputLength` non impostato dal bundle, `allowClear` se il vuoto è ammesso. `multiple` è l’attributo `multiple` del select. La rotta `chikara.relations` risolve lo slug su una classe `Screen` in `app/Entities` e restituisce la colonna se il nome coincide e `relatedModel` è una stringa negli scheme Create e Edit; non confronta il type con `relation_search`. Slug sconosciuto o colonna che non è una relazione: 404. Senza `canCreate` né `canEdit` sulla schermata del campo: 403, salvo segno form embed (`_chikara_embed` in query) coerente con la Screen e `allowDeclared()` sulla dichiarazione extra del segno. Non serve `list` sulla Screen dell’entità correlata: il JSON espone solo etichette per chi può aprire il form. `relationMatches()` sul campo trovato.

`Chikara\Entities\AttributeField` espone `public array $settings` (default `[]`). `setting(string $key, mixed $value): self` imposta una chiave; una chiave vuota solleva `InvalidArgumentException`. `settings(array $settings): self` sostituisce l’intero array. Sul campo non esistono `option()` né `options()`. Cambiare tipo con `field('…')` crea un nuovo `AttributeField` con `settings` vuoto.

Per gli attributi HTML del controllo entity, `attr(string $name, mixed $value = true): self` e `attrs(array $attributes): self` sostituiscono l’intero sacchetto come `settings()` rispetto a `setting()`, poi ogni coppia passa da `attr()`. Una stringa aggiunge o sostituisce il valore; un intero o un decimale diventa stringa; un array o un oggetto solleva `InvalidArgumentException`. `true`, o la chiamata senza secondo argomento, è un attributo booleano (si stampa solo il nome). `null` o `false` tolgono l’attributo, anche se la vista lo mette di default. Nome vuoto o nome che non rispetta `^[A-Za-z_:][A-Za-z0-9_.:-]*$` solleva `InvalidArgumentException`. Il confronto sui nomi riservati e sui booleani è case-sensitive (`NAME` non è bloccato). Su `name`, `id`, `value`, `type` o `checked`, `attr()` solleva sempre `InvalidArgumentException`: sono il contratto con salvataggio, etichetta, `old()` e tipo del campo (il tipo si cambia con `field('email')`, non con `attr`). Per `required`, `disabled`, `readonly`, `multiple`, `hidden`, `autofocus`, `checked` e `selected` si accetta solo `true`, `false` o `null`; una stringa solleva `InvalidArgumentException`. `class` si accoda alle classi della vista (`form-control`, `form-select`, `form-check-input`, `is-invalid`) senza duplicare i token; `attr('class', null)` toglie solo le classi aggiunte dal chiamante. `attr('group_class', …)` e `attr('label_class', …)` non finiscono sul controllo: la prima si accoda a `input-group has-validation` solo quando prefix o suffix creano il gruppo, la seconda a `form-label` oppure, sullo switch, a `form-check-label`. Sulle scelte in chiaro la classe sta sul titolo, non sulle singole voci. Accettano una stringa; `null`, `false` o stringa vuota le tolgono; un altro tipo solleva `InvalidArgumentException`. Le viste dei campi (text, password, email, number, decimal, date, datetime, boolean, select, search, check, file) passano i default a `html(array $defaults): Illuminate\Support\HtmlString` e stampano il risultato: `type`, `name`, `id`, `value`, `class` con `is-invalid`, `required` da `! nullable && ! hasDefault` se non sovrascritto, più gli attributi propri (`data-chikara-picker`, `data-chikara-search`, `data-chikara-search-url` da `relationUrl()` nella vista `relation_search`, `autocomplete`, `role`, `checked` sul boolean). Chiave assente nel sacchetto lascia il default; chiave `null` lo toglie; `class` si concatena. Valori escapati con `e()`; booleano `true` stampa solo il nome. `showsRequired(array $defaults): bool` segue il `required` risolto per l’asterisco `data-chikara-required`.

Un attributo non nullable e senza default è obbligatorio in HTML salvo override: `showsRequired()` e il `required` stampato seguono `html()`; `attr('required', false)` toglie asterisco e attributo, le regole server di `scheme()` restano. Lo switch non ha né asterisco né `required`: il nascosto `value=0` resta fisso fuori dal sacchetto, la checkbox visibile usa `html()`. `hint()` sta sotto il controllo, classe `form-text`. `null` non stampa nulla. `prefix()` e `suffix()` accettano testo o `Htmlable`; la vista lo stampa come HTML, senza escape. `null` o stringa vuota toglie l’addon. Un valore che non è testo solleva eccezione quando la vista chiama `prefixMarkup()` o `suffixMarkup()`. Il gruppo Bootstrap (`input-group`) sta sulle viste a controllo singolo; `has-validation` c’è solo se il campo ha un errore, così il lato del controllo che tocca prefix o suffix resta squadrato. Le viste sono: `text`, `email`, `password`, `number`, `decimal`, `date`, `datetime`, `textarea`, `file`, `select`, `search`, `relation_select`, `relation_search`. `boolean`, `check` e `relation_check` non lo stampano.

`Chikara\Form\Field` serve solo alla scheda (sola lettura, con `display()`). Il form di crea e modifica non passa da quella lista: `persist()` valida gli attributi `manageable` di `scheme()`.

Il layout riguarda solo la disposizione in crea e modifica. `EntityContext::layout()` è opzionale e ritorna `?FormLayout` (`Chikara\Entities\FormLayout`); il default sul contesto è `null`. `Form::$layout` ha lo stesso tipo. L'embed Screen del form include la vista del form (`chikara::form`), che renderizza l’albero da `Chikara\Entities\Form::tree()`. I campi disposti sono gli attributi passati a `buildForm()`.

Il layout non è più una stringa con newline, `;`, `&` e `,`: si costruisce con metodi statici di `FormLayout`, ciascuno con argomenti variadici `string|array|self` e ritorno `self`. Un nodo è un argomento valido di `build`, `tab`, `col`, `row` e `section`; l’annidamento non ha tetto.

- `FormLayout::build(string|array|self ...$children): self` — radice. La si ritorna da `layout()` di un `Create` o di un `Edit`. Con `layout()` a `null`, `Form` costruisce lo stesso `build` impilando i nomi degli attributi nell’ordine di `scheme()`. Il form occupa la larghezza del contenuto, con o senza un `FormLayout` esplicito.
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

Sotto `lg` le colonne di una `row` vanno in pila; da `lg` in su restano affiancate. La scheda `show` non usa questo layout: resta l’elenco etichetta/valore. Il titolo di pagina ha una linea sotto. Salvataggio e Annulla stanno sopra e sotto la griglia, allineati a destra.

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
FormLayout::alert('warning', 'Una nota archiviata non compare in lista.');
FormLayout::alert('info', '<strong>Attenzione</strong>, controlla i codici.');
FormLayout::html('<p class="text-muted mb-3">I codici a barre sono facoltativi.</p>');
```

`EntityCreate` e `EntityEdit` usano il trait `Chikara\Concerns\PersistsModel`. Dopo la validazione chiamano `writeModel(Model $model, array $attributes, Request $request): void`, uguale per creazione e modifica.

Dentro `DB::transaction`, in ordine: `beforeSave(Model $model, array $attributes, Request $request): array` (sul default restituisce l’array invariato) può togliere o aggiungere chiavi; `fillValidated()` verifica `$fillable` e fa `fill()`; `$model->save()`; `afterSave(Model $model, array $attributes, Request $request): void` (default vuoto). Se `afterSave` lancia, la transazione annulla anche il `save()`. Il pacchetto non emette eventi propri sul salvataggio.

`EntityContext::validateAttributes(Request $request, array $attributes, ?Model $record = null): array` costruisce le regole solo dagli attributi `manageable` passati (`formAttributes()` di `scheme()` in `persist()`). Per ogni attributo: `$attribute->rules($record ?? newModel())` e, se serve, `itemRules()`. Il validator usa `$this->validationMessages()` (default array vuoto) e un array `$names` che mappa ogni chiave di regola a `EntityBlueprintAttribute::resolvedLabel()` (`label()` se impostata, altrimenti il nome colonna), così compare nel segnaposto `:attribute` dei messaggi Laravel. Dopo la costruzione, `afterValidation(Illuminate\Contracts\Validation\Validator $validator, Request $request, ?Model $record): void` (default vuoto) gira nel callback `after` del validator.

`EntityCreate::persist()` valida senza record caricato. `EntityEdit::persist()` fa `find($id)` prima di `validateAttributes(..., $model)` e poi `writeModel()` sullo stesso modello.

Chiave validata ma non in `$fillable` solleva `MassAssignmentException` con l’elenco degli attributi. Un attributo non `manageable` non entra nelle regole né nel POST del form entity.

`writeAttribute(Request $request, Model $model, EntityBlueprintAttribute $attribute, mixed $value): void` (stesso trait) converte stringa vuota in `null`, duplica la richiesta con un solo campo, valida con `validateAttributes($cell, [$attribute], $model)` e salva con `writeModel()` — stessi hook del form.

Un vincolo in più si aggiunge sull'attributo con `validate()`. Le regole del tipo (obbligatorietà, stringa, lunghezza) restano quelle dell'attributo. Il titolo della nota è il caso minimo:

```php
$scheme->string('title')->label('Titolo')->validate('min:5');
```

Il form entity, per ogni attributo, include la vista di `AttributeField::view()`. Il valore è `old($name, $model?->{$name})`. Login, password e account usano `<x-chikara::form.input>`: accetta `name`, `label`, `type` (default `text`), `value`, `required` e attributi Blade extra sull’`<input>`. Il tipo `password` non ristampa il valore. L’errore di validazione usa `@error` e la classe `is-invalid`.

`form/fields/date` formatta un `DateTimeInterface` come `Y-m-d`; una stringa usa i primi 10 caratteri. `autocomplete` è `off`. All’avvio, `chikara.js` aggancia Flatpickr (`altInput: true`): il testo visibile segue la lingua di `document.documentElement.lang` (formato di `calendarAltFormat`); il valore inviato resta `Y-m-d`. Con `altInput`, `name` resta sull’input originale; `id` e `required` passano sull’input visibile perché il browser non valida un campo nascosto. `form/fields/datetime` usa `data-chikara-picker="datetime"`: un `DateTimeInterface` diventa `Y-m-d\TH:i`, una stringa con data e ora usa i primi 16 caratteri con la `T` al posto dello spazio. La stessa logica di lingua e di `altInput` vale per l’ora.

`form/fields/decimal` non arrotonda e non aggiunge un simbolo: stampa il valore del modello o di `old()`. `decimal()` usa quella vista.

`form/fields/boolean` è uno switch Bootstrap (`div.mb-3`, `form-check form-switch`). Se acceso, il POST porta `1`; se spento, solo il nascosto e quindi `0`. Lo stato iniziale segue `Field::isOn()` (`true`, `1`, `'1'`, `'on'`, `'true'`). L’errore di validazione usa la stessa chiave degli altri campi.

All’invio il form resta sulla pagina finché i controlli HTML visibili non sono validi: attributo `required` e i vincoli del `type` dell’input (`email`, `number`). Un listener su `submit`, se `checkValidity()` è falso, chiama `preventDefault()` e `reportValidity()`. Il `<form>` non ha `novalidate`. Regole di `scheme()` come `max`, `exists`, `in` e `boolean` si applicano solo sul server dopo l’invio. Data e datetime sono input di testo con Flatpickr: il formato lo controlla il picker, non il `type` HTML.

Il salvataggio è un pulsante con menu, allineato a destra, accanto ad Annulla. Sulla pagina Screen `$actions` è l’`ActionGroup` di `createHeading()` o `editHeading()`, stampato in testata; gli stessi bottoni tornano in fondo al form, perché `chikara::embed.screen-form` include il componente form. Il pulsante invia `after` con l’ultima azione scelta. Scegliere una voce del menu chiama `requestSubmit` sul pulsante submit principale, quindi passa dallo stesso controllo HTML5. Il menu elenca le tre azioni: sceglierne una la esegue e la ricorda nel browser, chiave `chikara-save-after`. La stessa scelta torna su ogni form di risorsa, in creazione e in modifica. Senza una scelta precedente il pulsante è «Salva e torna».

| Voce | `after` |
| --- | --- |
| Salva e torna | `index` |
| Salva e continua | `stay` |
| Salva e nuovo | `create` |

Annulla torna alla lista. Login, password e account usano il componente namespaced `<x-chikara::form.input>`. Il form dell’entità include le viste `form/fields`.

La scheda Screen stampa `{!! $show !!}` dalla vista `{slug}.show`. L'embed `chikara::embed.show` stampa `label` e il valore per ogni campo visibile, senza schema di disposizione. In `forScreen()` include anche le board allegati. Un booleano stampa `chikara::chikara.yes` o `chikara::chikara.no` (nelle linghe del pacchetto, per esempio Sì/No o Yes/No). `null` e stringa vuota restano vuoti; i valori non «accesi» (tra cui `0` e `false`) stampano il no; `true`, `1`, `'1'`, `'on'` e `'true'` stampano il sì. I campi scelta (`select`, `search`, `check` e i `relation_*`) stampano il valore salvato (chiave scalare, id o, se multiplo, la serializzazione grezza della colonna `json`), senza risolvere etichette da `choices` o dal modello collegato. Una data stampa `Y-m-d` quando il valore è un `DateTimeInterface` o una stringa che inizia con quella forma; un altro `DateTimeInterface` stampa `Y-m-d H:i:s`. Una riga ripetibile stampa, per ogni riga che è un array, etichetta e valore dei figli visibili. Gli altri tipi stampano il valore. Se l’update è consentito, il controller scheda mette il link Modifica in `$actions`.

## Embed

Liste e form di create, update, delete e show si stampano con gli stessi embed sia nelle pagine Screen sia fuori: vista custom, return di un controller, corpo di una risposta Ajax. Sulla pagina Screen l'embed è in modo `forScreen()`: niente token sulla lista, niente segno né frammento sul form, Crea e Salva restano in `$actions`. Persistenza e regole restano `persist()` / `remove()`. Un POST Screen senza frammento fa il redirect di sempre.

Non esiste una classe Embed per entità. `Chikara\Embed\Listing` e `Chikara\Embed\Form` configurano solo presentazione e tipo di risposta; persistenza e regole restano su `EntityCreate`, `EntityEdit` e `EntityDelete`. Entrambe implementano `Illuminate\Contracts\Support\Htmlable`: in Blade si stampano con `{{ $listing }}` o `{{ $form }}`. Non sono sottoclassi di `View`.

### Lista (`Chikara\Embed\Listing`)

| Metodo | Tipo / default | Effetto |
| --- | --- | --- |
| `of(class-string<EntityDefinition> $definition)` | obbligatorio | Costruisce la lista; definizione non valida → `InvalidArgumentException`. |
| `context(class-string<EntityContext> $class)` | opzionale | Lega un `EntityContext` dell’app costruito con la stessa definizione di `of()`: da lì arrivano `scheme`, `order`, `filters` e `query` (non l’`Index` predefinito). Classe inesistente → `InvalidArgumentException`. Classe che non estende `EntityContext` → `InvalidArgumentException`. Contesto la cui definizione non coincide con `of()` → `InvalidArgumentException`. |
| `columns(string ...$names)` | opzionale | Limita e ordina le colonne rispetto al contesto legato (`Index` senza `context()`, altrimenti la classe passata a `context()`). Nessun argomento → `InvalidArgumentException`. Nome non in lista → `InvalidArgumentException`. |
| `where(string $column, mixed $operator, mixed $value = null)` | opzionale, ripetibile | Vincolo fisso sulla query del listing (non è un filtro utente), dopo la `query()` del contesto legato. Due argomenti: operatore `=`. Operatori ammessi: `=`, `!=`, `<>`, `<`, `>`, `<=`, `>=`, `like`, `not like`. La colonna è un identificatore oppure `tabella.colonna`. Colonna non valida → `InvalidArgumentException`. |
| `actions(bool $enabled = true)` | default `true` | `false` toglie la colonna Azioni (Scheda, Modifica, Elimina) e non chiama gli hook di riga. Non nasconde pulsanti custom: quelli restano colonne definite nel contesto dell’app. |
| `adapter(class-string<Adapter> $class)` | default `Chikara\Tables\StaticAdapter` | Altra classe che estende `Chikara\Tables\Adapter`; es. `Chikara\DataTables\DatatablesAdapter` per Ajax su `{slug}/rows`. |
| `forScreen(Context $context)` | — | Modo pagina Screen: usa il contesto di `listingContext()`, `rows` senza token, inline se il contesto lo porta, Crea fuori dalla tabella. Ignora una dichiarazione extra `allow`. |
| `allowAny(string\|array\|null $permissions = null, string\|array\|null $roles = null)` | opzionale | Dichiara un controllo extra `allowAny()` **in aggiunta** al gate `list` della Screen (non sostituisce `canList`). Uno `string` diventa un elenco di un elemento. Servono almeno un permesso o un ruolo utilizzabile. L’ultima dichiarazione extra sulla stessa istanza vince. In autorizzazione il chiamante usa `Allowable`. |
| `allowAll(string\|array\|null $permissions = null, string\|array\|null $roles = null)` | opzionale | Come `allowAny()`, con controllo extra `allowAll()`: ogni permesso e ogni ruolo nominati. |
| `allowUntil(string\|array\|null $permissions = null, string\|array\|null $roles = null)` | opzionale | Come `allowAny()`, con controllo extra `allowUntil()`. Sull’embed servono comunque almeno un permesso o un ruolo: liste vuote non aprono l’embed all’ospite. |
| `isSuperadmin()` | opzionale | Dichiara un controllo extra `isSuperadmin()`. |
| `with(array $data)` | opzionale, bag vuoto | Accetta solo un array associativo JSON-safe (scalari, `null`, array annidati). Oggetti, risorse, closure, float non finiti, array lista o chiavi non stringa → `InvalidArgumentException`. Una seconda chiamata unisce le chiavi; sull’omonima vince l’ultimo valore. Il bag viaggia nel token lista e viene iniettato in Index e Adapter (vedi sotto). |
| `fromToken(string $token)` | — | Ricostruisce il listing dal token (`Crypt::encryptString` di un JSON con `exp` a 24 ore), incluso il bag `with`. Token illeggibile, scaduto o incoerente → `404`. Chiave `with` assente in token vecchi → bag vuoto; `with` malformato → `404`. |

Esempio:

```php
\Chikara\Embed\Listing::of(\App\Entities\Note\Definition::class)
    ->columns('title', 'body')
    ->where('published', true)
    ->actions(false)
    ->adapter(\Chikara\DataTables\DatatablesAdapter::class);
```

`toHtml()` autorizza la lista: **senza** dichiarazione extra, `OperationGate::authorizeDefinition(..., 'list')` come prima (Screen legata → `canList`; definizione senza Screen → regole `allowsDefinition()` / modello descritte sopra; negato → 403). **Con** una dichiarazione extra, passa chi supera il gate `list` **oppure** chi supera il controllo `Allowable` dichiarato; non è un sostituto di `canList` per menu, indice o altre rotte dell’entità. Apre l’adapter con `Adapter::open()` sull’`Index` predefinito dell’entità; se è stato chiamato `context()`, l’adapter passa a quel `EntityContext` prima di costruire la lista. Chiama `Adapter::useWith()` con il bag di `with()` così Index e adapter leggono `getWith()` già in questo render (anche in `forScreen()` sulla stessa richiesta). Dal builder del contesto legato applica i `where` del listing, limita le colonne se richiesto, imposta le azioni di riga e rende `chikara::embed.listing` (wrapper `data-chikara-listing`, poi `<x-chikara.table>`). Fuori da `forScreen()` il wrapper porta il token e `inlineUrl` resta `null` (nessuna matita inline in embed, anche con dichiarazione extra e anche se l’utente ha `canInline` sulla Screen). Con `forScreen($context)` il token è vuoto, `rows` non porta `_chikara_embed`, e `inlineUrl` arriva dal contesto Screen. Gli URL show/edit/destroy compaiono solo con azioni attive, rotta registrata e permesso **Screen** dell’operazione (`allowsDefinition` su show/edit/delete o soft-delete): la dichiarazione extra non apre i link di riga a chi ha solo il permesso extra. Per **Elimina** in lista, se l’entità è soft-delete e il permesso `softDelete` c’è, l’URL punta alla rotta `soft-delete`; altrimenti alla rotta `delete`. `actions(false)` nasconde le azioni di riga e non chiama `EntityIndex::rowActions()` né `Adapter::rowActions()`, anche se il bag suggerirebbe altrimenti.

**Adapter statico.** Le righe escono dal builder vincolato in pagina, al massimo `chikara.tables.max_length`; non c’è `dataUrl` né Ajax. Le azioni di riga sono lo stesso `ActionGroup` di DataTables, con lo stesso ordine (predefinite, `EntityIndex::rowActions()`, poi `Adapter::rowActions()`). L’intestazione Azioni compare solo se almeno una riga del payload ha un’azione visibile; le altre righe possono avere cella vuota. `Listing::actions(false)` o `useRowActions(false)` tolgono la colonna.

**DataTable.** Con `DatatablesAdapter`, fuori da `forScreen()` `dataUrl` è la rotta `chikara.{slug}.rows` con query `_chikara_embed` (`Chikara\Embed\Constraint::QUERY`) uguale al token cifrato. Con `forScreen($context)` `dataUrl` è l'URL `rows` del contesto Screen, senza token. Il payload JSON include definizione, colonne (o `null` se non limitate), `where`, `actions` (booleano: mostra o nasconde le azioni di riga), classe adapter, `context` (`class-string<EntityIndex>` o `null` per l’`Index` predefinito), opzionale `allow` con `method`, `permissions` e `roles` (nome del controllo Allowable e liste di stringhe), opzionale `with` (bag JSON-safe da `Listing::with()`), e scadenza 24 ore. La posizione della colonna Azioni non è nel token: segue solo `settings()` su adapter e Index legato. Un token vecchio che porta ancora la chiave `actionsAtStart` o `perRowActions` si decifra senza `404`; quelle chiavi si ignorano. La colonna Azioni segue la probe senza record: resta se la lista può avere azioni, anche con celle vuote su alcune righe Ajax. `allow` assente nel token significa nessun extra; forma `allow` illeggibile → `404`. Chiave `with` assente in token vecchi → bag vuoto; `with` malformato → `404`. Un token senza `method` vale `allowAny()`. Il token si legge da query o body POST. **Righe:** senza `_chikara_embed` sulla richiesta `rows`, vale solo il gate `list` della Screen (`authorizeOperation('list')`) e `getWith()` sull’Index/adapter resta vuoto. Con token ma senza `allow` nel payload, stesso gate `list`. Con token che include `allow`, passa `canList` **oppure** `allowDeclared()` sulla dichiarazione decodificata; token non decifrabile, definizione diversa dalla Screen del controller, o scaduto → `404`. Chi ha **solo** il permesso/ruolo extra non può chiamare `rows` senza portare il token generato dall’embed (né ottiene indice, menu o `canList` generale). Con il parametro, `Chikara\Tables\Adapter` decifra il vincolo, verifica definizione e scadenza, lega il bag `with` tramite `hydrateWith()` (e lo passa all’Index), e se `context` nel token non è `null`, imposta quel contesto con `forIndex()` su `EntityList::fromIndex()`. Contesto non valido o token corrotto → `404`. Dopo un refresh, il JS può reinviare il token come `_chikara_listing` (vedi sotto).

Filtri, export e opzioni tabella restano quelli del contesto legato (`Index` o `EntityContext` da `context()`), per le colonne effettivamente mostrate.

### Form (`Chikara\Embed\Form`)

| Metodo | Effetto |
| --- | --- |
| `create(string $definition)` | `scheme()` di `EntityCreate`, form vuoto, action `store`. |
| `update(string $definition, string\|int $id)` | `scheme()` di `EntityEdit`, modello caricato. |
| `delete(string $definition, string\|int $id)` | Nessun campo; conferma e `POST` sulla rotta `delete` con `_method=DELETE` (`EntityDelete::remove()`, cancellazione definitiva con `forceDelete` se esiste). |
| `show(string $definition, string\|int $id)` | Campi di `EntityShow::fields()`, sola lettura in `chikara::embed.show` (nessun form, nessun frammento). |
| `forScreen()` | Corpo della pagina Screen. Niente segno, niente frammento, niente dichiarazione extra. Su `delete` → `BadMethodCallException`. Show in questo modo stampa anche le board allegati. |
| `id()` | Id HTML del form create/update, usato dai bottoni Salva in heading. |
| `returns()` | URL di ritorno del form create/update. |
| `record()` | Riga caricata su update o show. `null` su create e delete. |
| `refresh(string $selector = '')` | Dopo successo in frammento: selettore CSS del nodo da aggiornare. Su `show` → `BadMethodCallException`. Selettore con newline → `InvalidArgumentException`. |
| `allowAny()` / `allowAll()` / `allowUntil()` / `isSuperadmin()` | opzionale | Stesse regole di `Listing` (normalizzazione, errori, ultima chiamata vince). In aggiunta al gate dell’operazione sulla Screen (`create` / `edit` per update / `delete` / `show` tramite `gateOperation()`). |
| `with(array $data)` | opzionale, bag vuoto | Stesse regole di accettazione e merge di `Listing::with()`. Invalida la cache del form interno. Il bag è nel segno form (create/update/delete) e viene iniettato nei contesti dell’operazione in `toHtml()`. |

Se l’entità non espone l’operazione (manca Create/Update/Delete/Show sulla definizione), `InvalidArgumentException` con messaggio esplicito, non una pagina vuota.

`toHtml()` **senza** dichiarazione extra usa `authorizeDefinition()` sull’operazione come i controller. **Con** una dichiarazione extra, passa il gate dell’operazione **oppure** il controllo `Allowable` dichiarato (stessa logica della lista).

Create e update in modo embed rendono `chikara::embed.form` con `data-chikara-fragment` e un hidden `_chikara_embed` (`Chikara\Embed\Sign::FIELD`) con il **segno** cifrato (JSON con definizione, operazione `create`/`update`/`delete`, id eventuale, payload `allow` se dichiarato, opzionale `with` dal bag di `Form::with()`, scadenza 24 ore). Delete rende `chikara::embed.delete`. Con `forScreen()`, create e update rendono `chikara::embed.screen-form` senza segno e senza frammento. Lo show **non** mette il segno; in `forScreen()` include anche le board allegati. Durante il render embed del form create/update, il segno viene anche **tenuto** in container (`Sign::hold`) e accodato alle URL dei campi relazione; `Sign::attach()` lo aggiunge ad altre URL costruite nello stesso render. Con `refresh()` compaiono anche `data-chikara-refresh` e il hidden `_chikara_refresh` (stringa vuota = ricaricare la pagina corrente dopo il successo). Senza `refresh()`, il successo in frammento risponde `{"ok": true}` e lo script chiude solo la modale se il form sta dentro `.modal`.

Validazione: stesso `validateAttributes()` degli attributi `manageable` dello `scheme()` (in modifica con il record già caricato); salvataggio con lo stesso `writeModel()` e hook del form. Un POST incompleto fallisce come sulla pagina intera. Su `EntityCreate::persist()`, `EntityEdit::persist()`, `EntityDelete::remove()` e `archive()`, `bindSignWith()` lega il bag dal segno della richiesta prima di `scheme()` e validazione: un POST Screen senza segno lascia `getWith()` vuoto. I controller dell’app continuano a chiamare `persist($request)` senza cambiamenti.

### Bag `with()` e lettura `getWith()`

`Listing::with()` e `Form::with()` memorizzano un bag associativo JSON-safe (classe interna `Chikara\Embed\Bag`). Il codice applicativo legge i valori solo tramite:

- `Chikara\EntityContext::getWith(): Illuminate\Support\Collection` — su `EntityIndex`, `EntityCreate`, `EntityEdit`, `EntityDelete`, `EntityShow`;
- `Chikara\Tables\Adapter::getWith(): Illuminate\Support\Collection` — sulla lista e sull’adapter concreto.

Senza `with()` e senza legame da token/segno per la richiesta corrente, `getWith()` è una `Collection` vuota. Non decifrare `Constraint` o `Sign` dall’app; `EntityContext::useWith()` e `Adapter::useWith()` sono riservati al pacchetto.

**Inline DataTables.** `EntityEdit::writeAttribute()` (inline) e `DatatablesAdapter::saveCell()` usano `getWith()` sull’adapter: il bag del token lista è disponibile solo se `_chikara_embed` è già presente nella richiesta inline (query o body). La PATCH inline predefinita della Screen non invia il token, quindi `getWith()` resta vuoto in inline Screen salvo che non si aggiunga il token all’URL o al corpo. Sulle liste embed `inlineUrl` resta `null`.

**Relazioni e allegati.** `RelationController` e `AttachmentController` legano il bag dal segno form in query prima di leggere lo `scheme()` di Create/Edit quando serve.

### Frammento (`Chikara\Embed\Fragment`)

I segni valgono per create, update e delete in `EntityCreate::persist()`, `EntityEdit::persist()` e `EntityDelete::remove()` (non per `archive`/soft-delete via embed delete del form, che usa sempre `delete`).

| Segno | Valore | Uso |
| --- | --- | --- |
| `_chikara_fragment` / header `X-Chikara-Fragment` | `1` | Richiesta frammento: risposta senza redirect al comportamento pieno. |
| `_chikara_check` / header `X-Chikara-Check` | `1` | Solo con frammento: valida senza salvare. Valido → JSON `{"valid": true}` e header `X-Chikara-Valid: 1`. |
| `_chikara_refresh` | stringa (anche vuota) | Presente nel POST dopo `refresh()`: guida la risposta di successo. Assente → JSON `{"ok": true}`. Vuoto → JSON `{"reload": true}` e header `X-Chikara-Reload: 1` (ricarica `window.location`, non l’indice dell’entità). Con selettore → header `X-Chikara-Refresh` con quel selettore. |
| `_chikara_listing` | token | Inviato dal JS se nel selettore c’è `[data-chikara-listing]`: corpo HTML della lista rigenerata e stesso header `X-Chikara-Refresh`. Altrimenti JSON `{"refresh": "<selettore>"}`: lo script rilegge la pagina corrente e copia l’innerHTML del nodo trovato nel DOM della risposta. |

Validazione fallita con frammento: HTTP `422`, corpo HTML del form con errori (input ripristinato da sessione tramite `flashInput`, eccettuati `_token` e i campi il cui `field()->type()` è `password`); se il POST porta un segno coerente con operazione e id, il form rigenerato **ripristina** la dichiarazione extra dal segno (`restoreAllow`) e il bag (`restoreWith`) così l’HTML resta coerente con il segno; lo script sostituisce il form e reinizializza picker e Select2. Per trovare i campi password nel 422, `Fragment` istanzia Create/Edit legando il bag dal segno della richiesta.

Senza frammento (submit normale della pagina intera), il flusso resta il redirect di sempre; `refresh()` non influenza quel caso.

### JavaScript

`packages/chikara/resources/js/chikara.js` intercetta il `submit` dei form con `data-chikara-fragment`, invia `FormData` con i segni sopra, header `X-Chikara-Fragment: 1` e `X-Requested-With: XMLHttpRequest`. Su `401` o `419` ricarica la pagina. Su successo con refresh HTML chiama `initFormPickers`, `initSearchSelects` e `window.chikaraInitTables` sul nodo aggiornato. Chiude la modale Bootstrap che contiene il form quando previsto.

`packages/chikara/resources/js/datatables.js` espone `window.chikaraInitTables(root)` per inizializzare `[data-chikara-table]` dentro un nodo inserito dopo il load (embed refresh o markup Ajax).

### Permessi

Senza dichiarazione extra su `Listing` o `Form`, nulla cambia: embed e controller usano `OperationGate` / `authorizeDefinition()` (update embed → gate `edit`) con la logica Screen / modello già descritta; `can*` negato → 403.

Con una dichiarazione extra, il controllo è sempre **in più**, mai al posto del gate Screen:

| Contesto | Senza segno/token extra | Con dichiarazione extra nel token o nel segno form |
| --- | --- | --- |
| HTML lista (`Listing::toHtml`) | Solo `list` | `list` **oppure** il controllo Allowable dichiarato |
| `rows` / `EntityController::authorizeRows` | Solo `list` | Token con dichiarazione: `list` **oppure** `allowDeclared()`; token senza dichiarazione: solo `list`; nessun token: solo `list` |
| Inline cell (`authorizeInline`) | Solo `inline` | Token lista con dichiarazione: `inline` **oppure** `allowDeclared()` (l’embed non espone comunque `inlineUrl`) |
| HTML form (`Form::toHtml`) | Gate operazione | Gate operazione **oppure** il controllo Allowable dichiarato |
| Scritture `store` / `update` / `delete` / `softDelete` | Solo gate operazione | Hidden `_chikara_embed` coerente: gate **oppure** `allowDeclared()` sul segno; segno assente → solo gate; GET create/edit/show **ignorano** il segno in query |
| Relazione Ajax (`RelationController`) | `create` **oppure** `edit` sulla Screen dell’URL | Stesso gate **oppure** segno form di create/update sulla stessa definizione che passa `allowDeclared()` |
| Attachment Ajax e download bozza | Gate `create`/`edit` sulla definition in sessione | Stesso gate **oppure** segno form coerente con operazione e id bozza |

Permessi e ruoli dichiarati non viaggiano in chiaro dal browser: solo payload cifrati nel token lista o nel segno form. Campi plain come `permissions` o `allow` nel POST **non** concedono accesso.

Un utente che passa **solo** tramite la dichiarazione extra vede l’embed (e le righe se porta il token lista, o salva se porta il segno del form), ma **non** acquisisce `canList`, voci di menu, pagina indice o `rows` senza token; i link show/edit/delete nell’embed restano legati ai `can*` Screen.

## Menu

Il menu dell’applicazione sta in due file di configurazione. `config/menu/top.php` è la barra in alto, `config/menu/sidebar.php` è la colonna a sinistra. Laravel li espone come `config('menu.top')` e `config('menu.sidebar')`. `ChikaraServiceProvider` svuota il registro in `register()` e in `boot()` chiama `MenuLoader`, che legge i due elenchi. I file restituiscono array di stringhe e di `::class`: `config:cache` li accetta. L’URL di una rotta si calcola al disegno.

Ogni voce ha `label` e, se serve, `icon` (nome Tabler). L’ordine è quello del file: non c’è una chiave di posizione. Un elemento con `children` è un gruppo. Senza figli è un link: `route` è il nome di una rotta, `url` è un indirizzo `http` o `https`, `screen` con `action` apre la Screen. Un gruppo non porta anche `route`, `url` o `screen`. Due gruppi con la stessa etichetta, nello stesso file, diventano un solo gruppo: il primo tiene icona, permesso e ruoli; i figli si sommano nell’ordine in cui compaiono. La stessa etichetta nei due file resta due voci, una per barra. Per averla su entrambe le barre si ripete l’elemento. Un figlio senza `icon` riceve l’icona `point`.

Un elemento `['divider' => true]` è una linea. `['divider' => 'Anagrafiche']` è il titolo di una sezione. Vale al primo livello e dentro `children`, e non ha altre chiavi: `label`, `icon`, `route`, `url`, `screen`, `children`, `permission` e `roles` sollevano `InvalidArgumentException`. Un valore diverso da `true` o da una stringa non vuota fa lo stesso. Non è un link e non tiene aperto un gruppo. Al disegno restano i divider che separano due voci visibili. Uno in cima, in fondo, o rimasto attaccato a un altro perché le voci in mezzo sono nascoste, non si disegna: di due divider attaccati resta quello che introduce il blocco seguente. Nella sidebar il titolo è una riga in maiuscoletto; con la colonna compressa il divider di primo livello diventa una lineetta accanto alle icone, e quello nei figli resta nel riquadro. Nella topbar la linea è verticale. Nel dropdown la linea è `dropdown-divider` e il titolo è un `dropdown-header`.

Una voce con `screen` e `action`, al primo livello o tra i figli, apre la Screen. `index` chiama `canList()`, `create` chiama `canCreate()` (entrambi via `Allowable` / `Access` nei default). `permission` è un permesso in più, controllato con `Allowable::allowAny()` sull’utente della guard. `roles` è un elenco di nomi: ne basta uno, valutato con `MenuAccess::anyRole()` → `Allowable::allowAny()`. Lista `roles` vuota: nessun vincolo ruolo aggiuntivo. Senza utente, un ruolo richiesto nasconde la voce. Un ruolo inesistente non interrompe la pagina (negato). Permesso dell’operazione, `permission` e `roles` si sommano: servono tutti quelli presenti. Lo stesso vale per un link e per il gruppo. Superadmin di pannello (`superadmin_roles`) vede la voce anche se chiede un altro ruolo o un altro permesso. Un gruppo senza figli visibili non si disegna. Un divider tra quei figli non lo tiene aperto. Nascondere la voce non protegge la rotta: quella resta a carico del controller.

`chikara:entity create` e `chikara:entity edit` inseriscono in `config/menu/top.php` un blocco `// @chikara:menu-begin {slug}` … `// @chikara:menu-end {slug}`, in fondo al file, con Elenco se c’è la lista e Aggiungi se c’è la creazione. `chikara:entity remove` toglie quel blocco. Se la classe è citata fuori dai marcatori, il file non viene riscritto.

`config('chikara.topbar')` e `config('chikara.sidebar')` decidono se la barra si disegna. Manca la chiave, oppure vale `null`: la barra c’è. `false` la nasconde e lascia le voci registrate. Spegnere entrambe lascia il contenuto e una striscia con il tema e l’avatar utente. Il login, da ospite, non mostra né l’una né l’altra.

`Chikara::topbarItems()`, `menuItems()` (alias della topbar) e `sidebarItems()` leggono `MenuRegistry`.

Esempio, `config/menu/top.php`:

```php
<?php

use App\Entities\NoteEntity;

return [
    [
        'label' => 'Note',
        'icon' => 'notebook',
        'children' => [
            ['screen' => NoteEntity::class, 'action' => 'index', 'label' => 'Elenco', 'icon' => 'list'],
            ['screen' => NoteEntity::class, 'action' => 'create', 'label' => 'Aggiungi', 'icon' => 'plus', 'roles' => ['admin']],
        ],
    ],
];
```

Esempio, `config/menu/sidebar.php`:

```php
<?php

return [
    [
        'label' => 'Pannello',
        'route' => 'chikara.dashboard',
        'icon' => 'layout-dashboard',
        'permission' => 'view_dashboard',
    ],
];
```

La chiave `icon`, sul gruppo o sulla voce, è il nome di un’icona Tabler (`notebook`, anche con prefisso `ti-`). In pagina: `<i class="ti ti-{nome}">`. Font `@tabler/icons-webfont` via `chikara.css`.

Le barre si vedono solo con un utente autenticato. Nella topbar una voce con figli è un dropdown; le altre sono link. Nella sidebar una voce con figli è un gruppo apribile; le altre sono link. L’icona, se c’è, sta prima dell’etichetta. Senza icona la sidebar mostra la prima lettera della voce di primo livello. Un figlio senza icona mostra il pallino `point`. La voce il cui path coincide con la richiesta ha la classe `active` e `aria-current="page"`. Il gruppo che contiene quella voce parte aperto.

Con topbar e sidebar insieme, il nome e il logo occupano la cella a sinistra della riga in alto, larga quanto la sidebar. Il menu della topbar parte dal bordo del contenuto. Se la sidebar è spenta, nome e logo tornano nella topbar. Se la topbar è spenta, stanno in cima alla sidebar.

Da `lg` in su la sidebar è una colonna di 16rem. Il bottone in cima la comprime a 4.25rem con una transizione sulla larghezza: restano le icone, e la cella del logo si restringe con lei. La scelta resta in `localStorage` con chiave `chikara-sidebar-collapsed`. Compressa, il mouse o il focus su un’icona apre un riquadro con l’etichetta e, se la voce ha figli, il sottomenu. Sotto `lg` la compressione non si applica: la sidebar è un offcanvas e un bottone nella topbar la apre. Select skin, selettore tema (tre icone) e avatar utente stanno nella topbar. L’avatar mostra le iniziali del nome, o della email se il nome manca, e apre un menu con nome, email, account e uscita. Se la topbar è spenta e la sidebar è accesa, stanno in fondo alla sidebar e il menu si apre verso l’alto.

## Lista nel browser

La pagina Screen `{slug}.index` stampa l'embed lista dentro la card. `chikara::embed.listing` non ha un form di filtri sopra la tabella. Dentro c’è `<x-chikara.table>`, che include la vista dell’adapter. Per DataTables è `packages/chikara/resources/views/tables/datatables.blade.php`: gli attributi `data-chikara-*` stanno su quella tabella e DataTables si inizializza su `[data-chikara-table]`.

Opzioni fisse:

| Opzione | Valore |
| --- | --- |
| `serverSide` | `true` |
| `processing` | `true`. Finché la richiesta delle righe non torna, un velo copre la tabella con lo spinner e la scritta Elaborazione (Processing se la lingua non è italiana). Vale per filtri, ricerca, ordinamento e cambio pagina. |
| `stateSave` | `true` |
| `stateDuration` | `0`, lo stato resta finché non si azzera |
| `searchDelay` | `400` |
| `scrollX` | `true`, salvo con `:responsive` sul componente |
| `pageLength` | `25` |
| `lengthMenu` | `10`, `25`, `50`, `100` |
| `ajax` | URL `rows` dell'entity (`chikara.{slug}.rows`) |

Su `{slug}/rows`, `DatatablesAdapter` forza `search.regex` e `columns.*.search.regex` a `false`: regex dal client non si applicano. `length` passa da `Chikara\Support\TableLimit::page()` con tetto `chikara.tables.max_length`. Un errore SQL in `ajax()` risponde JSON con `error` uguale a `chikara::chikara.error.query`, righe vuote e il dettaglio sul canale di log `chikara`.

Il layout di partenza è `topStart: pageLength` e poi `buttons`, `topEnd: search`, `bottomStart: info`, `bottomEnd: paging`. `Index::settings()` con `paging` a `top` o `both` sposta o raddoppia il paginatore; lunghezza pagina, bottoni e ricerca restano sulla riga più in alto. `pageLength` è il menu «Mostra _MENU_ elementi»: la scelta resta nello stato salvato della tabella.

Senza altre chiamate la lista è classica: si cambia pagina con i bottoni e le colonne scorrono in orizzontale. `scroll` e `compact` si accendono da `Index::settings()`, o da `settings()` sull’adapter quando l’indice non scrive quella chiave. La vista `chikara::embed.listing` legge prima la variabile di vista omonima, se quella vista l’ha ricevuta, e altrimenti il booleano in `settings` del payload tabella. Sulla pagina Screen l'embed lista è una vista a sé: una variabile passata solo a `{slug}.index` non arriva a `chikara::embed.listing`. `responsive` resta solo variabile di vista e, sull'embed Screen, vale `false` se l'embed non la riceve.

Con `scroll` risolto a `true` il componente tabella mette `data-chikara-scroll="1"`. Il corpo scorre, `scrollY` parte da `40vh` e poi occupa lo spazio rimasto nella finestra (almeno 240px), `scrollCollapse` è attivo e i bottoni di pagina non compaiono. La paginazione resta accesa, perché Scroller la usa per chiedere le righe al server. Al ricarico la barra torna sulla riga salvata e quel blocco viene ridisegnato sull’altezza definitiva del corpo.

Con `compact` risolto a `true` la tabella porta `data-chikara-compact="1"` e le classi `table-sm` e `chikara-compact`. Il padding delle celle si riduce e il filtro non impone più i 10rem di larghezza minima: la colonna segue titolo, filtro e valore. Con `compact` a `false`, il filtro resta largo almeno 10rem.

Con `responsive` a `true` (`data-chikara-responsive="1"`), le colonne che non entrano nella finestra si chiudono: resta il controllo per riaprirle nella riga figlia, e il filtro resta sotto l’intestazione delle colonne ancora visibili. `scrollX` in quel caso è spento. Se la stessa lista chiede anche lo scorrimento, vale il responsive e lo scorrimento resta spento.

Lo stato salvato scrive `data.chikara = 6` e, se ci sono filtri, `data.chikaraFilters`. Al caricamento lo stato si tiene solo se quel valore è `6` e il numero di colonne salvate coincide con quelle della pagina. Uno stato di una versione precedente della tabella viene scartato.

Copia, CSV, Excel e Stampa compaiono solo con `data-chikara-export="1"` (da `:export` sul componente, che segue `DatatablesAdapter::exports()`). Dettagli in [tabella/export.md](tabella/export.md). Colonne resta finché il plugin `columns` è acceso; spento, la tabella porta `data-chikara-colvis="0"`. Azzera filtri compare se `data-chikara-filters` non è vuoto: svuota confronti e tendine e ridisegna, senza toccare la ricerca globale né l’ordinamento. Con filtri attivi il bottone aggiunge il numero in un badge primario. La pagina può passare `filters` vuoto o senza alcune colonne: spariscono quei controlli, e con l’elenco vuoto sparisce anche Azzera filtri. Con il plugin `filters` acceso, il JSON su `{slug}/rows` applica un filtro se la richiesta lo porta. Con il plugin spento quei confronti non si applicano. La posizione del paginatore sta in `data-chikara-paging` (`bottom`, `top` o `both`).

Lista con `EntityIndex`: `DatatablesAdapter` e `StaticAdapter` stampano la colonna Azioni e i pulsanti Tabler dal server quando ci sono URL show, edit, destroy e permessi coerenti (o azioni custom negli hook). Sulla pagina Screen, Crea sta in `$actions` della vista `{slug}.index`. Dopo le azioni predefinite, `EntityIndex::rowActions()` e poi `Adapter::rowActions()` possono cambiare layout e voci; l’adapter ricostruisce il gruppo per ogni riga e passa il record corrente negli hook (`null` nella probe DataTables). Posizione colonna e visibilità statica vs DataTables: [tabella/colonne.md](tabella/colonne.md). `Listing::actions(false)` e `useRowActions(false)` saltano entrambi gli hook.

Lista **scritta a mano**: se la tabella non ha già una colonna con classe `chikara-actions` e almeno uno tra `data-chikara-show`, `data-chikara-edit` e `data-chikara-destroy` è impostato, il JS aggiunge in coda la colonna Azioni con etichette testuali. `data` è `id`, non è ordinabile né ricercabile, classi `text-end text-nowrap chikara-actions chikara-no-export chikara-no-print`. L’ordine è Scheda, Modifica, Elimina. Elimina è un form `POST` con `_token`, `_method=DELETE` e `data-chikara-delete`. Il confirm usa `data-chikara-confirm` (`chikara::chikara.delete_confirm`).

Le etichette di DataTables sono italiane quando `document.documentElement.lang` inizia con `it`. Altrimenti sono quelle inglesi. Date, numeri e nomi del calendario seguono la locale dell’utente, anche quando le etichette restano in inglese: vedi [tabella/render.md](tabella/render.md).

## Login, account, errori, lingua

Login: email e password obbligatorie. Remember è il checkbox `remember`. Credenziali sbagliate: errore sul campo email con `chikara::chikara.auth.failed`. Login, invio link di reset (`AttemptLimiter`, bucket `password-email`) e POST di reset (`password-reset`) accettano al più cinque tentativi al minuto per bucket, email normalizzata e IP; oltre il limite, `ValidationException` sul campo `email` con `chikara::chikara.auth.throttle` (`:seconds` = attesa). Login o reset riusciti azzerano il rispettivo contatore. Non esiste una chiave di config per il limite.

Reset password: i metodi di Laravel `Password::sendResetLink` e `Password::reset`. Il messaggio di stato è la traduzione Laravel della costante ritornata dal broker. La password nuova usa `Password::defaults()` e la conferma e viene salvata con `Hash::make`.

Account: nome obbligatorio senza `current_password`. Email obbligatoria, univoca su `users` ignorando l’utente corrente; se l’email cambia serve `current_password`. Password opzionale con conferma e `Password::defaults()`; se compilata serve `current_password` e il valore si salva con `Hash::make`. Password vuota: non si riscrivono email né hash.

Pagine 403, 404 e 419 del pannello: `Chikara\Exceptions\Renderer` le disegna con le view del pacchetto se il path è il prefisso del pannello e la richiesta non è ajax né `expectsJson()`. Su ajax o JSON risponde con corpo JSON e lo status corrispondente. Una `TokenMismatchException` diventa 419. Una `AuthorizationException` diventa 403. Le altre eccezioni HTTP usano il loro status, e il renderer interviene solo per 403, 404 e 419. Fuori dal prefisso la risposta resta quella di Laravel.

Le stringhe del pannello stanno in `packages/chikara/lang/it/chikara.php` e `lang/en/chikara.php`, gruppo `chikara::chikara`. Il codice le legge con `__('chikara::chikara.chiave')`. L’assistente usa il sotto-gruppo `assistant` (titolo, invio, elimina, messaggi vuoti ed errori).

## Assistente AI

Assistente conversazionale nella shell del pannello, per l’utente Laravel già autenticato sul guard di Chikara (`config('chikara.auth.guard')` o default). Non è una schermata entity. Se `chikara.ai.permission` è valorizzato, serve quella ability; altrimenti basta l’accesso al pannello.

### Abilitazione nel progetto

1. `composer require dottwatson/chikara` porta già `laravel/ai` come dipendenza transitiva del pacchetto.
2. Pubblicare gli artefatti di `laravel/ai` nell’applicazione che consuma il pacchetto, non nel repository del pacchetto: `php artisan vendor:publish --provider="Laravel\Ai\AiServiceProvider"` copia la migrazione delle conversazioni (nome con timestamp, per esempio `create_agent_conversations_table`), `config/ai.php` e gli stub in `stubs/`. Poi `php artisan migrate`.
3. L’agente usa `config('chikara.ai.provider')`, default `deepseek` (`CHIKARA_AI_PROVIDER`). La chiave sta in `config/ai.php` sulla voce `providers.deepseek.key`, letta da `DEEPSEEK_API_KEY`. Senza chiave valida lo stream del modello fallisce; il manuale non fissa un valore di esempio. `CHIKARA_AI_MODEL` vuoto lascia il modello di testo predefinito del provider (`deepseek-flash`).
4. In `.env` dell’applicazione: `CHIKARA_AI_ENABLED=true` (o `1`) per accendere l’UI e le rotte. Il system prompt, le skill e i tool aggiuntivi stanno in una classe `Chikara\Ai\Contracts\Profile`. Senza classe vale `CHIKARA_AI_INSTRUCTIONS`, o il default in `config/chikara.php` del pacchetto. Questa applicazione usa `App\Ai\AssistantProfile`, agganciata in `AppServiceProvider`. Il permesso `assistant` è impostato lì come `chikara.ai.permission`.

`chikara:install` non pubblica migrazioni né config di `laravel/ai` e non imposta `CHIKARA_AI_ENABLED`. Resta spento finché l’app non completa i passi sopra.

Con l’assistente spento: nessun pulsante in `layouts/partials/tools.blade.php`, nessun include di `layouts/partials/assistant.blade.php`, rotte `chikara.ai.*` assenti.

### Agente

`Chikara\Ai\Assistant` implementa `Laravel\Ai\Contracts\Agent`, `HasTools`, `HasSkills` e `RemembersConversations`. `instructions()`, `skills()` e i tool oltre al file arrivano dal profile (`config('chikara.ai.profile')`, altrimenti `Chikara\Ai\DefaultProfile`). `provider()` e `model()` leggono `chikara.ai.provider` e `chikara.ai.model`. Il controller passa l’utente autenticato al costruttore. Metodi usati dal controller: `forUser($user)` per una conversazione nuova, `continue($conversationId, as: $user)` per riprendere; `stream($message, $images)->usingAgentUserInteractionProtocol()` per la risposta SSE. Le immagini (JPEG, PNG, GIF, WebP, fino a 4 MB) diventano `StoredImage` sul disco `chikara-ai`, sotto `{id utente}/inbox/`. CSV e xlsx (fino a 2 MB) non sono allegati del provider: `IncomingAttachments` li legge con OpenSpout e incolla la tabella nel testo, al massimo 4 file, 200 righe e 40 colonne. Un CSV con più `;` che virgole si legge con il punto e virgola. DeepSeek rifiuta i documenti, quindi PDF, xls e xlsm non passano. `HasSkills` fa aggiungere a `laravel/ai` il tool `LoadSkill`: il modello vede nome e descrizione di ogni skill e ne carica il testo solo quando serve. Una skill è una cartella in `resources/skills/{nome}/SKILL.md` con front matter YAML `name` e `description`, poi le istruzioni. Il tool di file è `Chikara\Ai\Tools\GenerateFile`: scrive un CSV, un Excel (xlsx) o un PDF sul disco privato `chikara-ai` (`storage/app/private/chikara-ai`, registrato dal service provider se l’app non definisce già quel disco) e restituisce l’URL di download con la query `name` (il nome ripulito del file). Nessun tool di dominio né accesso ai dati dell’applicazione. Il modello non riceve un percorso libero: il file sta in `{id utente}/{uuid}.{estensione}` e il nome scaricato è ripulito. `Laravel\Ai\Providers\Tools\WebSearch` è un tool del provider, non una skill: lo eseguono Anthropic, OpenAI, Azure, Gemini, xAI, Groq e OpenRouter. DeepSeek lo scarta e non cerca sul web. `App\Ai\AssistantProfile::tools()` lo dichiara comunque, con al massimo 5 ricerche e paese `IT`. La stessa classe registra `App\Ai\Tools\SelectRecords`: legge solo righe, riceve un oggetto JSON (non SQL) e lo esegue sulle tabelle del gestionale elencate in `App\Ai\Query\Catalog`. Le skill `resources/skills/gestionale` e `resources/skills/select-query` spiegano il dominio e la forma del JSON.

### Rotte

Solo se `Chikara::aiEnabled()` è vero, prefisso `config('chikara.prefix')`, gruppo autenticato, middleware `AuthorizeAssistant`, controller `Chikara\Http\Controllers\AssistantController`:

| Metodo e path | Azione | Nome | Note |
| --- | --- | --- | --- |
| `GET ai/conversations` | `index` | `chikara.ai.conversations.index` | JSON: `id`, `title`, `updated_at`, conversazioni dell’utente, più recenti prima. |
| `GET ai/conversations/{conversation}` | `show` | `chikara.ai.conversations.show` | `{conversation}` è UUID (`whereUuid`). JSON titolo e messaggi; sui messaggi `user` con `name` se l’attributo `name` dell’utente non è vuoto. |
| `DELETE ai/conversations/{conversation}` | `destroy` | `chikara.ai.conversations.destroy` | Dopo `conversationBelongsTo()` sullo store, cancella messaggi e conversazione in Eloquent (lo store di `laravel/ai` 1.6.0 non espone delete) e le immagini in `{id utente}/inbox/`. Risposta 204. |
| `POST ai/messages` | `store` | `chikara.ai.messages.store` | Body JSON o multipart: `message` (max 8000, obbligatorio se non ci sono file), `conversation` UUID opzionale, `attachments[]` fino a 4 file (immagini, csv, xlsx). Continua o crea; stream SSE. Middleware `throttle:30,1`. |
| `GET ai/files/{file}` | `download` | `chikara.ai.files.download` | `{file}` è UUID (`whereUuid`). Scarica il CSV, Excel o PDF creato per l’utente autenticato. File assente o di un altro utente: 404. |

Ospite o sessione scaduta: `401` JSON sulle rotte ajax, come il resto del pannello. Utente autenticato senza `chikara.ai.permission`: `403`. Conversazione di un altro utente o id inesistente dopo il controllo proprietà: `404`.

### Interfaccia

- **Pulsante:** in `layouts/partials/tools.blade.php`, solo con `Chikara::aiAllowed()`. Icona Tabler `ti-sparkles`, classe `chikara-ai-open`, `data-bs-toggle="offcanvas"` verso `#chikara-ai`, etichetta da `chikara::chikara.assistant.open`. Compare nella topbar, nella sidebar (strumenti in basso) o nella barra strumenti quando topbar e sidebar sono spente.
- **Offcanvas:** vista `layouts/partials/assistant.blade.php`, inclusa da `layouts/panel.blade.php` solo per utenti autenticati e con `Chikara::aiAllowed()`. Bootstrap 5 `offcanvas-end`, id `chikara-ai`, larghezza `--bs-offcanvas-width: 80vw` su `.chikara-ai-panel`. Layout a due colonne: elenco conversazioni (16rem) e thread con messaggi più form.
- **Comportamento JS** (`mountChikaraAssistant` in `chikara.js`): all’apertura dell’offcanvas carica l’elenco; «Nuova conversazione» azzera il thread senza id; click sul titolo fa GET show; «×» chiede conferma (`assistant.delete_confirm`) e DELETE; invio fa POST multipart (testo, oppure solo allegati) con `Accept: text/event-stream`. Sotto il testo c’è una riga di strumenti: graffetta, ping e invio. Invio nel testo manda il messaggio; Maiusc+Invio va a capo. Il ping chiede al modello se la risposta precedente si è persa. La graffetta e l’incolla di un’immagine dagli appunti aggiungono un chip con rimozione; un’immagine ha l’anteprima. Ogni bolla ha un bordo, data e ora. Dopo lo stream, se c’erano allegati, la bolla utente viene riletta dal messaggio salvato, così la tabella compare in chat. Ogni bolla ha un pulsante che copia il testo originale di quel messaggio. «Scarica conversazione» salva l’intera conversazione visibile in un file Markdown, con un titolo per ogni interlocutore. Il client legge eventi SSE `data: {json}`; su `RUN_STARTED` con `threadId` stringa aggiorna l’id conversazione; su `TEXT_MESSAGE_CONTENT` concatena `delta` e ridisegna la bolla; su `TOOL_CALL_RESULT` se il contenuto ha un URL non già presente nel markdown lo aggiunge; su `RUN_ERROR` mostra errore. Il testo del messaggio, in stream e nello storico, passa da `assistant-markdown.js`: Markdown GFM (`marked`) e poi DOMPurify. L’HTML grezzo del modello viene mostrato come testo. Un link il cui path contiene `/ai/files/` riceve l’attributo `download` (il nome, se presente e sicuro, arriva dalla query `name` dell’URL restituito dal tool). Gli altri link `http` e `https` aprono un nuovo tab con `rel="noopener noreferrer"`. CSRF da meta `csrf-token`. Dopo lo stream ricarica l’elenco. In chat il nome utente viene da `data-user-name` (attributo `name` del modello) e l’assistente da `chikara::chikara.assistant.name`.

Nessuna pagina full-screen: tutto resta nel layout del pannello.

## Comando `chikara:entity`

`php artisan chikara:entity {operation} {slug?}`. Le operazioni sono `list`, `create`, `edit` e `remove`.

`list` stampa una tabella con slug, modello e operazioni del direttorio. Non riceve uno slug.

`create` crea una risorsa a partire da una tabella già migrata. Non riceve uno slug: le domande arrivano una dopo l’altra. Se lo slug risposto è già nel direttorio, il comando si ferma e non scrive file.

`edit {slug}` modifica solo le operazioni di una voce già nel direttorio. Non chiede tabella, nome o slug. Le operazioni già salvate partono selezionate. I file già presenti non vengono riscritti. Se lo slug manca, il comando si ferma.

`remove {slug}` cancella la voce, il modello, le classi, i controller, le quattro viste `{slug}` (`index`, `create`, `edit`, `show`) e il blocco di menu. Se la cartella viste resta vuota, la toglie. Gli altri file in quella cartella restano. La tabella del database resta. Se lo slug non è nel direttorio, il comando si ferma senza cancellare. Chiede conferma. Senza un terminale interattivo non cancella.

| Domanda | Risposta |
| --- | --- |
| `Table` | Elenco numerato delle tabelle del database, su tre colonne. Si risponde con il numero o con il nome. |
| `Entity name` | Etichetta singolare, per esempio `Field samples`. Diventa la classe `FieldSamples`. |
| `Slug` | Segmento URL, minuscolo con trattini, per esempio `field-samples`. `login`, `password` e `account` sono riservati. Il titolo plurale del menu è lo slug reso leggibile: `Field Samples`. |
| `Include the list?` | Sì crea `Index`, le rotte `index` e `rows`, e la voce Elenco verso `chikara.{slug}.index`. In modifica la domanda è `Keep the list?`. |
| `Which CRUD operations?` | Scelta multipla: Show, Create, Edit, Inline edit, Delete. Spazio seleziona, invio conferma. Invio senza scelte non crea il CRUD. |

Se la lista è no e non si sceglie nessuna operazione, il comando non scrive nulla. Se si sceglie almeno un’operazione e la lista è no, la lista viene creata lo stesso: scheda, form e cancellazione tornano all’elenco.

Scheda aggiunge `{Classe}ShowController` e la rotta `GET {slug}/show/{id}`. Crea aggiunge `{Classe}CreateController` (`create`, `store`) e la voce Aggiungi. Modifica aggiunge la pagina `edit` e il salvataggio `update` su `{Classe}EditController`. Modifica in lista aggiunge la rotta `inline` sullo stesso controller e la classe `Edit`, anche se la pagina non c’è. Il salvataggio della scheda passa da `persist()` sugli attributi di `scheme()`, non da una Form Request generata dal comando. Cancella aggiunge `{Classe}DeleteController` con `delete` e, se la tabella ha `deleted_at`, anche `soft-delete`. Se manca crea oppure modifica, il salvataggio che chiederebbe la pagina assente torna all’elenco.

I file sono `app/Models/{Classe}.php`, `app/Entities/{Classe}Entity.php` (estende `EntityScreen`), `app/Entities/{Classe}/Definition.php` e, con la lista, `Index.php` (`EntityIndex`), più `Create.php`, `Edit.php`, `Delete.php` e `Show.php` solo per le operazioni scelte. I controller stanno in `app/Http/Controllers/Entities/{Classe}/`. Le viste stanno in `resources/views/{slug}/`: `index` con la lista, `create` e `edit` con il form, `show` con la scheda. Con la lista, `definition()` della screen punta a `Definition`; l’indice usa `getIndexDefinition()`. Aggiorna `bootstrap/chikara-entities.php` tramite `EntitiesDescriptor` (screen, model, definition, listing, `operations`, `soft_deletes`); le rotte HTTP non si scrivono in `routes/chikara.php`. Il menu si aggiunge in `config/menu/top.php` con marcatori `@chikara:menu-begin/end`: un figlio `action` `index` e, se è prevista la creazione, un figlio `action` `create`. Un file già presente non viene riscritto, e un menu già presente non viene duplicato. Dopo la creazione, i permessi `{slug}_entity_*` vanno creati in Spatie (vedi `chikara:permissions`); il comando non li scrive nel database.

La chiave primaria, `created_at`, `updated_at` e `deleted_at` non diventano campi. `deleted_at` aggiunge `SoftDeletes` e, se si è scelta la cancellazione, la rotta `soft-delete`. Una chiave primaria diversa da `id` viene dichiarata sul modello. Se la chiave non è autoincrement, il modello ha `$incrementing = false`.

`Definition::scheme()` descrive la tabella con `EntityBlueprint`. La chiave `id` è `$scheme->id()->form(false)->listable(false)`. Un'altra chiave è `integer` o `string`, con `form(false)` e `listable(false)`. Ogni colonna mappata diventa `string` (con la lunghezza del `varchar`), `integer`, `decimal`, `boolean`, `date`, `dateTime`, `json` o, per una chiave esterna a colonna singola, `foreignId`. Se il modello della tabella riferita esiste già, la colonna ha anche `belongsTo`. `text` e `time` restano `string` senza lunghezza. `created_at` e `updated_at` insieme diventano `timestamps()`, tenuti fuori dalla lista; se ne è presente solo una, resta un `dateTime` nullable. `deleted_at` diventa `softDeletes()`. Una colonna nullable ha `nullable()`. Un default letterale ha `default()` (`true` o `false` per i booleani). L'etichetta è il nome della colonna reso leggibile. Un enum aggiunge `validate(Rule::in(...))`. `Create` e `Edit` restituiscono da `scheme()` la lista di `EntityBlueprintAttribute`. `Index extends EntityIndex` dichiara `scheme`, `order`, `filters` e `query`. `Show` riusa gli attributi di `Create`.

| Colonna DB | Blueprint / controllo | Regole in `scheme()` |
| --- | --- | --- |
| `varchar`, `char` | `$scheme->string(..., max)` | `string` e `max` |
| `text`, `json` | `string` senza max | `string` |
| interi, `year`, `tinyint` non `(1)` | `integer` | `integer` |
| `tinyint(1)` | `boolean` | `boolean` |
| `decimal`, `numeric` | `decimal` | `numeric`, cast `decimal:{scala}` sul modello |
| `float`, `double` | `decimal` | `numeric` |
| `date` | `date` | `date`, cast `date` |
| `datetime`, `timestamp` | `dateTime` | `date`, cast `datetime` |
| `time` | `string` | `date_format:H:i` |
| `enum` | `string` + `validate(Rule::in(...))` | `Rule::in` |
| `blob` e binari | ignorati | — |

Una colonna non nullable è `required`. Una nullable ha `nullable`. Il filtro segue il tipo della colonna: testo per `varchar`, `char`, `text` e `json`; numero per gli interi e per i decimali; data per `date`, `datetime` e `timestamp`; elenco per `tinyint(1)` e per gli `enum`, con le stesse opzioni del form. `time` non ha un filtro. Numero e data includono «Compreso tra».

## Comando `chikara:embed`

`php artisan chikara:embed {slug?} {type?} {name?}`. Crea una sola classe embed (lista o form). Non esiste modifica né rimozione tramite comando, e non c’è l’opzione `--force`.

Gli argomenti mancanti si chiedono in terminale interattivo: lo slug tra quelli del direttorio (`bootstrap/chikara-entities.php`), il tipo tra `list` e `form`, il nome come etichetta della classe PHP. Senza TTY (o con input non interattivo) e senza tutti e tre gli argomenti, il comando termina in errore con messaggio esplicito (`The slug is required.`, `The type is required.` o `The name is required.`). Se non ci sono voci nel direttorio e manca lo slug, risponde `There are no screens.`.

Il nome passa da `Str::studly` sul basename e deve rispettare `^[A-Z][A-Za-z0-9_]*$` (stesso criterio di `chikara:inline-editor`). Il tipo, se passato, viene normalizzato in minuscolo: valori diversi da `list` o `form` sono rifiutati.

La cartella di scrittura deriva dal namespace della classe indicata da `Screen::definition()`, non dallo slug. Il comando mappa quel namespace su disco con le regole PSR-4 di Composer (prefisso più lungo che vince; in assenza, il namespace dell’applicazione su `app_path()`). Se la definizione non ha namespace, non è una `EntityDefinition`, o il namespace non rientra nell’applicazione, il comando si ferma senza scrivere file.

Esempio: slug `suppliers`, `definition()` → `App\Entities\Supplier\Definition`:

- `list` → file `app/Entities/Supplier/Embed/List/{Name}.php`, namespace `App\Entities\Supplier\Embed\List`
- `form` → file `app/Entities/Supplier/Embed/Form/{Name}.php`, namespace `App\Entities\Supplier\Embed\Form`

Con `list`, la classe generata estende `Chikara\EntityIndex`, dichiara `scheme`, `order`, `filters` e `query` vuoti ma tipizzati, e un metodo statico `listing()` che restituisce `Chikara\Embed\Listing::of({Definition}::class)->context(self::class)->adapter(Chikara\DataTables\DatatablesAdapter::class)` usando la `Definition` della screen. Se il nome breve della definizione collide con un import dello stub, l’`use` usa un alias.

Con `form`, la classe non estende `EntityIndex` e espone `form()` che restituisce `Chikara\Embed\Form::create({Definition}::class)` (operazione crea: il dev cambia a mano se serve update, delete o show).

Rifiuti senza scrivere: file già presente (`{Name} already exists.`), nome non valido, slug sconosciuto (`Unknown screen [{slug}].`), screen con `definition()` `null` (`The screen [{slug}] has no definition.`), definizione che non è `EntityDefinition`, tipo non ammesso.

Il comando non aggiorna `bootstrap/chikara-entities.php`, non tocca `config/menu`, non registra una `Screen` e non altera `chikara:entity`, `chikara:refresh`, `chikara:doctor` né `chikara:entity remove`. In caso di successo stampa `Embed [{path}] created.` con il path relativo alla root dell’app quando il file sta sotto di essa.

## Comando `chikara:refresh`

Ricostruisce `bootstrap/chikara-entities.php`. Scorre le classi `Screen` che `Screens::discover()` trova in `config('chikara.screens')` e, per ciascuno slug, deduce le operazioni dalle classi sul disco (come `EntityRoutes::discovered()`): `list` se esistono `Index` e `IndexController`; `create` se esiste `CreateController` (non basta `Create.php`); `show` se esistono `Show` e `ShowController`; `update` se esistono `Edit`, `EditController` e il metodo `edit`; `inline` se esistono `Edit`, `EditController` e il metodo `inline`; `delete` se esistono `Delete` e `DeleteController`; `soft_deletes` true se `DeleteController` ha `softDelete`. Ordine nel file: `list`, `show`, `create`, `update`, `inline`, `delete`, solo quelle presenti. Il file di rotte non entra nel calcolo. Il risultato lo scrive solo `EntitiesDescriptor`. Non è agganciato a `php artisan optimize`.

## Comando `chikara:permissions`

Stampa una tabella con lo slug dell’entity e il nome `{slug}_entity_{operazione}` per ogni voce del direttorio, ordinata per entity e poi per nome. Lista, crea, modifica, modifica in lista, cancella e soft delete della voce diventano i nomi; `create` include anche `store`, `update` include anche `edit`, `inline` è `{slug}_entity_inline`. Non crea né assegna permessi Spatie.

## Comando `chikara:doctor`

Di sola lettura: non modifica file né database.

Controlla che ogni nome in `Chikara::packageRouteNames()` sia registrato esattamente una volta; mancanze o duplicati vengono elencati come errore.

Per ogni voce del direttorio, il comando verifica che `slug()`, `model()`, `definition()` e `listing()` della classe coincidano con la voce. `EntityRoutes::problems()` confronta ogni operazione dichiarata con le classi contesto, i controller e, quando servono, i metodi `edit`, `inline` e `softDelete`; non confronta `routes/chikara.php` (la rotta c’è se l’operazione è nel direttorio e la registrazione all’avvio trova le classi).

Per ogni modello di Screen, se la tabella ha la colonna `deleted_at` e il modello non usa il trait `SoftDeletes`, stampa l’errore. Se `Screen::model()` è diverso da `Definition::$model`, stampa l’errore. Il comando termina con codice diverso da zero se ci sono errori; altrimenti codice 0. Non elenca più Screen con `permission() === null`.

## Comando `chikara:man`

Apre il manuale utente in `packages/chikara/manual` nel terminale. Gli elenchi sono a due colonne. L’indice numera i file. Accanto al numero c’è il titolo e il percorso. Il numero apre l’albero delle caption di quel file, ricavato dai titoli Markdown. Un numero apre la caption annidata. In fondo alla doppia colonna stanno `v`, `n`, `p` e `0`. Non è obbligatorio arrivare all’ultima caption: `v` stampa la caption corrente e le caption sotto di essa, con titoli, elenchi, tabelle e codice, non il Markdown grezzo. Su un terminale il testo scorre come `more`: Invio continua, `q` interrompe. `n` e `p` passano alla caption successiva o precedente dello stesso livello. `0` torna indietro.

L’ultima voce è Search. Una o più parole, tutte lunghe almeno due lettere: il comando mostra gli estratti che le contengono tutte, con titolo, file e una riga intorno alle parole. Il numero di un estratto apre quella caption. Invio vuoto annulla la ricerca. `0` chiude l’indice e annulla un risultato.

## Attachment

Gli allegati sono file collegati a una riga del modello, con metadati opzionali e bozza su disco finché il form non viene salvato. Il pacchetto non genera sottoclassi concrete: l’applicazione le scrive e, in `stored()`, la logica di dominio.

### Confine

| Pezzo | Ruolo |
| --- | --- |
| `Chikara\EntityAttachment` | Contratto astratto di uno slot (nome, mime, layout board, permessi di gesto, scheme, hook). Non è la riga Eloquent. |
| `Chikara\Attachments\AttachmentRecord` | Modello sulla tabella `entity_attachments`. La colonna `type` memorizza il nome della sottoclasse. |
| `entity_attachment_refs` | Una riga per ogni valore `belongsTo` del meta su una riga permanente. |
| `DraftStore` | Id in sessione, cartella su disco `local`, file `attachments.json` più byte temporanei. |
| `AttachmentBoard` | Dati per la vista `chikara::attachments.board`. |
| `AttachmentController` | Gesti Ajax sulla bozza e due download in stream. |
| `AttachmentPromoter` | Copia bozza → righe e file permanenti dentro la transazione di salvataggio del form. |
| `AttachmentLifecycle` | Listener Eloquent su ogni modello: cancellazione definitiva del padre o del correlato. |

`ChikaraServiceProvider` carica la migrazione `2026_12_15_120000_create_entity_attachments_tables.php` con `loadMigrationsFrom`. Il progetto esegue `php artisan migrate` come per le altre migrazioni del pacchetto.

Chikara non conosce il dominio dell’applicazione. Convenzione suggerita per una classe concreta: `app/Entities/{Entità}/Attachments/{Nome}Attachment` (esempio sotto, entità inventata `Note`).

### Classe `EntityAttachment` e dichiarazione nell’entity

Metodi che la sottoclasse implementa o eredita, con i default del pacchetto.

| Metodo | Tipo / default | Effetto |
| --- | --- | --- |
| `entity()` | `class-string` (astratto) | Modello Eloquent a cui si aggancia lo slot. Deve coincidere con `EntityDefinition::getModel()`; altrimenti `attachmentTypes()` solleva `InvalidArgumentException`. |
| `name()` | `string` (astratto) | Nome slot su riga e nel JSON bozza. Vuoto → `assertDeclared()` rifiuta. |
| `mime()` | `list<string>` (astratto) | Mime ammessi prima di `process()`. Lista vuota → `assertDeclared()` rifiuta. |
| `view()` | `string`, default `grid` | Layout iniziale della board: solo `gallery` o `grid`; altro valore → `InvalidArgumentException`. |
| `switchable()` | `bool`, default `false` | Se `true`, i pulsanti gallery/grid compaiono in pagina; la scelta resta nel browser (`localStorage`), non sul server. |
| `columns()` | `int`, default `4` | Colonne della griglia CSS solo in layout gallery. Layout grid resta una riga sotto l’altra e ignora questo numero. `assertDeclared()` rifiuta un intero minore di 1. |
| `max()` | `?int`, default `null` | Tetto sulle voci dello slot con `removed !== true`. `null` = nessun tetto. Conta i file, non i byte. |
| `maxBytes()` | `?int`, default `null` | Tetto sulla dimensione di un singolo file in byte. Distinto da `max()`. `null` = nessun tetto. `assertDeclared()` rifiuta un intero minore di 1; `null` ammesso. |
| `chunkBytes()` | `?int`, default `null` | Pezzo in byte dichiarato dallo slot, o `null` per usare `config('chikara.attachments.chunk')`. Un intero della classe vince sulla config. Intero minore di 1 → `assertDeclared()` rifiuta. |
| `chunk()` | `int` | Metodo finale, non da override: pezzo che board e upload usano dopo config/classe e adattamento ai limiti PHP (`upload_max_filesize`, `post_max_size`). Se il pezzo scelto è già sotto il minimo tra quei limiti, resta invariato; se è più grande, si riduce (margine 1024 byte sul corpo multipart), senza rifiutare l’upload in blocco. |
| `disk()` | `string` | Disco del file permanente: `config('chikara.attachments.disk')`; se manca, è vuota o non è stringa → `public`. |
| `sortable()` | `bool`, default `true` | Riordino sulla pagina create/edit (maniglia drag). |
| `deletable()` | `bool`, default `true` | Rimozione sulla pagina create/edit. |
| `uploadable()` | `bool`, default `true` | Upload e drop sulla pagina create/edit. |
| `editable()` | `bool`, default `true` | Modifica meta sulla pagina create/edit. |
| `scheme(AttachmentScheme $scheme)` | default vuoto | Dichiara i metadati extra. |
| `itemView()` | `string`, default `chikara::attachments.item` | Vista di una card/riga; stessa vista per gallery e grid. |
| `process(string $path)` | default `AttachmentOutcome::keep()` | Sul file temporaneo già assemblato sul disco; mime e tetto byte sono già stati controllati dall’endpoint. Vedi sotto. |
| `stored(AttachmentRecord $row)` | default vuoto | Solo sulle righe appena promote (nuove), dopo copia file. |
| `deleting(AttachmentRecord $row)` | default vuoto | Prima che la riga permanente sia eliminata; il file a `path` lo toglie comunque il pacchetto. |

`EntityDefinition::attachments()` restituisce `[]` se non override. `attachmentTypes()` istanzia ogni classe, verifica `entity()`, chiama `assertDeclared()` su ciascuna.

Nel layout create/edit, `FormLayout::attachment(class-string $class)` crea un nodo `attachment`. `FormLayout::bind($definition)` rifiuta una classe non presente in `attachments()` con `InvalidArgumentException` («non è dichiarato»). Senza nodo `attachment` nel layout, la board non compare in pagina; la bozza si apre comunque se `attachments()` non è vuoto (campo nascosto e sessione).

`EntityCreate::buildForm()` e `EntityEdit::buildForm()` passano `attachmentDraft` al `Form` solo quando `attachmentTypes()` non è vuoto (`DraftStore::open()`). Form senza slot dichiarati: `attachmentDraft` è `null`, niente sessione, niente cartella.

### Scheme e `belongsTo`

`AttachmentScheme` ammette solo:

- `string($name, ?$length = null)` — lunghezza default 255; campo form `text` (o `select` se sulla colonna si chiama `field('select')` con `choices` non vuote).
- `boolean($name)` — tipo `boolean`.
- `belongsTo($name, $related)` — restituisce `SchemeRelation`; colonna `foreignId` con `relation_select` o `relation_search` sul campo (default di `belongsTo()` è `relation_select`).

`SchemeRelation::nullable(bool $value = true)` e `onDelete(string $action)` con solo `restrict` o `nullify`. `onDelete` è obbligatorio prima di `finish()`. `nullify` su un campo che non `allowsEmpty()` → eccezione in dichiarazione. `restrict` su campo nullable è ammesso.

Date, number, file, decimal, json e altri tipi non sono ammessi nello scheme allegato.

Tabella `entity_attachment_refs`: colonne `attachment_id`, `field`, `related_type`, `related_id`; chiave unica `(attachment_id, field)`; FK su `entity_attachments` con `cascadeOnDelete`.

I ref vengono riscritti in `AttachmentPromoter::rewriteReferences()` quando il meta della riga permanente è salvato (promozione o update di voce `stored`), nella stessa transazione del salvataggio del padre: delete di tutti i ref della riga, poi insert per ogni chiave `belongsTo` non vuota nel meta. I gesti Ajax (`PATCH meta`) aggiornano solo il JSON della bozza, non `entity_attachment_refs`.

`AttachmentLifecycle::releaseReferences()` su delete definitiva del modello correlato: se il campo non è più `belongsTo` nello scheme attuale, il ref resta e non viene considerato. Se `onDelete` è `restrict`, la delete del correlato lancia `RuntimeException` («impedisce la cancellazione»). Se `nullify`, azzera la chiave nel `meta` JSON della riga allegato e cancella il ref, nella stessa transazione. Vale per ogni delete Eloquent del correlato, non solo dal pannello. Soft delete del correlato: il lifecycle esce subito (archivio); meta e ref restano.

Nella vista `chikara::attachments.item`, i campi meta con tipo `relation` (foreignId nello scheme) sono comunque un `<input type="text">` con l’id: non usano `relation_select` né ricerca Ajax.

### Board, `itemView` e scheda show

Vista board: `chikara::attachments.board`. Il contenitore espone `data-columns` e la variabile CSS `--chikara-attachment-columns` con il valore di `columns()` dello slot; `data-mime` (JSON dell’elenco `mime()`), `data-chunk` con il pezzo effettivo in byte (`chunk()`), e `data-max-bytes` solo quando `maxBytes()` non è `null`; `data-size-message` e `data-mime-message` per la prevalidazione lato client. In gallery, `.chikara-attachments-items` usa `grid-template-columns: repeat(var(--chikara-attachment-columns, 4), minmax(0, 1fr))` con `gap` 0.75rem; in grid la lista non usa quel repeat. Con `switchable`, al passaggio a gallery `attachments.js` rilegge `data-columns` sulla board e aggiorna `--chikara-attachment-columns` (nessun numero fisso nel JS).

Ogni file include `itemView()` (default `chikara::attachments.item`) con variabili:

- `file` — voce del descrittore (chiavi sotto). `size` resta in byte nel JSON bozza; non è mostrato così in pagina.
- `meta` — array PHP del meta.
- `layout` — `gallery` o `grid` (layout dello slot al render, non la preferenza salvata nel browser).
- `preview` — data URL immagine o `null`.
- `icon` — nome Tabler senza prefisso `ti-`, o `null` se c’è preview.
- `type`, `fileSize` — etichetta tipo e dimensione umana da `Chikara\Attachments\AttachmentFacts` (non scritte in `attachments.json`).
- `sortable`, `deletable`, `uploadable`, `editable` — già risolti per la pagina corrente.
- `fields` — descrittori con `value` dal meta.
- `metaUrl`, `deleteUrl`, `downloadUrl` — URL route o assenti quando non servono (in show senza bozza, `downloadUrl` c’è solo per voci `stored` con `stored_id` numerico e rotta `chikara.attachments.file` registrata; con bozza attiva ogni voce visibile ha `downloadUrl` sulla rotta bozza). `AttachmentBoard::downloadUrl()`: con `draft` non vuoto usa sempre `chikara.attachments.download` (voci `draft` e `stored` in modifica); senza bozza solo `source: stored` e id numerico → `chikara.attachments.file`.

`AttachmentFacts::type($name, $mime)` mette in maiuscolo l’estensione del nome se c’è; altrimenti il sottotipo del mime (`image/jpeg` → `JPEG`, `application/pdf` → `PDF`), salvo i due mime Excel già mappati da `AttachmentIcon`, che restano `XLS` e `XLSX`. `AttachmentFacts::fileSize($bytes)` delega a `Number::fileSize` con precisione default del framework (0).

### Card gallery (`itemView` e upload Ajax)

Solo il layout gallery usa la struttura a card; la stessa forma la ricostruisce `attachments.js` in `galleryBody()` per i file appena caricati.

- Barra superiore (`.chikara-attachment-bar`): maniglia a sinistra se `sortable`, cestino a destra se `deletable` (`margin-left: auto` sul remove). In show i quattro flag operatore sono `false`: la barra può restare vuota, senza maniglia né cestino.
- Area media (`.chikara-attachment-media`): larghezza piena, altezza minima 8rem, sfondo `var(--bs-tertiary-bg)`. Con `preview`, immagine a tutta area con `object-fit: contain`. Senza preview, icona Tabler centrata nella stessa area.
- Nome (`.chikara-attachment-name`): una riga con ellissi; attributo `title` con il nome intero (solo in gallery nel Blade; il JS imposta `title` allo stesso modo dopo upload).
- Riga fatti (`.chikara-attachment-facts`): a sinistra `type`, a destra `fileSize` dal payload board o dalla risposta upload; il client non ricalcola la dimensione dai byte di `file`.
- Meta: sotto la card, campi scheme uno sotto l’altro a tutta larghezza (`.chikara-attachment-meta` in colonna). Il blocco con input compare solo se `editable` è true e lo scheme dichiara campi; in show `editable` è false, quindi niente input né blocco meta.

Solo il layout grid usa la riga `.chikara-attachment-row` a tre colonne (`auto`, `minmax(0, 1fr)`, `auto`) con maniglia e cestino centrati in verticale nelle `.chikara-attachment-slot` laterali (restano nel DOM anche vuote); al centro `.chikara-attachment-body` impila in `.chikara-attachment-heading` l’icona Tabler o, se manca l’icona ma c’è l’immagine, la preview piccola affiancata al nome troncato (`.chikara-attachment-name`, `title` col nome intero), subito dopo il nome — non al posto del nome — il link download (`.chikara-attachment-download`, `ti-download`, etichetta `chikara::chikara.attachment.download`: it «Scarica», en «Download»; in JS da `data-download-label` della board) solo se `downloadUrl` è valorizzato; in gallery nessun link, sotto in `.chikara-attachment-specs` tipo e dimensione umana affiancati a sinistra con gap, sotto ancora `.chikara-attachment-meta` con i campi scheme uno sotto l’altro a tutta larghezza del centro e input solo se `editable`; la stessa struttura la rende il ramo non gallery di `itemView` e `attachments.js` in `gridBody()` / `renderItem()` dopo upload (non in `galleryBody()`). L’`<article>` ha `data-download-url` quando l’URL c’è; un upload appena riuscito in lista imposta l’URL a `${uploadUrl}/items/${id}`.

`AttachmentBoard::forShow()` legge solo righe permanenti, `readonly` true: i quattro flag operatore sono tutti `false`, nessun draft id, nessuna URL Ajax.

In show, se `EntityShow::layout()` restituisce un `FormLayout`, vengono mostrati solo gli slot presenti come nodi `attachment` nell’albero. Con layout `null`, tutti gli slot di `attachmentTypes()` compaiono in ordine di dichiarazione.

Script: `resources/js/attachments.js`, importato da `chikara.js`.

### Bozza su disco e sessione

La bozza non duplica i campi del form entity: è solo allegati.

- Sessione: chiave `chikara.attachment_drafts`. Ogni id uuid mappa a `definition` (class-string `EntityDefinition`), `operation` (`create` o `edit`), `key` (chiave primaria del modello in modifica, o `null` in creazione).
- Campo hidden POST: nome `attachment_draft` (`DraftStore::FIELD`).
- Due schede «nuovo» aprono due uuid distinti se non riusano lo stesso id in `old()` / input.
- Id non in sessione: gli endpoint Ajax rispondono errore con HTTP 404 sul contratto JSON; il download bozza fa `abort(404)` senza JSON; `AttachmentPromoter` con id non `owns()` fa `abort(404)` senza leggere il disco.

Cartella: disco Laravel `local`, path `draft/{uuid}/` sotto la root di quel disco (nel Laravel standard, `storage/app/private/draft/{uuid}/`). Non è pubblica.

La cartella non si crea all’apertura del form: al primo gesto Ajax (`touch()` → `mutate()` con lista vuota) o al primo `mutate` che scrive.

File `attachments.json`: lista di voci. Chiavi conservate dal codice (altre chiavi nel JSON vengono scartate in `normalize()`):

`id`, `slot`, `source` (`draft` o `stored`), `stored_id`, `name`, `mime`, `size`, `position`, `temp`, `thumb`, `icon`, `meta`, `removed`.

- Creazione: al primo lock, seed `[]` se non esiste ancora il file.
- Modifica: al primo lock senza file, seed dalle righe `entity_attachments` del padre per tutti gli slot dichiarati (`entriesFrom()`).
- Render prima del primo gesto in edit: se la cartella non c’è, la board mostra comunque le righe permanenti in memoria (`AttachmentBoard::forForm()`).

Lock esclusivo sul file `.lock` accanto a `attachments.json` durante lettura/scrittura del JSON. L’assemblaggio a pezzi usa un lock sidecar sul file temporaneo (`{token}.lock`) per verificare l’offset e appendere; `process()` e l’append della voce avvenono dopo l’ultimo pezzo accettato (`mutate` in `keep()`). Scrittura atomica del JSON: file temporaneo `attachments.json.{random}` poi `rename`. Se dopo un gesto la lista è vuota, la cartella viene eliminata.

Il client non invia l’intero JSON: solo upload a pezzi, ordine, meta per voce, delete per voce.

| Gesto | Effetto sulla bozza |
| --- | --- |
| Upload | Stessa rotta `POST attachments/{draft}` per ogni pezzo. Campi multipart: `slot`, `file` (blob del pezzo), `name`, `size` (intero, dimensione totale del file), `offset` (byte già accettati prima di questo pezzo), `temp` (token restituito dal server; assente sul primo pezzo). Sul primo pezzo il server genera il nome temporaneo (`uuid` + eventuale estensione sicura dal nome); controlla `max()` sulle voci non `removed`. `size` sopra `maxBytes()`: 422 senza scrivere. Pezzo più lungo di `chunk()` (salvo ultimo più corto) o `offset` + pezzo oltre `size`: cancella il temporaneo e 422. Append solo se la dimensione su disco coincide con `offset`; offset diverso: 422 senza scrivere e senza troncare. Pezzi intermedi: JSON `status: ok` con `file` vuoto, `preview` e `icon` null, più `received` e `temp`. A file completo (`filesize` = `size`): `finfo` sul percorso (senza leggere tutto il file in stringa); mime fuori elenco cancella e non crea voce; poi `process($path)`; accettato: dimensione in voce da `filesize()`, eventuale thumb `image/*`, voce `source: draft` che punta al temporaneo già scritto. Rifiuto o tetto `max` sotto lock in `keep()`: temporaneo e thumb cancellati, nessuna voce. |
| Ordine | Body `order`: array di id locali; posizioni riscritte da 0 nell’ordine inviato; id omessi restano dopo, ordine relativo mantenuto. |
| Meta | Body `meta`: mappa validata con lo scheme dello slot; solo aggiornamento JSON. |
| Delete | `source: draft`: rimuove file `temp`/`thumb` e la voce. `source: stored`: `removed: true`, file permanenti intatti fino al save. |

### Contratto Ajax

Ogni risposta JSON ha sempre le chiavi: `status` (`ok` \| `error`), `message`, `meta`, `file`, `preview`, `icon`, `type`, `fileSize`. Sulle risposte intermedie di upload (file non ancora completo) compaiono anche `received` (byte già su disco) e `temp` (token del temporaneo).

In errore: `meta` e `file` sono oggetti vuoti `{}`, `preview`, `icon`, `type` e `fileSize` sono `null`; niente `received` né `temp` sul contratto errore.

In successo con voce completa: `file` è l’oggetto voce (`meta` al suo interno è oggetto; `size` resta in byte, da `filesize()` del temporaneo); `type` e `fileSize` descrivono la card con le stesse regole di `AttachmentFacts` e non vengono scritti nella bozza. `preview` è data URL solo per immagini in bozza (da thumbnail PNG); in scheda le immagini permanenti hanno preview calcolata al render dal file su disco. `icon` è il nome Tabler senza `ti-` per mime non immagine; per `image/*` in upload il codice azzera `icon` e usa `preview`. Con `file` vuoto (pezzo intermedio, oppure delete accettata), `type` e `fileSize` restano `null`; sul pezzo intermedio `received` e `temp` sono valorizzati.

Icone da `AttachmentIcon::forMime()`: `null` per `image/*`; `file-type-pdf` per `application/pdf`; `file-type-xls` per `application/vnd.ms-excel` e `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`; altrimenti `file`. In pagina le classi sono `ti ti-{nome}` sul webfont Tabler già nel bundle; il pacchetto non converte il font in base64 né serve SVG per singola icona.

### Download file

Risposta sempre stream del file, non JSON. Entrambe le azioni usano `Storage::disk(...)->download()` con nome sicuro in `Content-Disposition: attachment`, `Content-Type` dal mime della voce (o `application/octet-stream` se il token mime non è valido). File assente sul disco: HTTP 404.

**`GET attachments/{draft}/items/{item}`** — nome `chikara.attachments.download`. Stessa sessione bozza e stesso gate create/edit degli altri gesti (`OperationGate::allowsDefinition` sull’`EntityDefinition` in sessione; negato → HTTP 403, bozza sconosciuta o definition invalida → 404). Voce assente, `removed: true`, file temporaneo mancante per `source: draft`, oppure per `source: stored`: `stored_id` assente o riga non trovata, padre (`attachable_type` / `attachable_id`) che non coincide con modello e `key` di sessione (in create la `key` è `null` → qualsiasi voce `stored` è 404), `type` della riga che non è una classe in `attachmentTypes()` della definition → 404. Corpo: per `draft` i byte del nome `temp` nella cartella bozza (disco `local`); per `stored` il `disk`/`path` della riga `AttachmentRecord`, con nome file e mime presi dalla voce JSON (`name`, `mime`).

**`GET attachments/files/{attachment}`** — nome `chikara.attachments.file`, `{attachment}` numerico. Per la scheda show senza bozza: righe assenti → 404; `type` che non è sottoclasse di `EntityAttachment` → 404; nessuna `Screen` del direttorio la cui `definition()` dichiara quello slot sul modello del padre della riga → 404. Autorizzazione: `OperationGate::allows($screen, 'show')` oppure `allows($screen, 'edit')` sulla `Screen` trovata; se entrambi negati → HTTP 403; se almeno uno passa → 200 con stream da `disk`/`path` della riga, nome `original_name`, mime della colonna `mime`.

### `process()`, `stored()`, `deleting()`

`process(string $path)` riceve il percorso assoluto del file temporaneo assemblato. Restituisce `AttachmentOutcome` (`keep` o `reject($message)`), mai `JsonResponse`. Default `AttachmentOutcome::keep()`: il file resta dove si trova; il pacchetto non chiama `getContent()` né `file_get_contents()` sull’allegato. `reject($message)` cancella il temporaneo e non aggiunge voce alla bozza. Uno slot che trasforma il file lo riscrive lui su quel percorso. Mime, `maxBytes` e assemblaggio sono già stati controllati prima di `process()`. Dopo `keep()`, l’endpoint rimisura il mime sul file: se è cambiato e resta nell’elenco dello slot, il nome salvato prende l’estensione di quel mime (`image/webp` → `.webp`); se il mime nuovo non è ammesso, il temporaneo si cancella e non nasce nessuna voce. L’endpoint traduce l’esito in JSON.

`stored()` è invocato solo dopo insert e copia del file permanente per una voce nuova (`source: draft` promote). Le righe già `stored` aggiornate (meta, position, non removed) non richiamano `stored()`.

`deleting()` corre prima della delete della riga in promoter o lifecycle; il file su `disk`/`path` viene comunque eliminato dal pacchetto dopo il commit (cancellazione padre) o durante la promozione (voce `removed`).

### Salvataggio del form e promozione

I gesti della board non passano da `persist()`: non validano lo `scheme()` del modello.

`EntityCreate::persist()` e `EntityEdit::persist()` chiamano `writeModel(..., promoteAttachments: true)`. Dentro la transazione: `beforeSave`, `fillValidated`, `save()`, `afterSave`, poi `AttachmentPromoter::promote()`. L’editing inline (`writeAttribute`) usa `promoteAttachments: false`.

Promozione:

- Nessuno slot dichiarato, oppure input `attachment_draft` assente o stringa vuota: esce senza toccare le righe.
- Id presente ma non `owns()`: `abort(404)`, cartella non letta.
- Id valido ma cartella mai creata: esce senza cambiare allegati esistenti.
- Per ogni voce nel JSON: slot sconosciuto ignorato; `stored` + `removed` → `deleting()`, delete riga, file messo in coda `afterCommit`; `stored` + non removed → aggiorna `position` e `meta`, riscrive ref; `draft` + non removed → nuova riga, path definitivo `{id}` o `{id}.{ext}` (estensione da nome o mime), copia con `readStream` / `writeStream` (mai `DraftStore::bytes()` sull’allegato); colonna `size` resta quella del JSON bozza; poi `stored()`; `draft` + `removed` saltata. Rollback transazione: i file già copiati sul disco definitivo vengono eliminati come prima.

Morph `attachable` obbligatoria, id intero su `entity_attachments.id`. Nessun batch: una riga per file.

Se la transazione fa rollback, i file già copiati sul disco definitivo durante quella transazione sono eliminati (`DB::afterRollBack` sul tracker `copied`). La cartella bozza resta sul disco.

Dopo commit: file rimossi in promozione eliminati dal disco definitivo; `DraftStore::forget($id)` elimina la cartella bozza (la voce in sessione non viene rimossa dal codice attuale). Validazione entity fallita prima di `writeModel`: la bozza e la cartella restano; un nuovo `buildForm()` con lo stesso request riusa l’id. Annulla (redirect lista) senza salvare non promuove e non cancella righe già permanenti.

### Cancellazione del padre

Soft delete (delete normale con `SoftDeletes`, non force): `AttachmentLifecycle` non tocca righe, file, meta né ref.

Force delete o delete senza soft: se il modello è `entity()` di slot registrati su una `Screen` il cui `definition()` li dichiara, il lifecycle elimina le righe `AttachmentRecord` dopo `deleting()` su ciascuna classe, poi dopo commit i file. Non passa dal controller Delete dell’app: è listener globale `deleting` / `deleted` su tutti i modelli Eloquent.

### Preview

Thumbnail bozza: solo per upload `image/*`, `AttachmentThumbnail::write` sul percorso del temporaneo assemblato (GD legge l’immagine intera dal file; non è stata ottimizzata). PNG accanto al temporaneo, lato lungo massimo 160 px (`AttachmentThumbnail::EDGE`); se GD manca o l’immagine non si legge, upload ok senza thumb e senza `preview` Ajax.

In scheda e in modifica, la preview di un file già permanente è la stessa miniatura PNG da 160 px, costruita al momento dal file e poi rilasciata. In pagina entra solo quel PNG, non l’originale.

`switchable`: layout scelto in browser, chiave `localStorage` `chikara-attachment-layout:{slot}`.

### Interfaccia e limiti operativi

Una board per slot nel layout. Due layout da `view()`; con `switchable` l’operatore può cambiarli in pagina (`applyLayout` ridisegna ogni voce e riapplica le colonne da `data-columns`). Drop e input `multiple`: ogni file va a pezzi (anche i piccoli: un solo pezzo); i pezzi dello stesso file sono sequenziali, file diversi possono caricarsi in parallelo (`Promise.all`). Prima di ogni richiesta, `precheck`: se `file.size` supera `data-max-bytes` → messaggio `data-size-message` e stop senza richieste; se `file.type` non è vuoto e non è nell’elenco mime → messaggio `data-mime-message` e stop; `file.type` vuoto non viene filtrato dal JS (decide il server con `finfo` a fine upload). Durante l’upload compare una barra Bootstrap (`progress`) sopra la lista con il nome del file e avanzamento `received` / `file.size`; a completamento la barra sparisce e compare la card; in errore la barra sparisce e resta il messaggio in `[data-chikara-attachment-message]`. Il drop di file nuovi sulla zona upload non è riordino. Tetto `max`: `data-reached` disabilita drop e input; i file in eccesso in un batch danno errore a finestra, i precedenti restano.

La maniglia `ti-grip-vertical` (`data-chikara-handle`, `draggable="true"`) avvia il drag solo se cliccata sulla maniglia. Cursore: `grab` sulla maniglia e sull’icona interna; durante il drag `grabbing` (regole su `button.btn.chikara-attachment-handle` in `chikara.css`, prevalgono sul `pointer` di Bootstrap). Non è `pointer`.

Riordino (gallery e grid): all’`dragstart` il client inserisce un placeholder (`.chikara-attachment-placeholder`, bordo tratteggiato, larghezza e altezza uguali al bounding rect della card o della riga). La card reale riceve `data-held` ed esce dal flusso visivo; in `dragover` si sposta solo il placeholder (in gallery la metà sinistra/destra della card target decide prima/dopo; in grid sopra/sotto). Al `drop` sulla lista, il nodo trascinato sostituisce il placeholder, poi `saveOrder` come prima. `dragend` senza drop confermato rimuove il placeholder e ripristina l’ordine DOM precedente senza chiamare l’endpoint ordine.

Eliminazione: il cestino in gallery e grid apre la modale Bootstrap 5 creata da `attachments.js` (`data-chikara-attachment-delete-modal`), non `window.confirm`. Testo corpo da `chikara::chikara.attachment.delete_confirm` (es. it «Eliminare questo file?»); titolo e pulsante conferma da `chikara::chikara.delete`, annulla da `chikara::chikara.cancel`, etichetta chiusura da `chikara::chikara.close` (attributi `data-*` sulla board). Solo il pulsante Elimina invia `DELETE` all’URL della voce; Annulla, chiusura o `hidden.bs.modal` non toccano il file.

Upload POST (`chikara.attachments.upload`): campi `slot`, `file`, `name`, `size`, `offset`, `temp` (opzionale sul primo pezzo). Ordine PUT: JSON `{ "order": ["id", ...] }`. Meta PATCH: `{ "meta": { ... } }`.

### Autorizzazione

Gesti Ajax e download bozza: `OperationGate::allowsDefinition($definition, $operation)` con `operation` dalla sessione (`create` → `canCreate`; altro, in pratica `edit` → `canEdit`). Negato su Ajax: JSON errore HTTP 403; su download bozza: `abort(403)` senza JSON.

Download permanente (`chikara.attachments.file`): la `Screen` risolta da `AttachmentController::screenFor()` deve passare `canShow` o `canEdit`; altrimenti 403. La pagina show non apre bozza né URL Ajax upload; il link lista in show usa solo la rotta file quando l’utente può aprire la scheda.

### Rotte e config (riepilogo)

Registrate da `Chikara::routes()` nel gruppo autenticato, prefisso `chikara.prefix`, nomi in `Chikara::packageRouteNames()`:

| Metodo | Path (relativo al prefisso) | Nome |
| --- | --- | --- |
| POST | `attachments/{draft}` | `chikara.attachments.upload` |
| PUT | `attachments/{draft}/order` | `chikara.attachments.order` |
| PATCH | `attachments/{draft}/items/{item}` | `chikara.attachments.meta` |
| DELETE | `attachments/{draft}/items/{item}` | `chikara.attachments.destroy` |
| GET | `attachments/{draft}/items/{item}` | `chikara.attachments.download` |
| GET | `attachments/files/{attachment}` | `chikara.attachments.file` |

Il parametro `attachment` sulla seconda GET è vincolato numerico. Le quattro rotte mutanti restano Ajax JSON; le due GET scaricano il file in stream.

Config allegati nel pacchetto: `attachments.disk` (default `public`) e `attachments.chunk` (default `1048576`). Nessuna chiave di garbage collection bozze intere, scadenza bozze o pezzi temporanei interrotti.

### Cosa non c’è

- Garbage collector delle bozze abbandonate, TTL o pulizia schedulata.
- Garbage collector dei file temporanei lasciati a metà upload (pezzi interrotti).
- Promozione dall’editing inline in lista.
- `relation_select` / Ajax nei campi meta della board (solo input testo per l’id su `belongsTo`).

Dopo commit della promozione, l’id può restare in `chikara.attachment_drafts` anche se la cartella è stata rimossa.

### Esempio sulle note

Stesso modello inventato del manuale (`Note`), senza magazzini né altri domini.

1. Modello `App\Models\Note` come già descritto.
2. In `App\Entities\Note\Definition`, override `attachments()` con le class-string degli slot.
3. Classi in `App\Entities\Note\Attachments\`, ciascuna estende `EntityAttachment`.

Slot `sheets` (test):

```php
namespace App\Entities\Note\Attachments;

use Chikara\Attachments\AttachmentOutcome;
use Chikara\Attachments\AttachmentRecord;
use Chikara\Attachments\AttachmentScheme;
use Chikara\EntityAttachment;
use App\Models\Note;

class SheetsAttachment extends EntityAttachment
{
    public function entity(): string
    {
        return Note::class;
    }

    public function name(): string
    {
        return 'sheets';
    }

    public function mime(): array
    {
        return ['text/plain', 'image/png', 'application/pdf'];
    }

    public function scheme(AttachmentScheme $scheme): void
    {
        $scheme->string('caption')->nullable();
    }

    public function stored(AttachmentRecord $row): void
    {
        // Dominio applicativo dopo la promozione.
    }
}
```

Slot `linked` con `belongsTo` su un tag (modello fittizio `NoteTag`):

```php
$scheme->belongsTo('tag', NoteTag::class)->nullable()->onDelete('restrict');
```

Nel `Create` / `Edit` di `Note`, `layout()` può includere:

```php
FormLayout::attachment(SheetsAttachment::class),
FormLayout::attachment(LinkedAttachment::class),
```

La migrazione crea `entity_attachments` e `entity_attachment_refs`; i file permanenti stanno sul disco scelto da `disk()` (default da `chikara.attachments.disk`).

## Non implementato

Questi pezzi sono assenti. Una schermata non li simula dentro il proprio controller.

- un filtro per le colonne `time`
- `Column::searchLogic()` per personalizzare la ricerca globale su una colonna
- una chiave di `column()` per l’ordine iniziale: a stato vuoto parte la prima colonna, crescente
- un permesso sull’editor a classe, distinto dal permesso della colonna
- azioni di massa, modal di create e update
- FixedHeader, pdf
- tool di dominio o integrazione con i dati dell’applicazione sull’agente `Chikara\Ai\Assistant` (l’agente non registra tool)

`responsivePriority` su `column()` decide quali colonne restano visibili quando la tabella è `responsive`. `scroll` e `compact` arrivano da `settings()`; una variabile omonima sulla vista che rende la tabella vince su quel valore. `responsive` resta una variabile di quella vista (`false` se assente). Sulla pagina Screen la tabella sta in `chikara::embed.listing`: per attivare `responsive` si modifica quella vista pubblicata, oppure si passa la variabile nel render dell'embed. Una variabile messa solo su `{slug}.index` non arriva all'embed. Senza `responsive` il numero di priorità non cambia la pagina.

## Esempio: note

File che un’applicazione aggiunge. I nomi sono di esempio: il pacchetto non li crea da solo, li genera `chikara:entity` se si chiede lo slug `notes` e la classe `Note`.

| File | Contenuto |
| --- | --- |
| `app/Models/Note.php` | Tabella `notes`, chiave `note_id`, `SoftDeletes`, fillable `title` e `body`. |
| `app/Entities/Note/Index.php` | `EntityIndex`: colonne, ordine, filtri e `query()`. L’adapter la riceve con `forIndex()`. |
| `app/Entities/Note/Definition.php` | Blueprint, modello, colonna etichetta; espone `Index`, `Create`, `Show`, … |
| `app/Entities/Note/Show.php` | `scheme()` allineato a crea; `fields()` in sola lettura via `EntityShow`. |
| `app/Entities/NoteEntity.php` | `EntityScreen`: slug `notes`, modello, `definition()` verso `Definition`, etichette. `listing()` è `null`; `can*` usano i permessi `notes_entity_*`. |
| `app/Http/Controllers/Entities/Note/` | `NoteIndexController`, `NoteCreateController`, `NoteEditController`, `NoteDeleteController`, `NoteShowController`. |
| `resources/views/notes/` | `index`, `create`, `edit`, `show`: guscio della pagina; stampano `$listing`, `$form` o `$show` e `$actions`. |
| `bootstrap/chikara-entities.php` | Voce `notes` con screen, model, definition, listing, `operations` e eventuale `soft_deletes`. |
| `config/menu/top.php` | Gruppo Note con Elenco e Aggiungi su `NoteEntity`. |
| `config/menu/sidebar.php` | Link Pannello verso `chikara.dashboard`. |

URL, con prefisso `admin`:

- lista `GET /admin/notes`
- JSON `GET|POST /admin/notes/rows`
- crea `GET /admin/notes/create` e `POST /admin/notes/store`
- scheda `GET /admin/notes/show/{id}`
- modifica `GET /admin/notes/edit/{id}` e `PUT|PATCH /admin/notes/update/{id}`
- soft delete `DELETE /admin/notes/soft-delete/{id}`
- hard delete `DELETE /admin/notes/delete/{id}`

Il bottone Elimina della lista chiama il soft delete. Il record sparisce dalle query normali e conserva `deleted_at`. La rotta `delete` esiste e fa `forceDelete()`.

## Verifica

La suite del pacchetto sta in `packages/chikara/tests` e gira con Testbench su sqlite in memoria. Non usa il database né le schermate dell’applicazione che ospita il pacchetto durante lo sviluppo. L’assistente è coperto da `packages/chikara/tests/AssistantTest.php` (pulsante, rotte condizionate, proprietà conversazione, stream simulato).

Un filtro di colonna, nei test, si manda come `columns[i][columnControl][search]` con `logic` `contains` e `type` `text`.

Il test dei permessi di colonna costruisce una `DatatablesAdapter` anonima. L’utente senza il ruolo richiesto e senza il permesso di colonna dedicato non vede la colonna. Con il permesso, o con il ruolo, la vede. Il ruolo e il permesso vanno assegnati prima di chiamare `columns()`.

Assegnare i nomi stampati da `chikara:permissions` ai ruoli dell’applicazione non fa parte dell’API del pacchetto: lo fa il seeder del progetto. Una migrazione che rimpiazza permessi vecchi con `{slug}_entity_*` resta dell’applicazione.
