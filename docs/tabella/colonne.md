# Colonne

Con `listing()` a `null` la pagina Screen costruisce `Listing::of(Definition::class)->adapter($this->tableAdapter())->forScreen($this->listingContext())` e `rows()` / `inlineRecord()` aprono lo stesso adapter con `forIndex()` su `Definition::getIndexDefinition()`. Il default di `tableAdapter()` è `config('chikara.table')`, di solito `DatatablesAdapter`: colonne, filtri, export e modifica in cella stanno nell'`Index`, non nel controller. `StaticAdapter` usa le stesse colonne e non aggiunge nulla. `listing()` valorizza un motore per `rows()` e `inlineRecord()` di una tabella scritta a mano. L'`index()` generato continua a stampare l'embed lista della definizione. Per mostrare quel motore in pagina, `index()` assegna `$listing = $this->engine()->page($this->listingContext())` e `$actions = $this->indexHeading()`. `tableAdapter()` sul controller indice sostituisce la config per quell'entità.

| Modo | Cosa si implementa |
| --- | --- |
| Da definizione | `EntityIndex` (di solito `Index` in `app/Entities/...`): `scheme(Listing)`, `order(Listing)`, `filters(Filters)` e `query(Builder)`. `EntityList::fromIndex()` invoca questi metodi e produce colonne, filtri e query. Le azioni di riga sono il default CRUD. |
| Scritta a mano | Una sottoclasse adapter con `columns()` e `query()`, indicata da `Screen::listing()`. `rows()` e `inlineRecord()` usano quel motore. La pagina lista resta quella del controller indice: `index()` assegna `$listing = $this->engine()->page($this->listingContext())` e `$actions = $this->indexHeading()`. Filtri, render e azioni si dichiarano con `column()` come sotto. |

`plugins()` e `settings()` sono opzionali sull’`Index` e sull’adapter. L’elenco di ciò che si può usare è `availablePlugins()` e `availableSettings()` sull’adapter. `Adapter` ritorna liste vuote. `StaticAdapter` non ha plugin e accetta solo `actions` (`tail` default, `head`). `DatatablesAdapter` elenca `filters`, `columns` ed `export`, tutti accesi di default, `paging` con valori `bottom` (default), `top` e `both`, `scroll` e `compact` come booleani con default `false`, e `actions` con valori `tail` (default) e `head`. Le viste della lista leggono prima una variabile `scroll` o `compact` passata a quella vista, poi il valore in `settings`. Sulla pagina Screen la tabella sta in `chikara::embed.listing`: una variabile messa solo su `{slug}.index` non arriva all'embed. Il dettaglio, compresi gli effetti, sta nel manuale, sezione «Plugin e impostazioni». `null` da `plugins()` e `[]` da `settings()` lasciano quei default. Un array di `plugins()` accende solo i nomi elencati che contiene. `settings()` sovrascrive solo le chiavi elencate, con un valore tra quelli accettati. L’indice, quando ritorna un array, sostituisce l’elenco plugin dell’adapter; le chiavi di `settings()` che scrive sostituiscono le stesse chiavi dell’adapter.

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
| `see(?string $ability)` | nessun permesso proprio (vale `list` sulla Screen) | Ability Gate (via `allowUntil()` → `Access`) per vedere la colonna. Ability `null` consente a chi passa `list` sulla Screen. Stringa vuota solleva `InvalidArgumentException`. |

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

`DatatablesAdapter` e `StaticAdapter` ricavano le azioni dagli URL che il controller mette nel contesto (`create`, `show`, `edit`, `delete`). Un URL assente perché l'operazione non è abilitata o non è consentita (vedi [Permessi](permessi.md)) toglie la voce. Sulla pagina Screen, Crea sta in `$actions` della vista `{slug}.index`. Scheda, Modifica ed Elimina stanno nella colonna Azioni, con i nomi `show`, `edit` e `delete`. I due adapter disegnano lo stesso `ActionGroup`: icone Tabler, `btn btn-sm btn-outline-secondary` e, per Elimina, `btn-outline-danger`.

