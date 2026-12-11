# Editing inline

`editable` aggiunge una matita alla cella. La matita compare quando il puntatore entra nella cella e resta visibile mentre la modifica è aperta. La cella resta in lettura finché non si apre. La matita apre il controllo; premuta di nuovo, salva e lo chiude. Esc chiude senza salvare. Invio salva, tranne che in un testo lungo.

Data e data con ora aprono il calendario Flatpickr (stesse opzioni dei filtri data: `calendarLocale` e `calendarAltFormat`, lingua da `document.documentElement.lang`). L’ora è su 24 ore. Il valore inviato è quello del campo: `aaaa-mm-gg` per la data, `aaaa-mm-ggThh:mm` per data e ora. L’ora usa `input type="time"` e non passa da Flatpickr.

La matita c’è se l’operazione `inline` è nel direttorio (a ogni avvio si registra `PATCH {slug}/inline/{id}`), `OperationGate` consente `inline` (`canInline` sulla `EntityScreen`, permesso `{slug}_entity_inline`) e, per colonne entity, l’attributo è `manageable` nello `scheme()` di `Edit`. Senza una di queste condizioni, la cella è solo lettura o il salvataggio risponde 403/404. La scheda di modifica usa `canEdit` e `canUpdate` e non apre la matita.

```php
$this->column('title', [
    'label' => 'Titolo',
    'editable' => true,
]);

$this->column('status', [
    'label' => 'Stato',
    'editable' => [
        'type' => 'select',
        'options' => [
            'draft' => 'Bozza',
            'published' => 'Pubblicato',
            'archived' => 'Archivio',
        ],
        'permission' => 'edit_status',
    ],
]);
```

## Come si dichiara

### Tabella manuale (`column()` con `editable`)

| Scrittura | Controllo |
| --- | --- |
| `true` | Il tipo segue il cast del model e, se il cast non c’è, la colonna sul database. Per i tipi con editor di default del pacchetto (sotto) la tabella istanzia quella classe e invia al browser un payload `surface`, non HTML generato in JavaScript. |
| `'text'`, `'textarea'`, `'number'`, `'decimal'`, `'email'`, `'date'`, `'datetime'`, `'time'`, `'boolean'`, `'select'` | Quel tipo. I tipi con classe di default usano la classe del pacchetto come con `true`. |
| una sottoclasse di `Chikara\DataTables\InlineEditor` | La classe disegna il controllo e salva il valore. |
| array | `type`, `options`, `permission`, `permissions`. |

`false` lascia la cella in sola lettura.

`select` resta l’unico tipo «leggero» disegnato dalla tabella in JavaScript (tendina con `options`). `relation` e `file` non hanno editor di default nel pacchetto: senza una class-string `InlineEditor` la colonna non diventa modificabile dalla lista.

### Colonne in `Index::scheme()` (`Column::editor()`)

Ogni `Chikara\Entities\Column` nasce con l’editor spento (`false`), anche se deriva da un attributo listable. Su un campo entity la matita compare solo dopo `editor()`, `editor(true)` o `editor(NomeClasse::class)` (eventualmente con una closure), oltre alle condizioni sopra.

Firma:

```php
editor(bool|string|Closure $editor = true, ?Closure $configure = null): self
```

Una `Closure` come unico argomento equivale a `editor(true, quella closure)`.

L’ultima chiamata a `editor()` vince sulla scelta memorizzata e sulla closure insieme, con queste eccezioni:

| Chiamata | Effetto |
| --- | --- |
| `editor(false)` o `editor(false, $closure)` | Editor spento. La closure si scarta, anche una già registrata. Nessuna eccezione. |
| `editor()` o `editor(true)` o `editor(true, $closure)` su colonna **attributo** | Default memorizzato come `null` (classe scelta al momento della risoluzione dal tipo). La closure di **questa** chiamata si conserva e viene eseguita sull’istanza costruita. |
| `editor()` o `editor(true)` o `editor(true, $closure)` su colonna **custom** | `true` non cambia lo stato (resta spento se non c’era una class-string; se c’era una class-string, quella resta). La closure di **questa** chiamata si scarta, senza eccezione e senza log. |
| `editor(Classe::class)` o `editor(Classe::class, $closure)` | La classe deve essere sottoclasse di `Chikara\DataTables\InlineEditor`, altrimenti `InvalidArgumentException`. La closure si conserva. Se la closure è omessa, una closure precedente viene sostituita da nessuna. |
| `editor(true, $closure)` su colonne il cui tipo risolto è **select**, **relation** o **file** | Non c’è istanza `InlineEditor` di default: la closure si scarta, senza eccezione. Per **select** resta l’editor tendina della tabella. |

