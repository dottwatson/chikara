# Permessi

Ogni livello si dichiara per conto suo. Un permesso `notes_entity_list` sulla Screen non si copia sulle colonne, e un permesso di colonna non nasconde il campo nel form.

| Si vuole decidere | Si scrive | Risultato |
| --- | --- | --- |
| Chi può fare un’operazione sulla risorsa | Metodi `can*` su `EntityScreen` (default `{slug}_entity_{operazione}`) | Lista, scheda, creazione, modifica, cella in lista, cancellazione. |
| Chi vede una colonna | `see()` sulla colonna di `Index::scheme()`; `permissions` in `column()` su una tabella scritta a mano | La colonna c’è oppure no, filtro compreso. |
| Chi modifica una cella | `canInline` sulla Screen; attributo `manageable` in `Edit::scheme()`; `permission` dentro `editable` su tabella manuale | La matita c’è oppure no. |
| Chi vede i pulsanti export | `EntityIndex::canExport()` (default `true`) via `DatatablesAdapter::exports()` | Copia, CSV, Excel, Stampa in UI. |
| Chi vede una voce di menu entity | `->list()` / `->create()` su `MenuGroup` | Elenco e Aggiungi da `canList` / `canCreate`. |
| Chi vede una voce custom | `MenuItem::can($ability)` su link non entity | Ability a stringa via `Allowable::allowAny()`. |

I nomi `{slug}_entity_*` e le ability di colonna sono dell’applicazione (tipicamente registrate in Gate, spesso con Spatie). `php artisan chikara:permissions` elenca in tabella i nomi operazione dedotti dal direttorio (`bootstrap/chikara-entities.php`), ciascuno accanto allo slug dell’entity; non crea righe nel database.

## Access (pannello)

`Chikara\Support\Access` è il motore **dentro Chikara** per permesso, ruolo e superadmin. `Chikara\Support\Allowable` è il trait sul `$this`: `allowAny()`, `allowAll()`, `allowUntil()` e `isSuperadmin()` restituiscono un booleano. Non sostituisce né estende Laravel Gate.

- **Permessi:** ability Gate. `Access::permission()` → superadmin di pannello oppure `Gate::forUser($user)->check()`. `Access::define()` → `Gate::define()`.
- **Ruoli:** non sono ability Gate. `Access::role()` / `Access::anyRole()` → `RoleChecker` (binding predefinito `HasRoleChecker`: `hasRole()` sul modello se esiste). Utente nullo, metodo assente, ruolo vuoto o sconosciuto → negato (page-safe).
- **Superadmin:** `config('chikara.superadmin_roles')` (default `developer`), verificato via `RoleChecker`; non è `Gate::before` globale.

`Allowable` è l’API contestuale. Utente omesso = guard Chikara, `user: null` = ospite. `allowAny()`: permessi e ruoli in OR. `allowAll()`: ogni permesso e ogni ruolo nominati. `allowUntil()`: liste assenti = consentito, altrimenti `allowAny()`. `isSuperadmin()` chiede `Access`. Negazione: `!allowAny()` / `!allowAll()`. `see()` e le azioni di lista usano `allowUntil()`. `OperationGate` chiama i `can*` della Screen, che nei default usano `$this->allowAny()`.

Senza `hasRole()` sul modello (o senza ribindare `RoleChecker`), i controlli ruolo del pannello negano; i permessi restano disponibili via Gate. Middleware `Authenticate` e `chikara.gate` usano Laravel `can:`. Un controller custom del pannello usa `Allowable`.

## Schermata (`EntityScreen`)

La Screen concreta estende `Chikara\Http\Entities\EntityScreen`. Metodi disponibili: `canList`, `canShow`, `canCreate`, `canStore`, `canEdit`, `canUpdate`, `canInline`, `canDelete`, `canSoftDelete(?Authenticatable $user): bool`.

Default: `permissionName($operation)` restituisce `{slug}_entity_` + operazione in snake (`soft_delete` per `softDelete`); il metodo `can*` chiama `$this->allowAny(permissions: nome, user: $user)`. Ospite o senza permesso: `false`. Superadmin di pannello passa prima del permesso. Lo stesso superadmin passa una colonna e una voce di menu che chiedono un altro ruolo o un altro permesso. Il pacchetto non crea i ruoli in `superadmin_roles`.

| Coppia | Comportamento default |
| --- | --- |
| `canStore` | Uguale a `canCreate`, salvo override di `canStore`. |
| `canUpdate` | Uguale a `canEdit`, salvo override di `canUpdate`. Vale il salvataggio della scheda. |
| `canInline` | Permesso `{slug}_entity_inline`. Non segue `canEdit`. Vale la cella in lista. |

Un’operazione conta solo se è in `operations` della voce del direttorio (le rotte `chikara.{slug}.{azione}` si registrano all’avvio da lì; vedi manuale, sezione Rotte).