**Ordine delle chiamate:** Scheda, Modifica ed Elimina (se gli URL ci sono), poi `EntityIndex::rowActions()`, poi il metodo protetto `Chikara\Tables\Adapter::rowActions()` sul concreto `DatatablesAdapter` o `StaticAdapter`.

Firma su `EntityIndex` e sulla base `Chikara\Tables\Adapter`: `rowActions(ActionGroup $actions, ?object $row = null): void`. L'adapter chiama sempre entrambi gli hook con due argomenti. Ricostruisce un gruppo nuovo per ogni record e passa quel record in `$row`. Nella probe DataTables (senza record) `$row` è `null`. Negli URL di azione può restare `__ID__`, sostituito al render della riga. Su PHP 8.4 un override che dichiara ancora solo `ActionGroup $actions` non è compatibile con il genitore e termina con errore fatale: negli override dell'app va sempre dichiarato `?object $row = null`, anche se il metodo ignora il record.

`EntityIndex::rowActions()` riceve il gruppo già riempito. `layout()` cambia come si disegna. `add()` accoda, `prepend()` mette in cima, `remove('delete')` toglie Elimina. Il default non tocca il gruppo. Un embed legato allo stesso indice usa lo stesso metodo. L'hook dell'Index non parte senza indice legato.

`Adapter::rowActions()` (protetto, sul `DatatablesAdapter` o `StaticAdapter` concreto) riceve lo stesso gruppo e lo stesso `$row` **dopo** l'Index. Il default dell'adapter non tocca il gruppo. Una tabella scritta a mano che estende `DatatablesAdapter` o `StaticAdapter` può sovrascrivere questo metodo per cambiare le azioni di riga di tutte le liste che usano quell'engine, anche dopo quanto ha fatto l'Index.

`Listing::actions(false)` e `Adapter::useRowActions(false)` nascondono l'intera colonna e non chiamano né l'hook dell'Index né quello dell'adapter.

### Gruppo per riga e posizione colonna

| API | Tipo / default | Effetto |
| --- | --- | --- |
| `EntityIndex::settings()` chiave `actions` | `tail` (default adapter) | `tail`: colonna Azioni in coda. `head`: colonna in testa. Solo se l’adapter concreto elenca `actions` in `availableSettings()`. |
| `settings()` su adapter o Index | `[]` / assente | Override parziale: si scrivono solo le chiavi da cambiare. L’adapter applica prima il proprio `settings()`; l’Index sostituisce le stesse chiavi. |

**Posizione colonna Azioni:** solo da `settings()` risolti (`actions` → `tail` o `head`). Nessun metodo su `Listing`. Screen ed embed con lo stesso adapter e Index usano lo stesso `settings()`. Token vecchi con chiave `actionsAtStart` o `perRowActions` si decifrano comunque; quelle chiavi si ignorano.

**Visibilità della colonna**

| Motore | Quando compare l'intestazione Azioni |
| --- | --- |
| `StaticAdapter` | Solo se almeno una riga del payload corrente ha almeno un'azione visibile dopo permessi. Righe senza azioni hanno cella vuota. |
| `DatatablesAdapter` | Se la lista può avere azioni: probe del gruppo senza record al build colonne (prima delle righe Ajax). L'intestazione non dipende dalla pagina Ajax corrente; righe senza azioni hanno cella vuota. |

La probe DataTables chiama gli hook senza record: un'azione aggiunta solo quando il record è presente può far mancare la colonna anche se altre righe ne avrebbero una.

Le classi sono `Chikara\Actions\Action` e `Chikara\Actions\ActionGroup`. Il gruppo ha una sola lista: non distingue titolo e riga. Chi lo disegna sceglie lo stile. `add()` e `prepend()` accettano più argomenti, e ogni argomento è un'`Action` o un altro `ActionGroup`, nell'ordine passato. `actions()` ritorna la lista com'è memorizzata, prima del controllo permessi. `remove('nome')` cerca quel nome anche nei gruppi annidati; un nome assente non fa nulla. `remove($oggetto)` toglie l'azione o il gruppo restituito da `actions()`. Un nome ripetuto, un'azione già presente, o un gruppo che contiene se stesso sono rifiutati. Zero voci visibili non stampano nulla.