La closure riceve l’istanza già costruita (`InlineEditor` o sottoclasse). Il valore di ritorno si ignora; la riga non viene passata. La closure parte dopo il costruttore e prima di `render()`, sia quando si costruisce il payload per il browser (`InlineEditorResolver`) sia sull’istanza usata per validazione e salvataggio (`DatatablesAdapter::inlineEditor`). Se nella closure si chiamano `modal()`, `offcanvas()` o `inline()`, markup e payload riflettono quello stato.

Esempi:

```php
$list->column('note')->editor(function (InlineEditor $editor): void {
    $editor->inline();
});

$list->column('body')->editor(TextareaEditor::class, function (TextareaEditor $editor): void {
    $editor->offcanvas('end', '40vw');
});

$list->column('title')->editor(false, function (InlineEditor $editor): void {
    // scartata
});
```

`EntityList` imposta `editor` a `false` se il campo non è `manageable` nello `scheme()` di `Edit`, anche quando la colonna ha chiesto `true` o una class-string. La matita compare solo se `canInline` è vero sulla Screen; senza, la richiesta di salvataggio risponde 403.

Una colonna custom senza classe `InlineEditor` non diventa modificabile: senza class-string la richiesta di salvataggio risponde 404.

| Colonna attributo, quando il tipo non è scritto a mano | Editor di default |
| --- | --- |
| testo breve (`varchar`, stringa corta) | `TextEditor` |
| testo lungo, `json` | `TextareaEditor` |
| interi; colonne `float`, `double`, `real` | `NumberEditor` |
| colonne `decimal`, `numeric` (e cast `decimal`) | `DecimalEditor` |
| attributo con `field('email')` | `EmailEditor` (non ogni stringa) |
| data | `DateEditor` |
| data e ora, timestamp | `DateTimeEditor` |
| ora | `TimeEditor` |
| sì/no | `BooleanEditor` |
| enum | tendina `select` (tabella, non classe) |

Gli editor di default del pacchetto convalidano con le regole di base del tipo (`nullable`, `string`, `numeric`, `email`, date, boolean, ecc.), senza un massimo ricavato dallo schema. Nel payload di superficie `max` è `null`, come per gli altri editor a classe.

`options` vale per la tendina `select` e, se c’è, sostituisce i valori dell’enum. Una tendina senza opzioni non diventa modificabile. Il valore inviato deve essere una delle opzioni.

Si modifica solo una colonna segnata modificabile e presente in `$fillable`. Una colonna calcolata non si salva: la richiesta viene rifiutata.

`permission` e `permissions` nell’array `editable` (solo tabella manuale) sono quelli di [Permessi](permessi.md). L’operazione `inline` / `canInline` della Screen resta necessaria.

## Editor di default del pacchetto

Namespace `Chikara\DataTables\Editors`. Viste in `packages/chikara/resources/views/inline-editor/{tipo}.blade.php`, caricate con `view('chikara::inline-editor.{tipo}')`. L’input ha `data-chikara-editor-input`.

| Classe | Tipo risolto | Controllo |
| --- | --- | --- |
| `TextEditor` | `text` | Testo breve |
| `TextareaEditor` | `textarea` | Testo lungo e json / array |
| `NumberEditor` | `number` | Interi; `float` e `double` restano qui |
| `DecimalEditor` | `decimal` | Decimali, distinto da `number`; `inputmode` decimal, non è un input `number` |
| `EmailEditor` | `email` | Solo se il tipo di campo dell’attributo è `email`; `type=email` |
| `DateEditor` | `date` | `data-chikara-picker=date`, valore `Y-m-d`, Flatpickr |
| `DateTimeEditor` | `datetime` | `data-chikara-picker=datetime`, valore `Y-m-d\TH:i`, ora 24h |
| `TimeEditor` | `time` | `input type=time`, senza Flatpickr |
| `BooleanEditor` | `boolean` | Sì / No |

Senza `inline()`, `offcanvas()` o `modal()` sulla classe (né nella closure), la superficie resta **modale**, che è il default di `Chikara\DataTables\InlineEditor`. Per il controllo nella cella si chiama `inline()` dalla closure o nel costruttore dell’editor.

