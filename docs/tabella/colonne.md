# Colonne

Con `listing()` a `null` il controller passa `Definition::getIndexDefinition()` a `forIndex()` dell'adapter configurato in `chikara.table`. Il default è `DatatablesAdapter`: colonne, filtri, export e modifica in cella stanno lì, non nel controller. `StaticAdapter` usa le stesse colonne e non aggiunge nulla. `listing()` valorizza un motore solo per una tabella scritta a mano. `tableAdapter()` sul controller indice sostituisce la config per quell'entità.

| Modo | Cosa si implementa |
| --- | --- |
| Da definizione | `EntityIndex` (di solito `Index` in `app/Entities/...`): `scheme(Listing)`, `order(Listing)`, `filters(Filters)` e `query(Builder)`. `EntityList::fromIndex()` invoca questi metodi e produce colonne, filtri e query. Le azioni di riga sono il default CRUD. |
| Scritta a mano | Una sottoclasse adapter con `columns()` e `query()`, indicata da `Screen::listing()`. Filtri, render e azioni si dichiarano con `column()` come sotto. |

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
| `responsivePriority` | assente | Più basso, più la colonna resta visibile quando la tabella è `responsive` (variabile di vista, vedi il manuale). Senza `responsive` il numero non cambia la pagina. |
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

`Listing::column()` richiede un campo già nello scheme con `listable`. `addColumn()` accetta solo nomi che non sono già un campo.

### Metodi sulla colonna in `Listing`

| Metodo | Se non si chiama | Effetto |
| --- | --- | --- |
| `label(string)` | per un campo: etichetta dell’attributo, o il nome; per `custom`: il nome | Intestazione e etichetta del filtro. Stringa vuota solleva `InvalidArgumentException`. |
| `render(Closure)` | nessun render proprio | Valore in cella come in [Render](render.md). |
| `editor(bool\|string\|Closure $editor = true, ?Closure $configure = null)` | `false` (nessuna matita), attribute e custom | Vedi [Editing inline](editing.md). Senza chiamata la colonna resta in sola lettura. Su attributo, `editor()` / `editor(true)` accendono l’editor di default del pacchetto (classe per tipo, payload `surface`); opzionale closure che configura l’istanza (`inline()`, `offcanvas()`, …). `editor(false)` spegne e scarta la closure. Una class-string deve essere sottoclasse di `InlineEditor`. Una `Closure` come unico argomento equivale a `editor(true, quella closure)`. Su `custom`, `editor()` / `editor(true)` non cambiano stato né closure memorizzata; `editor(false)` e una class-string valgono normalmente. |
| `searchable(bool)` | `false`, campo e colonna `custom` | Ricerca globale in alto. `searchable()` o `searchable(true)` la include. Non spegne il filtro sotto l’intestazione. |
| `orderable(bool)` | campo: `true`; colonna `custom`: `false` | Ordinamento su intestazione. |
| `orderLogic(Closure)` | l’ordine è la colonna della tabella | Query di ordinamento. Riceve la query e il verso `asc` o `desc`. Vedi [Ordinamento](ordinamento.md). |
| `hidden(bool)` | `false` | Colonna nascosta in pagina con `visible(false)`. |
| `exportable(bool)` | `true` | `false` esclude la colonna da Copia, CSV ed Excel. |
| `align(string)` | `left` | Allineamento di etichetta e dato: `left`, `center` o `right`. Un altro valore solleva `InvalidArgumentException`. La matita della modifica resta sul bordo destro della cella. |
| `see(?string $ability)` | nessun permesso proprio (vale `list` sulla Screen) | Ability Spatie per vedere la colonna. Ability `null` consente a chi passa `list` sulla Screen. Stringa vuota solleva `InvalidArgumentException`. |

`EntityList` applica anche i permessi sulla Screen (`list`, `update`) e sull'editor: vedi [Permessi](permessi.md).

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

Con `Index::scheme()`, lo stesso effetto è `Column::custom('total')`: senza chiamata, `searchable` e `orderable` restano `false`.

Il totale vive solo nella cella. Non si modifica dalla lista, e la lingua dell’utente non lo riformatta: il formato è quello scritto nel `render`.