`layout()` parte da `ActionLayout::Gap`: bottoni staccati, con spazio in mezzo. `Group` li unisce in una barra (`btn-group`). `Dropdown` li mette nel menu di un solo bottone, la cui etichetta è `label()` sul gruppo: senza etichetta, e con almeno una voce visibile, il render solleva `InvalidArgumentException`. Un gruppo `Dropdown` messo dentro un `Gap` o un `Group` è un bottone della barra che apre il menu, come Colonne. Un `Group` messo dentro un `Dropdown` è una barra nella voce di menu, e quella voce ha `text-center`. Un gruppo annidato segue lo stesso stile della pagina (intestazione o riga) in cui sta il gruppo esterno.

Sull'`EntityIndex` dell'app:

```php
public function rowActions(ActionGroup $actions, ?object $row = null): void
{
    $actions->layout(ActionLayout::Group);
    $actions->remove('delete');
    $actions->prepend(
        (new Action)->name('copy')->label('Copia')->icon('copy')->url('/copia/__ID__'),
    );
    $actions->add(
        (new ActionGroup)->layout(ActionLayout::Dropdown)->label('Altro')->add(
            (new Action)->name('print')->label('Stampa')->icon('printer')->url('/stampa/__ID__'),
        ),
    );
}
```

Su un adapter custom che estende `DatatablesAdapter` o `StaticAdapter`, lo stesso metodo è `protected` sulla sottoclasse e gira per ultimo:

```php
protected function rowActions(ActionGroup $actions, ?object $row = null): void
{
    $actions->remove('delete');
}
```

Per un'azione che dipende dal record, controlla `$row`; nella probe DataTables `$row` è `null`:

```php
public function rowActions(ActionGroup $actions, ?object $row = null): void
{
    if ($row === null) {
        return;
    }

    $actions->add(
        (new Action)
            ->name('google')
            ->label('Google')
            ->icon('brand-google')
            ->url('https://www.google.com/search?q='.urlencode((string) $row->name))
            ->blank(true),
    );
}
```

`copy` e `print` sono nomi distinti: lo stesso nome, anche dentro un gruppo annidato, è rifiutato.

### Icone

Solo icone Tabler: in pagina `ti ti-{nome}`. Il nome accetta `plus`, `ti-plus` o `ti ti-plus`; il prefisso viene tolto. Stessa regola di `MenuItem::icon()`. `icon('')` non mette l'icona. Un nome con caratteri fuori da lettere, numeri e trattini solleva `InvalidArgumentException`.

### Action

Il costruttore non prende argomenti. Ogni campo si legge senza argomenti e si scrive passandone uno: la scrittura ritorna l'azione. Etichetta e icona possono mancare una alla volta: senza etichetta resta l'icona, senza icona resta il testo. Se al render mancano entrambe, o manca l'URL, si solleva `InvalidArgumentException`.

| Campo | Lettura | Scrittura |
| --- | --- | --- |
| `label()` | testo, parte da `''` | `label('Giacenze')`. `label('')` lascia il bottone senza testo. |
| `icon()` | nome Tabler, parte da `''` | `icon('download')`, validato come sopra. `icon('')` toglie l'icona. |
| `url()` | destinazione, parte da `''` | `url('/stock')`. Vuoto solleva `InvalidArgumentException`. `__ID__` è sostituito con la chiave riga. |
| `method()` | parte da `GET` | `method('DELETE')`. Solo `GET` o `DELETE`. |
| `ability()` | parte da `null` | `ability('create-record')`. `null` mostra l'azione a tutti. Stringa vuota solleva `InvalidArgumentException`. `ability()` senza argomenti non la azzera. |
| `blank()` | parte da `false` | `blank(true)` apre una nuova scheda. |
| `outline()` | parte da `false` | `outline(true)` disegna il bottone di testata come `btn-outline-secondary`. |
| `name()` | parte da `null` | `name('print')`. È la chiave di `remove()`. `null` lascia l'azione senza nome: si toglie solo con l'oggetto di `actions()`. Stringa vuota solleva `InvalidArgumentException`. |

