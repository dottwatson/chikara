# Permessi

Ogni livello si dichiara per conto suo. Un permesso sulla schermata non si copia sulle colonne, e un permesso di colonna non nasconde il campo nel form.

| Si vuole decidere | Si scrive | Risultato |
| --- | --- | --- |
| Chi entra nella risorsa | `permission()` o `abilities()` nel controller | Lista, scheda, creazione, modifica, cancellazione. |
| Chi vede una colonna | `permissions` in `column()` | La colonna c’è oppure no, filtro compreso. |
| Chi modifica una cella | `permission` dentro `editable`, e l’abilità `update` | La matita c’è oppure no. |
| Chi vede un campo in scheda | `Field::can()` | Il campo c’è in scheda e, se è figlio di un repeatable, nel widget. Il form di crea e modifica elenca gli attributi di `scheme()`. |
| Chi vede una voce di menu | `can()` sulla voce | Il link c’è oppure no. La rotta resta da proteggere nel controller. |

I nomi dei permessi e dei ruoli sono quelli dell’applicazione, tramite Spatie. Senza Spatie il pannello funziona lo stesso: `permission()` a `null` apre l’azione a chi è autenticato. Una colonna che chiede un ruolo resta nascosta, perché l’utente non ha il metodo per rispondere.

## Schermata

`permission()` ritorna un permesso, oppure `null`. Il default è `null`: l’azione è aperta a chi è autenticato.

`abilities()` assegna un permesso a ciascuna azione. Se non si sovrascrive, tutte usano il valore di `permission()`.

| Chiave | Apre |
| --- | --- |
| `list` | La lista e i suoi dati. Senza, la pagina risponde che l’azione non è consentita. |
| `create` | Il form di creazione e il salvataggio. Senza, sparisce Nuovo. |
| `update` | Modifica, salvataggio e matita in lista. Senza, spariscono Modifica e la matita. |
| `show` | La scheda. Senza, sparisce Scheda. |
| `delete` | La cancellazione definitiva. |
| `softDelete` | La cancellazione che tiene il record. Su un modello con `SoftDeletes`, Elimina usa questa azione quando è consentita. |

```php
protected function permission(): ?string
{
    return 'manage_articles';
}

protected function abilities(): array
{
    return [
        'list' => 'see_articles',
        'create' => 'manage_articles',
        'update' => 'manage_articles',
        'delete' => 'manage_articles',
        'softDelete' => 'manage_articles',
        'show' => 'see_articles',
    ];
}
```

Un permesso che non esiste viene negato. La pagina non va in errore.

Copia, CSV, Excel e Stampa dipendono da `crud()->export()` sull'entity e da `:export` sulla tabella: vedi [Export](export.md). Colonne e Azzera filtri non usano quel permesso. Per tenere fuori una colonna dal file si usano `exportable` e `printable` (o `exportable()` sulla colonna dell'entity).

## Colonna

La colonna resta se l’utente ha uno dei ruoli oppure uno dei permessi. Le due liste sono alternative: ne basta uno. Se si scrive solo una delle due chiavi, si controlla solo quella.

```php
$this->column('price', [
    'label' => 'Prezzo',
    'permissions' => [
        'roles' => 'editor',
        'permissions' => ['see_price', 'manage_articles'],
    ],
]);
```

| Scrittura | Chi vede la colonna |
| --- | --- |
| `'permissions' => ['roles' => 'editor', 'permissions' => 'see_price']` | Il ruolo `editor`, oppure il permesso `see_price`. |
| `'permissions' => ['roles' => ['editor', 'admin']]` | Uno di quei ruoli. |
| `'permissions' => ['permissions' => ['see_price', 'manage_articles']]` | Uno di quei permessi. |
| `'permissions' => 'see_price'` | Quel permesso. |
| `'permission' => 'see_price'` | Quel permesso. Se c’è anche `permissions`, i nomi si sommano. |
| chiave assente, o liste vuote | Chiunque veda la lista. |

Un nome può essere una stringa o una lista di stringhe. Le stringhe vuote si ignorano.

Senza un utente collegato, una colonna che chiede un ruolo o un permesso non viene disegnata. Un ruolo o un permesso inesistente conta come non posseduto. In una lista di ruoli, un nome sconosciuto non impedisce di riconoscere gli altri.

Il permesso si legge quando la lista viene costruita, all’inizio della richiesta. Assegnare il ruolo dopo quel momento non cambia la pagina già preparata.

Il permesso di colonna lascia il campo nel form. Per il form si usa `Field::can()`.

## Colonna da Index (`see`)

Su una colonna in `Index::scheme()`, `see(?string $ability)` fissa l’ability di colonna. Se non si chiama, vale `see` dell’attributo in `data()`. Ability `null` consente la colonna a chi passa `crud.list`. Stringa vuota solleva `InvalidArgumentException`.

`EntityList` scarta le colonne il cui `see` non passa, prima di costruire filtri e query.

## Export da blueprint

In `crud(Crud $crud)` su `Chikara\Entity`, `$crud->export(?string $ability)` imposta il permesso dell’export tabella. Senza chiamata, `export` resta `null` e `EntityList::exportable()` è vero per chi passa `list`. Ability vuota solleva; `null` è consentito. Con `EntityList::fromIndex()`, `IndexResource` parte con tutte le ability CRUD a `null` (export incluso): il permesso export della lista non si legge ancora da un `Crud` sulla `Definition`, salvo evoluzione del codice.

È distinto da `list`, `create`, `read`, `update` e `delete`. Vedi [Export](export.md).

## Modifica in lista

La matita richiede l’abilità `update` dell'entity e la rotta di modifica in lista. Senza una delle due, nessuna cella è modificabile.

Dentro un `editable` scritto come array, `permission` e `permissions` usano le stesse forme della colonna. Se l’utente non le supera, la cella resta visibile e la matita no. Il salvataggio viene rifiutato.

```php
'editable' => [
    'type' => 'select',
    'options' => [
        'draft' => 'Bozza',
        'published' => 'Pubblicato',
    ],
    'permission' => 'edit_status',
],
```

Un editor a classe occupa da solo il valore di `editable` e non porta un permesso accanto. Per limitarlo si mette `permissions` sulla colonna: sparisce l’intera colonna. In alternativa resta l’abilità `update`, che vale per tutte le matite dell'entity.

## Campo di form e scheda

`can()` sul campo vale per il form e per la scheda.

| `can()` | Effetto |
| --- | --- |
| assente, `null`, stringa vuota | Il campo si vede. |
| permesso posseduto | Il campo si vede. |
| permesso assente o non posseduto | Il campo sparisce dalla scheda e dai figli di un repeatable. |

```php
Field::text('price', 'Prezzo')->can('see_price'),
```

`formRequest()` resta sull'identità della schermata. `persist()` non la esegue: le regole sono quelle di `scheme()`.
