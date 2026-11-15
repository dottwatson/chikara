# Colonne

Una lista è una classe che estende `Chikara\DataTables\ResourceTable`. Si implementano `columns()` e `query()`. Il controller della risorsa indica la classe in `$dataTable`.

```php
use Chikara\DataTables\ResourceTable;
use Illuminate\Database\Eloquent\Builder;

class ArticleDataTable extends ResourceTable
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

`columns()` può essere eseguito più volte durante la stessa richiesta. Va scritto in modo da poter ripartire da zero: niente contatori, niente append su proprietà della classe.

`query()` è la query della lista. Scheda, form e cancellazione usano la `query()` del controller, che è un altro metodo. Un vincolo che deve valere in entrambi i posti si scrive in entrambi, oppure si mette uno scope globale sul modello.

Una stringa al posto delle opzioni è l’etichetta: `$this->column('title', 'Titolo')` equivale a `['label' => 'Titolo']`.

## Opzioni

| Chiave | Se manca | Effetto |
| --- | --- | --- |
| `label` | il titolo è il nome della colonna | Intestazione, e etichetta del filtro. |
| `data` | uguale al nome | Attributo da cui arriva il valore. Si cambia quando il dato mostrato sta sotto un altro nome. |
| `searchable` | `true` | La colonna entra nella ricerca in alto. `false` la esclude. |
| `orderable` | `true` | L’intestazione si può cliccare per ordinare. Vedi [Ordinamento](ordinamento.md). |
| `exportable` | `true` | `false` tiene la colonna fuori da Copia, CSV ed Excel. Vedi [Export](export.md). |
| `printable` | `true` | `false` tiene la colonna fuori dalla stampa. |
| `width` | la larghezza è libera | Larghezza della colonna, per esempio `12rem`. |
| `addClass` | nessuna classe | Classe aggiunta alle celle di quella colonna. |
| `responsivePriority` | assente | Valore accettato e inoltrato. Chikara non include il layout responsive: il numero non cambia la pagina. |
| `permissions` | la colonna si vede | Chi può vedere la colonna. Vedi [Permessi](permessi.md). |
| `permission` | — | Si somma a `permissions`. |
| `render` | il valore, formattato se è una data o un numero | Testo o HTML della cella. Vedi [Render](render.md). |
| `filter` | nessun campo sotto l’intestazione | Filtro di quella colonna. Vedi [Filtri](filtri.md). |
| `editable` | la cella è solo lettura | Modifica dalla lista. Vedi [Editing inline](editing.md). |

Una colonna nascosta da un permesso non compare in intestazione, non ha filtro e il suo valore non viene inviato al browser.

## Relazione

Il nome della colonna resta la chiave esterna. Il `render` mostra il testo della relazione. In `query()` la relazione si precarica, così la lista non fa una lettura per riga.

```php
$this->column('author_id', [
    'label' => 'Autore',
    'render' => fn (Article $article) => $article->author?->name ?? '',
]);
```

```php
public function query(): Builder
{
    return Article::query()->with('author');
}
```

Il clic sull’intestazione ordina per `author_id`. Per ordinare per nome si segue [Ordinamento](ordinamento.md). Una colonna il cui nome finisce in `_id` resta un identificativo: non viene scritta come numero con i separatori delle migliaia.

## Colonna calcolata

Una colonna che non esiste sul database si dichiara con `searchable` e `orderable` a `false`, e un `render`. Se uno dei due resta attivo, la lista non riesce a leggere i dati.

```php
$this->column('total', [
    'label' => 'Totale',
    'searchable' => false,
    'orderable' => false,
    'render' => fn (Article $article) => number_format((float) $article->price * (int) $article->quantity, 2, ',', ''),
]);
```

Il totale vive solo nella cella. Non si modifica dalla lista, e la lingua dell’utente non lo riformatta: il formato è quello scritto nel `render`.
