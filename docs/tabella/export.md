# Export

Sopra la lista, DataTables mostra pulsanti in `topStart`. **Colonne** e **Azzera filtri** (se c’è almeno un filtro di colonna) ci sono sempre. **Copia**, **CSV**, **Excel** e **Stampa** compaiono solo se sulla tabella c’è `data-chikara-export="1"`.

`<x-chikara.table>` inoltra `:export` alla vista DataTables. Senza attributo non si imposta `data-chikara-export`. Con `:export="true"` l’attributo vale `1`.

| Origine lista | Valore di `:export` |
| --- | --- |
| Con `index()` o `entity()` | `true` se `EntityList::exportable()` è vero, altrimenti `false`. |
| Scritta a mano (senza `index()` né `entity()`) | sempre `true`. |

`EntityList` nasce da `fromIndex()` o da `from()`. Con `fromIndex()`, `IndexResource::export()` costruisce la matrice lista (colonne, filtri, `listQuery`) a partire dall’`Index`, senza `Entity::list` / `listFilters` / `listQuery` sulla classe monolitica. `EntityList::exportable()` chiama `allows()` su `crud.export` nella matrice esportata. Con il solo `index()`, `IndexResource` lascia le ability CRUD a `null` e l’export resta aperto come con ability assente. Ability stringa vuota solleva in `crud()->export()`. Un permesso negato toglie solo Copia, CSV, Excel e Stampa: Colonne e Azzera filtri restano.

Nel browser, `chikara.js` legge `element.dataset.chikaraExport === '1'`. Qualsiasi altro valore, o attributo mancante, nasconde i quattro pulsanti di export.

Il file contiene le righe della pagina corrente, non l’intero archivio. Il pdf non c’è.

## Quali colonne

| Pulsante | Entra nel risultato |
| --- | --- |
| Copia, CSV, Excel | Colonne visibili senza classe `chikara-no-export`. |
| Stampa | Colonne visibili senza classe `chikara-no-print`. |
| Colonne | Mostra o nasconde una colonna in pagina. Una colonna nascosta da qui esce anche dal file. |

Su una lista con `index()` o `entity()`, `exportable(false)` sulla colonna in `scheme()` imposta `exportable` false in Yajra; `tableColumns()` aggiunge `chikara-no-export` se manca. La colonna Azioni ha già `exportable` e `printable` false.

`exportable` e `printable` sono indipendenti. Una colonna può stare nel CSV ed essere assente dalla stampa.

```php
$this->column('notes', [
    'label' => 'Note',
    'exportable' => false,
    'printable' => false,
]);
```

Da entity: `$list->column('notes')->exportable(false)`.

Una colonna tolta da un permesso non è in pagina, quindi non entra nel file.

Colonne cambia la vista di quell’utente e la ricorda nel browser. Non è un permesso: un altro utente vede di nuovo tutte le colonne che gli spettano.

## Permesso export

Si dichiara in `crud(Crud $crud)` sul blueprint `Chikara\Entity` con `$crud->export('nome_permesso')` o `$crud->export(null)` per lasciare l’export aperto a chi passa `list`. Senza chiamata, `exportAbility` resta `null` e l’export è consentito come le altre ability `null`. La lista con solo `index()` non passa ancora da quel hook: vale il default `null` di `IndexResource` (export aperto).

Non è lo stesso permesso di `list`: si può aprire la lista e non esportare, se `export` chiede un permesso che l’utente non ha.

## Quale valore

| Colonna | Nel file |
| --- | --- |
| Modificabile dalla lista | Il valore salvato. Una data esce come `2026-03-15`, un sì/no come `1` o `0`, non come badge. |
| Con `render`, senza modifica in lista | Il testo del `render`. Se la closure ritorna HTML, nel file c’è l’HTML. |
| Data, ora o numero, senza `render` | La stessa stringa della cella, nella lingua dell’utente. |

Per tenere nel file lo stesso badge della cella, la colonna non va resa modificabile: l’export di una colonna modificabile usa il valore salvato. Per lasciare il badge solo in pagina si mette `exportable` a `false`.