Factory predefinite (etichette da `chikara::chikara`):

| Factory | Nome | Icona | Metodo | Segnaposto URL |
| --- | --- | --- | --- | --- |
| `create($url, $ability)` | `create` | `plus` | GET | nessuno |
| `show($url, $ability)` | `show` | `eye` | GET | `__ID__` sostituito con la chiave riga |
| `edit($url, $ability)` | `edit` | `pencil` | GET | `__ID__` |
| `delete($url, $ability)` | `delete` | `trash` | DELETE | `__ID__` |
| `cancel($url, $ability)` | `cancel` | nessuna | GET | nessuno. In testata usa lo stile outline |
| `save($formId, $choices)` | `save` | nessuna | submit | nessuno. Il bottone punta al form |

DELETE è un form `POST` con `_token`, `_method=DELETE` e `data-chikara-delete`. Sulla tabella statica il form porta anche il campo nascosto `return` con l'URL corrente, così dopo Elimina si torna alla stessa pagina. GET è un link `<a>`. Il confirm in lista usa `data-chikara-confirm` sulla tabella. Con `StaticAdapter`, quando la colonna Azioni è attiva, la vista carica solo `TABLE_SCRIPT` (non `TABLE_STYLE`).

### Pulsanti in intestazione

Un controller aggiunge pulsanti accanto al titolo sovrascrivendo `headerActions()` (ritorna una lista di `Action`). `indexHeading()` li mette nel gruppo insieme a Crea. Stanno accanto a Crea e non lo sostituiscono. L'`index()` generato assegna quel gruppo a `$actions`. `blank(true)` mette `target="_blank"` e `rel="noopener noreferrer"` sul link.

```php
protected function headerActions(): array
{
    return [
        (new Action)
            ->label('Giacenze')
            ->icon('download')
            ->url(route('reports.stock'))
            ->blank(true),
    ];
}
```

| Caso | Colonna Azioni (StaticAdapter) | Colonna Azioni (DatatablesAdapter) | Pulsante in titolo |
| --- | --- | --- | --- |
| `actions(false)` o `useRowActions(false)` | assente | assente | — |
| nessuna riga corrente con azione visibile (static) | assente | — | — |
| probe senza azioni visibili (DataTables) | — | assente | — |
| almeno una riga con azione visibile (static) o probe positiva (DataTables) | presente (celle vuote dove serve) | presente (celle vuote dove serve) | secondo le azioni header |
| nessuna azione di intestazione | — | — | nessun pulsante accanto al titolo |

La colonna Azioni ha `searchable`, `orderable`, `exportable` e `printable` a `false`, classe `chikara-actions`, e non entra in export né in stampa. L'insieme di quella colonna si cambia con `Index::rowActions()` e, dopo, con `Adapter::rowActions()`. I pulsanti accanto al titolo restano `headerActions()` sul controller, più Crea quando l'URL create c'è: `indexHeading()` li raccoglie, e la vista `{slug}.index` stampa `$actions`.

### Tabella scritta a mano

Con `Screen::listing()` valorizzato il server non aggiunge la colonna Azioni. Se la tabella ha `data-chikara-show`, `data-chikara-edit` o `data-chikara-destroy` (dal controller) e nessuna colonna ha già classe `chikara-actions`, il JS aggiunge in coda la colonna con Scheda, Modifica ed Elimina testuali. Con `listing()` a `null` e l'indice legato all'adapter, le azioni arrivano dal server.

### Componenti Blade

`<x-chikara.action>` rende un'azione singola. `<x-chikara.actions>` è il contenitore in fila. Valgono anche fuori dalla tabella.
