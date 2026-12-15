# Export

Sopra la lista, DataTables mostra pulsanti in `topStart`. **Colonne** c’è finché il plugin `columns` è acceso. **Azzera filtri** c’è se c’è almeno un filtro di colonna, quindi sparisce insieme al plugin `filters`. **Copia**, **CSV**, **Excel** e **Stampa** compaiono solo se sulla tabella c’è `data-chikara-export="1"`.

`<x-chikara.table>` inoltra `:export` alla vista DataTables. Senza attributo non si imposta `data-chikara-export`. Con `:export="true"` l’attributo vale `1`.

| Origine lista | Valore di `:export` |
| --- | --- |
| Lista da `EntityIndex` | `DatatablesAdapter::exports()`. Il plugin `export` parte acceso. Se `plugins()` lo omette, i quattro pulsanti spariscono per tutti. Se resta acceso, vale `EntityIndex::canExport($user)` (default `true`): sovrascriverlo sull’`Index` spegne i pulsanti a utenti selezionati. |
| Tabella scritta a mano su `DatatablesAdapter` (senza Index) | `exports()` resta `true` finché `plugins()` sull’adapter non omette `export`. |

`EntityList` nasce da `EntityList::fromIndex(EntityIndex, AbilityChecker)`: l’adapter legato chiama `scheme` e `order` con `Listing`, `filters` con `Filters` e `query` sull’indice, poi espone colonne e filtri.

Nel browser, `chikara.js` legge `element.dataset.chikaraExport === '1'`. Qualsiasi altro valore, o attributo mancante, nasconde i quattro pulsanti di export.

**Autorizzazione dati.** L’export lavora sullo stesso JSON della pagina corrente (`rows`), lato client. Chi non passa `canList` non raggiunge lista né endpoint `rows`. Chi passa `canList` ha già i dati: nascondere i pulsanti con `canExport() === false` non impedisce di copiare celle o intercettare il JSON. Non esiste un permesso export oltre a `list` / `canExport` UI.

Il file contiene le righe della pagina corrente, non l’intero archivio. Il pdf non c’è.

## Quali colonne

| Pulsante | Entra nel risultato |
| --- | --- |
| Copia, CSV, Excel | Colonne visibili senza classe `chikara-no-export`. |
| Stampa | Colonne visibili senza classe `chikara-no-print`. |
| Colonne | Mostra o nasconde una colonna in pagina. Una colonna nascosta da qui esce anche dal file. |

Su una lista da `EntityIndex`, `exportable(false)` sulla colonna in `scheme()` imposta `exportable` false in Yajra; `tableColumns()` aggiunge `chikara-no-export` se manca. La colonna Azioni ha già `exportable` e `printable` false.

`exportable` e `printable` sono indipendenti. Una colonna può stare nel CSV ed essere assente dalla stampa.

```php
$this->column('notes', [
    'label' => 'Note',
    'exportable' => false,
    'printable' => false,
]);
```

Da entity: `$list->column('notes')->exportable(false)`.

Una colonna tolta da `see()` o da permessi manuali non è in pagina, quindi non entra nel file.

Colonne cambia la vista di quell’utente e la ricorda nel browser. Non è un permesso: un altro utente vede di nuovo tutte le colonne che gli spettano.

## Quale valore

| Colonna | Nel file |
| --- | --- |
| Modificabile dalla lista | Il valore salvato. Una data esce come `2026-03-15`, un sì/no come `1` o `0`, non come badge. |
| Con `render`, senza modifica in lista | Il testo del `render`. Se la closure ritorna un `HtmlString`, nel file c’è l’HTML. |
| Data, ora o numero, senza `render` | La stessa stringa della cella, nella lingua dell’utente. |

Per tenere nel file lo stesso badge della cella, la colonna non va resa modificabile: l’export di una colonna modificabile usa il valore salvato. Per lasciare il badge solo in pagina si mette `exportable` a `false`.