All’apertura della superficie (modale, offcanvas o inline), lo script della tabella aggancia Flatpickr agli input con `data-chikara-picker` valore `date` o `datetime`. Il time no.

Il browser riceve per questi editor un oggetto con `type` pari a `surface` e i campi `body`, `surface`, `size`, `side`, `width` (oltre a `name`, `label`, `nullable`, `max`, `options` come negli altri editor a classe). Non è più l’HTML costruito in JavaScript per text, textarea, number, decimal, email, date, datetime, time e boolean.

## Superficie: modale, offcanvas, inline

Su ogni `InlineEditor`, inclusi quelli di default, `modal()`, `offcanvas()` e `inline()` sono **public**. L’ultima chiamata tra i tre vince.

| Metodo | Risultato |
| --- | --- |
| `modal(?string $size = null)` | Modale. `size` opzionale: `sm`, `lg`, `xl`. Azzera lato e larghezza offcanvas. |
| `offcanvas(?string $side = null, ?string $width = null)` | Pannello laterale. Lato: `start`, `sx`, `left` a sinistra; `end`, `dx`, `right` a destra (default `end`). `width` è una lunghezza CSS (`px`, `em`, `rem`, `%`, `vw`, `vh`, `vmin`, `vmax`, `ch`, `ex`), non un intero nudo. `null` o stringa vuota lasciano la larghezza non impostata. |
| `inline()` | Il corpo di `render()` resta nella cella. Nessun parametro; azzera misura modale, lato e larghezza. |
| nessuna chiamata | Modale, misura predefinita. |

`surface()` restituisce `modal`, `offcanvas` o `inline`.

Con `inline()`, la cella ha `data-chikara-surface="inline"` e un contenitore `.chikara-inline-control` vuoto finché non si apre. Con `modal()` o `offcanvas()`, la cella ha `data-chikara-surface="1"` e la matita apre la finestra scelta.

L’elemento con `data-chikara-editor-input` riceve il valore salvato prima dell’apertura: dalla chiave raw `{nome}__chikara_raw` sulla riga, se c’è, altrimenti dal campo. Con superficie `inline`, il corpo di `render()` (lo stesso HTML già in `editor.body`) va nel controllo con `innerHTML`; gli script nel body non vengono rieseguiti. Poi la pagina emette tre eventi sulla cella:

| Evento | Quando | `detail` |
| --- | --- | --- |
| `chikara-inline-open` | si apre la modifica | `name`, `label`, `pane`, `input`, `value`; focus sull’input |
| `chikara-inline-sync` | l’utente salva (matita o Invio, tranne Invio in un textarea) | lo script copia lo stato del widget dentro l’input; Chikara legge `input.value`, poi `PATCH` |
| `chikara-inline-close` | si chiude senza salvare (Esc o successo) | si può distruggere il widget; Esc non salva |

In errore di salvataggio con superficie `inline`, il testo va in `.chikara-inline-error` e la cella resta aperta. In successo, la riga si aggiorna e la modifica si chiude.

## Editor proprio

```bash
php artisan chikara:inline-editor nomeMioEditor
```

Il comando crea la classe `app/DataTables/InlineEditor/NomeMioEditor.php` e la view `resources/views/chikara/inline-editor/nome-mio-editor.blade.php`. Se uno dei due file esiste, non scrive nulla. Una classe applicativa come `App\DataTables\InlineEditor\TextareaEditor` non è l’editor di default del pacchetto (`Chikara\DataTables\Editors\TextareaEditor`) e non va rinominata: il comando continua a scrivere sotto `app/DataTables/InlineEditor/`.

Nella colonna (tabella manuale o `->editor(MiaClasse::class)` in `scheme()`):

```php
$this->column('body', [
    'label' => 'Testo',
    'editable' => \App\DataTables\InlineEditor\NomeMioEditor::class,
]);
```

`render()` ritorna l’HTML del controllo. Script e link nella vista, compreso `@vite`, vengono estratti nel payload `assets` e caricati con la lista che usa quell’editor.

`validate()` ritorna le regole del valore. `save()` scrive sul model. Una stringa vuota arriva così com’è: se il campo vuoto deve diventare `null`, lo fa `save()` (gli editor di default del pacchetto convertono spesso il vuoto in `null` nel proprio `save()`).

Salva chiude la finestra e aggiorna la lista. Annulla chiude senza scrivere.

La classe non accetta un `permission` accanto al nome. Per nasconderla a qualcuno si usa `permissions` sulla colonna.