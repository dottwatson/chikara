# Colonne

Con `listing()` a `null` il controller passa `Definition::getIndexDefinition()` a `forIndex()` dell'adapter configurato in `chikara.table`. Il default è `DatatablesAdapter`: colonne, filtri, export e modifica in cella stanno lì, non nel controller. `StaticAdapter` usa le stesse colonne e non aggiunge nulla. `listing()` valorizza un motore solo per una tabella scritta a mano. `tableAdapter()` sul controller indice sostituisce la config per quell'entità.

| Modo | Cosa si implementa |
| --- | --- |
| Da definizione | `Index`: `scheme()`, `order()`, `filters()` e `query()`. `EntityList::fromIndex()` e `IndexResource` li esportano. Le azioni di riga sono il default CRUD. |
| Legacy entity | `entity()` sull'adapter: colonne, filtri e query da `Entity::toArray()` via `EntityList::from()`. |
| Scritta a mano | Una sottoclasse con `columns()` e `query()`, indicata da `listing()`. Filtri, render e azioni si dichiarano con `column()` come sotto. |

`columns()` può essere eseguito più volte nella stessa richiesta. Va scritto in modo da poter ripartire da zero: niente contatori, niente append su proprietà della classe.

`query()` è la query della lista. Scheda, form e cancellazione usano la `query()` del controller, che è un altro metodo. Un vincolo che deve valere in entrambi i posti si scrive in entrambi, oppure si mette uno scope globale sul modello.

## Tabella scritta a mano

```php
use Chikara\DataTables\DatatablesAdapter;
use Illuminate\Database\Eloquent\Builder;

class ArticleDataTable extends DatatablesAdapter
{
    public function columns(): array
    {
        return [
            $this->column('title', 'Titolo'),
            $this->column('published_on', 'Pubblicato il'),
        ];
    }

    public function query(): Builder
    {
        return Article::query();
    }
}
```

Una stringa al posto delle opzioni è l’etichetta: `$this->column('title', 'Titolo')` equivale a `['label' => 'Titolo']`.

### Opzioni di `column()`

| Chiave | Se manca | Effetto |
| --- | --- | --- |
| `label` | il titolo è il nome della colonna | Intestazione, e etichetta del filtro. |
| `data` | uguale al nome | Attributo da cui arriva il valore. Si cambia quando il dato mostrato sta sotto un altro nome. |
| `searchable` | `true` in Yajra | La colonna entra nella ricerca in alto. `false` la esclude da quella ricerca, non dal filtro sotto l’intestazione. |
| `orderable` | `true` in Yajra | L’intestazione si può cliccare per ordinare. Vedi [Ordinamento](ordinamento.md). |
| `exportable` | `true` in Yajra | `false` aggiunge `chikara-no-export` e tiene la colonna fuori da Copia, CSV ed Excel. Vedi [Export](export.md). |
| `printable` | `true` in Yajra | `false` aggiunge `chikara-no-print` e tiene la colonna fuori dalla stampa. |
| `width` | la larghezza è libera | Larghezza della colonna, per esempio `12rem`. |
| `addClass` | nessuna classe | Classe aggiunta alle celle di quella colonna. |
| `responsivePriority` | assente | Più basso, più la colonna resta visibile quando la lista chiama `useResponsive()`. Senza quella chiamata il numero non cambia la pagina. |
| `permissions` | la colonna si vede | Chi può vedere la colonna. Vedi [Permessi](permessi.md). |
| `permission` | — | Si somma a `permissions`. |
| `render` | il valore, formattato se è una data o un numero | Testo o HTML della cella. Vedi [Render](render.md). |
| `filter` | nessun campo sotto l’intestazione | Filtro di quella colonna. Vedi [Filtri](filtri.md). |
| `editable` | la cella è solo lettura | Modifica dalla lista. Vedi [Editing inline](editing.md). |
| `hidden` | la colonna è visibile | `true` imposta `visible(false)` in Yajra. |
| `align` | `left` | Allineamento di etichetta e dato: `left`, `center` o `right`. Un altro valore solleva `InvalidArgumentException`. La matita della modifica resta sul bordo destro della cella. |

Una colonna nascosta da un permesso non compare in intestazione, non ha filtro e il suo valore non viene inviato al browser.

## Colonne da Index

Nella classe `Index` (sotto `app/Entities/{Nome}/`), `scheme(Listing $list)` configura le colonne. I campi `listable` del blueprint di `Definition::scheme()` diventano colonne di default. Si rifiniscono con `$list->column('nome')`. L’ordine visibile sta in `order(Listing $list)` con `$list->order(...)`, non dentro `scheme()`. Una colonna calcolata entra con `$list->addColumn(Column::custom('nome'))`.

