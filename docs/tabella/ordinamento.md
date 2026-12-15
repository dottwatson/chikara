# Ordinamento

Il clic sull’intestazione riordina la lista. L’ordine è quello della colonna sul database, dal primo all’ultimo o dal ultimo al primo. Il titolo dell’intestazione segue `align()` della colonna, a sinistra se non è indicato, anche quando la colonna è un numero o una data. Con `left` il controllo sta al bordo destro; con `center` o `right` sta accanto al titolo. Il controllo affianca `circle-chevron-up` e `circle-chevron-down`, alla stessa dimensione del titolo. Il verso attivo usa il colore primario; l’altro resta attenuato.

Senza un ordine già ricordato dal browser, la lista parte dalla prima colonna, in senso crescente. `column()` non ha un’opzione per scegliere un’altra colonna di partenza. Alla visita successiva il browser ripropone l’ultimo ordine, finché le colonne della pagina sono le stesse.

## `orderable`

Se la chiave manca, l’intestazione è cliccabile.

`orderable` a `false` toglie il clic. La colonna può restare nella ricerca, se `searchable` è `true`.

La colonna Azioni, quando è presente (entity con almeno un'azione di riga visibile, o tabella manuale con colonna `chikara-actions` o con URL show/edit/destroy), non si ordina, non entra nella ricerca, non si esporta e non si stampa.

## Colonna calcolata

Una colonna che non esiste sul database e non ha `orderLogic` ha `orderable` e `searchable` a `false`. Se resta ordinabile senza `orderLogic`, la lista non riesce a leggere i dati. Il testo del `render` non è una colonna su cui ordinare.

## `orderLogic`

`orderLogic` è la query con cui si ordina una colonna che in cella legge un’altra tabella, o un valore che non è una colonna della tabella principale. La query della lista resta quella del modello, con gli eager load già dichiarati. La Closure parte solo quando l’utente clicca quell’intestazione.

Riceve la query Eloquent e il verso del clic, `asc` o `desc`. Dentro si scrive l’`orderBy` che serve: una subquery, una relazione, un’espressione.

```php
$list->column('stat_estimated_sell_gross_price')->orderLogic(function (Builder $query, string $direction): void {
    $query->orderBy(
        ProductStat::query()
            ->select('stat_estimated_sell_gross_price')
            ->whereColumn('product_stats.product_id', 'products.product_id')
            ->limit(1),
        $direction,
    );
});
```

In una tabella scritta con `columns()` la stessa Closure sta nelle opzioni:

```php
$this->column('author_id', [
    'orderLogic' => function (Builder $query, string $direction): void {
        $query->orderBy(
            Author::query()->select('name')->whereColumn('authors.id', 'articles.author_id')->limit(1),
            $direction,
        );
    },
]);
```

Senza `orderLogic`, il clic ordina la colonna della tabella. Il filtro della colonna continua a lavorare sul suo campo, salvo una `logic` propria nel filtro.

## Testo mostrato

Data localizzata, numero localizzato e HTML del `render` sono solo il disegno della cella. L’ordine segue il valore salvato. Anche Copia, CSV, Excel e stampa di una colonna modificabile usano quel valore, non il testo della cella: vedi [Export](export.md).