| Operazione gate | Controller / effetto |
| --- | --- |
| `list` | `index`, `table`, `rows`; senza permesso la lista risponde 403. |
| `create` | Form di creazione. |
| `store` | Salvataggio creazione. |
| `edit` | Form di modifica; embed form `update` usa `edit` in autorizzazione. |
| `update` | Salvataggio della scheda di modifica. |
| `inline` | Matita e salvataggio della cella in lista. |
| `show` | Scheda. |
| `delete` | Cancellazione definitiva. |
| `softDelete` | Archiviazione con `SoftDeletes`. |

`Chikara\Support\OperationGate::allows($screen, $operation)` chiama `app($screen)->can{Op}($utente del guard Chikara)`. I controller entity usano `authorizeOperation()` con lo stesso mapping.

Override tipico: ridefinire un solo `canEdit` per negare la modifica mantenendo altre operazioni con permessi distinti in Gate.

Non esistono `Screen::permission()` né `Screen::operations()` nel contratto attuale.

## Colonna di una tabella scritta a mano

Solo per le sottoclassi di `DatatablesAdapter` con `column()` a array. La colonna resta se l’utente ha uno dei ruoli oppure uno dei permessi. Le due liste sono alternative: ne basta uno. `allowsColumn()` chiama `Allowable::allowUntil()`, che passa da `Access`. Non usa `OperationGate`.

```php
$this->column('price', [
    'label' => 'Prezzo',
    'permissions' => [
        'roles' => 'editor',
        'permissions' => ['see_price', 'products_entity_list'],
    ],
]);
```

| Scrittura | Chi vede la colonna |
| --- | --- |
| `'permissions' => ['roles' => 'editor', 'permissions' => 'see_price']` | Il ruolo `editor`, oppure il permesso `see_price`. |
| `'permissions' => ['roles' => ['editor', 'admin']]` | Uno di quei ruoli. |
| `'permissions' => ['permissions' => ['see_price', 'products_entity_list']]` | Uno di quei permessi. |
| `'permissions' => 'see_price'` | Quel permesso. |
| `'permission' => 'see_price'` | Quel permesso. Se c’è anche `permissions`, i nomi si sommano. |
| chiave assente, o liste vuote | Chiunque veda la lista. |

Il permesso di colonna non toglie il campo dal form di crea e modifica.

## Colonna da Index (`see`)

Su una colonna in `Index::scheme()`, `see(?string $ability)` fissa l’ability di colonna. Se non si chiama, `resolvedSee()` è `null` e la colonna è visibile a chi vede la lista (nessun permesso colonna aggiuntivo). Stringa vuota solleva `InvalidArgumentException`.

`EntityList` scarta le colonne il cui `see` non passa in `allowUntil()`, prima di costruire filtri e query.

## Export (UI)

`DatatablesAdapter::exports()` con lista da `EntityIndex` chiama `Index::canExport($user)` (default `true`) solo se il plugin `export` è acceso. `plugins()` senza `export` nasconde Copia, CSV, Excel e Stampa a tutti. Con il plugin acceso e `:export` sulla tabella i quattro pulsanti compaiono per chi passa `canExport`.

Non c’è un permesso export separato: chi passa `canList` riceve il JSON `rows` e può copiare i dati anche senza pulsanti export. `canExport` controlla solo la UI dei quattro pulsanti. Dettagli in [Export](export.md).

## Modifica in lista

La matita richiede `canInline` vero, operazione `inline` nel direttorio (rotta registrata all’avvio) e attributo `manageable` nello `scheme()` di `Edit` (colonne entity). Il salvataggio passa da `authorizeOperation('inline')`.

Non c’è un permesso dedicato per colonna sulla matita entity: per nasconderla si usa `see()` sulla colonna o si nega `canInline`.

Su una tabella scritta a mano, dentro `editable` ad array, `permission` e `permissions` usano le stesse forme della colonna. Un editor a classe non porta `permission` accanto: si nasconde con `permissions` sulla colonna intera.

## Form, scheda e relazioni Ajax

Il form di crea e modifica e la scheda non hanno permesso per campo: valgono `canCreate` / `canStore` e `canEdit` / `canUpdate` del controller.

`GET chikara.relations` autorizza con `canCreate` **oppure** `canEdit` sulla Screen del form (slug nel path). Non serve `list` sulla Screen dell’entità correlata. Chi può aprire crea o modifica vede le etichette nel JSON Select2.

Embed `Listing` e `Form` usano lo stesso `OperationGate` dei controller. La dichiarazione extra è `allowAny()`, `allowAll()`, `allowUntil()` o `isSuperadmin()`. In autorizzazione il chiamante usa `Allowable::allowDeclared()` sul metodo e sulle liste salvate.

## Menu

Le voci entity usano `MenuGroup::list($screen, …)` e `::create($screen, …)` con class-string `EntityScreen`. Visibilità da `canList` e `canCreate` (`MenuAccess::allowsScreen` → `Allowable` nei default), senza `manage_{slug}` sulle entità. `permission` su link e gruppi passa da `Allowable::allowAny()`. `roles` passa da `MenuAccess::anyRole()` → `Allowable::allowAny()`. Voci `link()` / `external()` possono usare `->can('ability')` per voci non entity.