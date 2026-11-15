# Export

Sopra la lista ci sono Copia, CSV, Excel, Stampa e Colonne. Se almeno una colonna ha un filtro, dopo Colonne c’è Azzera filtri. Il pdf non c’è.

Questi pulsanti li vede chi può aprire la lista. Non c’è un permesso separato per l’export.

Il file contiene le righe della pagina corrente, non l’intero archivio.

## Quali colonne

| Pulsante | Entra nel risultato |
| --- | --- |
| Copia, CSV, Excel | Le colonne visibili con `exportable` diverso da `false`. |
| Stampa | Le colonne visibili con `printable` diverso da `false`. |
| Colonne | Mostra o nasconde una colonna in pagina. Una colonna nascosta da qui esce anche dal file. |

`exportable` e `printable` sono indipendenti. Una colonna può stare nel CSV ed essere assente dalla stampa.

```php
$this->column('notes', [
    'label' => 'Note',
    'exportable' => false,
    'printable' => false,
]);
```

La colonna Azioni non entra nel file. Una colonna tolta da un permesso non è in pagina, quindi non entra nel file.

Colonne cambia la vista di quell’utente e la ricorda nel browser. Non è un permesso: un altro utente vede di nuovo tutte le colonne che gli spettano.

## Quale valore

| Colonna | Nel file |
| --- | --- |
| Modificabile dalla lista | Il valore salvato. Una data esce come `2026-03-15`, un sì/no come `1` o `0`, non come badge. |
| Con `render`, senza modifica in lista | Il testo del `render`. Se la closure ritorna HTML, nel file c’è l’HTML. |
| Data, ora o numero, senza `render` | La stessa stringa della cella, nella lingua dell’utente. |

Per tenere nel file lo stesso badge della cella, la colonna non va resa modificabile: l’export di una colonna modificabile usa il valore salvato. Per lasciare il badge solo in pagina si mette `exportable` a `false`.
