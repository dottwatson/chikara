# Render e lingua dei dati

La cella mostra, in quest’ordine:

1. il ritorno di `render`, se c’è
2. la data, l’ora o il numero nella lingua dell’utente, quando la colonna è di quel tipo
3. il valore dell’attributo

Filtro e ordinamento usano la colonna sul database. Il testo disegnato nella cella non diventa la chiave di ordinamento.

## `render`

La closure riceve il model della riga e ritorna il testo della cella, oppure HTML marcato come tale (`HtmlString` o un altro `Htmlable`).

```php
'render' => fn (Article $article) => strtoupper($article->title),
```

Una stringa ritornata è sempre escapata: un tag scritto in una `string` appare come testo. Per un badge si ritorna un `HtmlString`: il markup è quello della closure e Chikara lo mostra così com’è, quindi i dati dell’utente dentro il markup vanno passati da `e()`.

```php
'render' => function (Article $article) {
    return new HtmlString($article->active
        ? '<span class="badge bg-success">Attivo</span>'
        : '<span class="badge bg-danger">Spento</span>');
},
```

Un `render` proprio è il testo definitivo. La lingua dell’utente non lo riscrive. Un `number_format()` dentro la closure resta nel formato scelto lì.

Quando la colonna è anche modificabile, la cella mostra il `render` e la matita modifica il valore salvato. Un badge «Attivo» si modifica come `1` o `0`, non come HTML.

## Date, ore e numeri

Senza `render`, Chikara scrive date, ore e numeri nella lingua dell’utente. La lingua è `users.locale`, poi `chikara.locale` nella configurazione, poi la lingua dell’applicazione. Vanno bene codici brevi: `it`, `fr`, `en`, `de`. `fr` e `fr_FR` formattano i dati allo stesso modo.

Per una data del 15 marzo 2026 e per il numero 1912,50:

| Lingua | Data | Data e ora | Numero |
| --- | --- | --- | --- |
| `it` | 15/03/26 | 15/03/26, 14:05 | 1.912,50 |
| `fr` | 15/03/2026 | 15/03/2026 14:05 | 1 912,50 |
| `en` | 3/15/26 | 3/15/26, 2:05 PM | 1,912.50 |
| `de` | 15.03.26 | 15.03.26, 14:05 | 1.912,50 |

| Colonna | Come si riconosce |
| --- | --- |
| Data | cast `date`, oppure colonna `date` |
| Data e ora | cast `datetime`, oppure colonna `datetime` o `timestamp` |
| Ora | colonna `time` |
| Intero | cast `int` o `integer`, oppure colonna intera |
| Decimale | cast `decimal:N`, oppure colonna `decimal` o `numeric`. Le cifre dopo la virgola sono N |

L’ora in cella è quella salvata, nel fuso dell’applicazione. La formattazione non la sposta.

Restano nel valore originale:

- una colonna con `render`
- la chiave primaria
- un nome che finisce in `_id`
- una colonna autoincrement
- un `tinyint`, compreso il sì/no

In modifica, nel filtro e nell’ordinamento il valore resta quello salvato: `2026-03-15`, `1912.50`.

## Frasi del pannello

Le scritte di bottoni, tabella e login stanno nei file di lingua di Chikara, `it` e `en`. Con `it` o `en` sull’utente escono quelle frasi. Con `fr` o `de` i dati seguono la lingua, e le frasi restano sulla lingua di riserva dell’applicazione finché non si aggiunge il file di quella lingua.