```php
use Chikara\Entities\Column;
use Chikara\Entities\Listing;

public function scheme(Listing $list): void
{
    $list->column('title')->label('Titolo');
    $list->addColumn(
        Column::custom('total')
            ->label('Totale')
            ->render(fn ($row) => (string) $row->amount)
    );
}

public function order(Listing $list): void
{
    $list->order('code', 'title', 'status');
}
```

Su un blueprint monolitico `Chikara\Entity`, `list()` e `order()` restano l’API di `definition()`. La lista dell'entità generata sta su `Index`.

`Listing::column()` richiede un campo già in `data()`. `addColumn()` accetta solo nomi che non sono già un campo.

### Metodi sulla colonna in `Listing`

| Metodo | Se non si chiama | Effetto |
| --- | --- | --- |
| `label(string)` | per un campo: etichetta dell’attributo, o il nome; per `custom`: il nome | Intestazione e etichetta del filtro. Stringa vuota solleva `InvalidArgumentException`. |
| `render(Closure)` | nessun render proprio | Valore in cella come in [Render](render.md). |
| `editor(string\|false\|null)` | campo da attributo: `null` (editor di default); colonna `custom`: `false` (nessuna matita) | Vedi [Editing inline](editing.md). `false` spegne l’editor. Una class-string deve essere sottoclasse di `InlineEditor`. |
| `searchable(bool)` | campo: `true`; colonna `custom`: `false` | Ricerca globale in alto. Non spegne il filtro sotto l’intestazione. |
| `orderable(bool)` | campo: `true`; colonna `custom`: `false` | Ordinamento su intestazione. |
| `orderLogic(Closure)` | l’ordine è la colonna della tabella | Query di ordinamento. Riceve la query e il verso `asc` o `desc`. Vedi [Ordinamento](ordinamento.md). |
| `hidden(bool)` | `false` | Colonna nascosta in pagina con `visible(false)`. |
| `exportable(bool)` | `true` | `false` esclude la colonna da Copia, CSV ed Excel. |
| `align(string)` | `left` | Allineamento di etichetta e dato: `left`, `center` o `right`. Un altro valore solleva `InvalidArgumentException`. La matita della modifica resta sul bordo destro della cella. |
| `see(?string $ability)` | per un campo: `see` dell’attributo; per `custom`: nessun permesso | Ability Spatie per vedere la colonna. Ability `null` consente a chi passa `crud.list`. Stringa vuota solleva `InvalidArgumentException`. |

`EntityList` applica anche `crud.list`, `crud.update` e i permessi di campo sull’editor: vedi [Permessi](permessi.md).

## Relazione

Il nome della colonna resta la chiave esterna. Il `render` mostra il testo della relazione. `EntityList::query()` può precaricare le relation dichiarate sulle colonne visibili.

```php
$list->column('user_id')->render(fn ($row) => $row->user?->name ?? '');
```

Senza `orderLogic`, il clic sull’intestazione ordina per `user_id`. Per ordinare per nome si scrive la query in `orderLogic`: il dettaglio è in [Ordinamento](ordinamento.md). Una colonna il cui nome finisce in `_id` resta un identificativo: non viene scritta come numero con i separatori delle migliaia.

## Colonna calcolata

Una colonna che non esiste sul database si dichiara con `searchable` a `false` e un `render`. Senza `orderLogic`, anche `orderable` è `false`: se resta ordinabile, la lista non riesce a leggere i dati. Con `orderLogic` l’intestazione usa la query descritta in [Ordinamento](ordinamento.md).

```php
$this->column('total', [
    'label' => 'Totale',
    'searchable' => false,
    'orderable' => false,
    'render' => fn (Article $article) => number_format((float) $article->price * (int) $article->quantity, 2, ',', ''),
]);
```

Con `Index::scheme()`, lo stesso effetto è `Column::custom('total')` con `searchable(false)` e `orderable(false)` se non si chiamano i metodi (default della custom).

Il totale vive solo nella cella. Non si modifica dalla lista, e la lingua dell’utente non lo riformatta: il formato è quello scritto nel `render`.

## Azioni

Le azioni usano `Chikara\Actions\EntityAction`, `Chikara\Actions\LinkAction` (sempre GET), `Chikara\Actions\ActionGroup` e `Chikara\Actions\ActionGroupDropdown`. Si dichiarano in `actions(ActionGroup $actions)` sull'entity. L’adapter le disegna in intestazione pagina e nella colonna Azioni.

### Icone

Solo icone Tabler: in pagina `ti ti-{nome}`. Il nome accetta `plus`, `ti-plus` o `ti ti-plus`; il prefisso viene tolto. Stessa regola di `MenuItem::icon()`. Nome vuoto o con caratteri fuori da lettere, numeri e trattini solleva `InvalidArgumentException`.

### EntityAction