## Azioni

Le azioni di riga e di intestazione di una lista da `EntityIndex` non si dichiarano sull'indice: l'adapter le ricava dagli URL che il controller mette nel contesto (`create`, `show`, `edit`, `delete`). Un URL assente perché l'operazione non è abilitata o non è consentita (vedi [Permessi](permessi.md)) toglie la voce. Il risultato è fisso: Crea nell'intestazione; Scheda, Modifica ed Elimina nella colonna Azioni.

Le classi sono `Chikara\Actions\EntityAction`, `Chikara\Actions\LinkAction` (sempre GET) e `Chikara\Actions\ActionGroup` (le disegna in fila: `header()` per il titolo pagina, `row()` per la colonna; zero azioni visibili non stampa nulla).

### Icone

Solo icone Tabler: in pagina `ti ti-{nome}`. Il nome accetta `plus`, `ti-plus` o `ti ti-plus`; il prefisso viene tolto. Stessa regola di `MenuItem::icon()`. Nome vuoto o con caratteri fuori da lettere, numeri e trattini solleva `InvalidArgumentException`.

### EntityAction

| Campo | Se manca | Effetto |
| --- | --- | --- |
| `label` | — | Obbligatorio. Vuoto solleva `InvalidArgumentException`. |
| `icon` | — | Obbligatorio, validato come sopra. |
| `url` | — | Obbligatorio. Vuoto solleva `InvalidArgumentException`. |
| `method` | `GET` | Solo `GET` o `DELETE`. Altro valore solleva `InvalidArgumentException`. |
| `ability` | `null` | `null` mostra l'azione a tutti. Stringa vuota solleva `InvalidArgumentException`. |

Factory predefinite (etichette da `chikara::chikara`):

| Factory | Icona | Metodo | Segnaposto URL |
| --- | --- | --- | --- |
| `create($url, $ability)` | `plus` | GET | nessuno |
| `show($url, $ability)` | `eye` | GET | `__ID__` sostituito con la chiave riga |
| `edit($url, $ability)` | `pencil` | GET | `__ID__` |
| `delete($url, $ability)` | `trash` | DELETE | `__ID__` |

DELETE è un form `POST` con `_token`, `_method=DELETE` e `data-chikara-delete`. GET è un link `<a>`. Il confirm in lista usa `data-chikara-confirm` sulla tabella.

### Pulsanti in intestazione

Un controller aggiunge pulsanti accanto al titolo sovrascrivendo `headerActions()` (ritorna una lista di `EntityAction` o `LinkAction`). Stanno accanto a Crea e non lo sostituiscono. `LinkAction::blank()` (o `EntityAction::blank()`) mette `target="_blank"` e `rel="noopener noreferrer"` sul link.

```php
protected function headerActions(): array
{
    return [(new LinkAction('Giacenze', 'download', route('reports.stock')))->blank()];
}
```

| Caso | Colonna Azioni | Pulsante in titolo |
| --- | --- | --- |
| nessuna azione di riga visibile | assente | — |
| nessuna azione di intestazione | — | nessun pulsante accanto al titolo |
| almeno un'azione di riga visibile | presente | secondo le azioni header |

La colonna Azioni ha `searchable`, `orderable`, `exportable` e `printable` a `false`, classe `chikara-actions`, e non entra in export né in stampa. Cambiare le azioni di riga di una lista da `EntityIndex` non è previsto: chi serve un insieme diverso scrive la lista a mano.

### Tabella scritta a mano

Con `Screen::listing()` valorizzato il server non aggiunge la colonna Azioni. Se la tabella ha `data-chikara-show`, `data-chikara-edit` o `data-chikara-destroy` (dal controller) e nessuna colonna ha già classe `chikara-actions`, il JS aggiunge in coda la colonna con Scheda, Modifica ed Elimina testuali. Con `listing()` a `null` e l'indice legato all'adapter, le azioni arrivano dal server.

### Componenti Blade

`<x-chikara.action>` rende un'azione singola. `<x-chikara.actions>` è il contenitore in fila. Valgono anche fuori dalla tabella.
