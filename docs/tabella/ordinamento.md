# Ordinamento

Il clic sull’intestazione riordina la lista. L’ordine è quello della colonna sul database, dal primo all’ultimo o dal ultimo al primo.

Senza un ordine già ricordato dal browser, la lista parte dalla prima colonna, in senso crescente. `column()` non ha un’opzione per scegliere un’altra colonna di partenza. Alla visita successiva il browser ripropone l’ultimo ordine, finché le colonne della pagina sono le stesse.

## `orderable`

Se la chiave manca, l’intestazione è cliccabile.

`orderable` a `false` toglie il clic. La colonna può restare nella ricerca, se `searchable` è `true`.

La colonna Azioni, quando `rowActions()` non è vuoto (entity con azioni di riga, o tabella manuale con colonna `chikara-actions` o con URL show/edit/destroy), non si ordina, non entra nella ricerca, non si esporta e non si stampa.

## Colonna calcolata

Una colonna che non esiste sul database ha `orderable` e `searchable` a `false`. Se resta ordinabile, la lista non riesce a leggere i dati. Il testo del `render` non è una colonna su cui ordinare.

## Relazione

Una colonna `author_id` che mostra il nome dell’autore si ordina per `author_id`. Per ordinare sul nome si sovrascrive `dataTable()` e si indica l’espressione.

```php
use Yajra\DataTables\EloquentDataTable;

public function dataTable(Builder $query): EloquentDataTable
{
    return parent::dataTable($query)->orderColumn('author_id', function ($query, string $direction): void {
        $query->orderBy(
            Author::query()->select('name')->whereColumn('authors.id', 'articles.author_id'),
            $direction,
        );
    });
}
```

`$direction` è il verso scelto dall’utente. Il filtro della colonna continua a lavorare su `author_id`, salvo una `logic` propria nel filtro.

## Testo mostrato

Data localizzata, numero localizzato e HTML del `render` sono solo il disegno della cella. L’ordine segue il valore salvato. Anche Copia, CSV, Excel e stampa di una colonna modificabile usano quel valore, non il testo della cella: vedi [Export](export.md).