| Campo | Se manca | Effetto |
| --- | --- | --- |
| `label` | — | Obbligatorio. Vuoto solleva `InvalidArgumentException`. |
| `icon` | — | Obbligatorio, validato come sopra. |
| `url` | — | Obbligatorio. Vuoto solleva `InvalidArgumentException`. |
| `method` | `GET` | Solo `GET` o `DELETE`. Altro valore solleva `InvalidArgumentException`. |
| `ability` | `null` | `null` mostra l’azione a tutti. Stringa vuota solleva `InvalidArgumentException`. |

Factory predefinite (etichette da `chikara::chikara`):

| Factory | Icona | Metodo | Segnaposto URL |
| --- | --- | --- | --- |
| `create($url, $ability)` | `plus` | GET | nessuno |
| `show($url, $ability)` | `eye` | GET | `__ID__` sostituito con la chiave riga |
| `edit($url, $ability)` | `pencil` | GET | `__ID__` |
| `delete($url, $ability)` | `trash` | DELETE | `__ID__` |

DELETE è un form `POST` con `_token`, `_method=DELETE` e `data-chikara-delete`. GET è un link `<a>`. Il confirm in lista usa `data-chikara-confirm` sulla tabella. Nel menu a tendina (`ActionGroupDropdown`) le stesse azioni passano da `renderMenu()`: voce `dropdown-item` (DELETE con classe `text-danger`).

### ActionGroup e ActionGroupDropdown

`ActionGroup` mette le azioni visibili in fila (`header()` per il titolo pagina, `row()` per la colonna). Zero azioni visibili dopo i permessi non stampa nulla (`renderGroup` con array vuoto ritorna stringa vuota).

`ActionGroupDropdown` estende `ActionGroup` e usa lo stesso `header()` e `row()`. Le azioni compaiono in un menu Bootstrap (`<x-chikara.actions-dropdown>`); ogni voce è resa con `renderMenu()` invece che `render()`.

Costruttore: `public function __construct(?string $label = null)`.

| `label` | Effetto |
| --- | --- |
| `null` (default) | Etichetta del pulsante: `__('chikara::chikara.actions')`. |
| stringa non vuota | Etichetta del pulsante: quel testo. |
| `''` | Solleva `InvalidArgumentException` con messaggio `L'etichetta dell'azione è vuota.`. |

Il tipo di gruppo lo sceglie l'entity con `actionGroup(): ActionGroup`. Il default in `Chikara\Entity` è `return new ActionGroup;` (pulsanti in fila). Per il menu a tendina si sovrascrive e si ritorna `new ActionGroupDropdown` o `new ActionGroupDropdown('Operazioni')` se serve un’etichetta fissa.

```php
public function actionGroup(): ActionGroup
{
    return new ActionGroupDropdown;
}
```

`actions(ActionGroup $actions)` non cambia: si chiamano sempre `$actions->header(...)` e `$actions->row(...)`. L’adapter istanzia il gruppo con `entity->actionGroup()`, poi invoca `entity->actions($group)` e infine `renderHeader()` / `renderRow()` sullo stesso oggetto.

### Default e sostituzione

Se l'entity non registra azioni in `actions()`, l’adapter aggiunge il default: Crea in header (se esiste l’URL create e il permesso), Scheda / Modifica / Elimina in riga (se esistono URL e permessi CRUD). Ogni voce è visibile solo se `ability` è `null` o consentita e l’URL del controller non è `null`.

Se `actions()` dichiara almeno un’azione in header o in riga, il default non si applica: non si fondono.

I pulsanti aggiunti con `headerActions()` in `{Classe}IndexController::index()` (argomenti di `table()`) stanno accanto a questo header. Non entrano in `actions()` e non spengono il default dell'entity. `LinkAction::blank()` (o `EntityAction::blank()`) mette `target="_blank"` e `rel="noopener noreferrer"` sul link.

| Caso | Colonna Azioni | Pulsante in titolo |
| --- | --- | --- |
| `rowActions()` vuoto dopo i permessi | assente | — |
| `renderHeader()` vuoto | — | nessun pulsante accanto al titolo |
| almeno un’azione di riga visibile | presente | secondo le azioni header |

La colonna Azioni ha `searchable`, `orderable`, `exportable` e `printable` a `false`, classe `chikara-actions`, e non entra in export né in stampa.

### Tabella scritta a mano

Senza `index()` né `entity()`, il server non aggiunge la colonna Azioni. Se la tabella ha `data-chikara-show`, `data-chikara-edit` o `data-chikara-destroy` (dal controller) e nessuna colonna ha già classe `chikara-actions`, il JS aggiunge in coda la colonna con Scheda, Modifica ed Elimina testuali. Non vale per la lista con `index()` o `entity()`: lì le azioni arrivano dal server.

### Componenti Blade

`<x-chikara.action>` rende un’azione singola (`menu` per le voci del dropdown). `<x-chikara.actions>` è il contenitore in fila (`action-group`). `<x-chikara.actions-dropdown>` è il pulsante con menu; non stampa nulla se la lista `actions` è vuota. Valgono anche fuori dalla tabella.