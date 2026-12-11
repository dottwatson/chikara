# Editing inline

`editable` aggiunge una matita alla cella. La matita compare quando il puntatore entra nella cella e resta visibile mentre la modifica è aperta. La cella resta in lettura finché non si apre. La matita apre il controllo; premuta di nuovo, salva e lo chiude. Esc chiude senza salvare. Invio salva, tranne che in un testo lungo.

Data e data con ora aprono il calendario. I nomi dei giorni e dei mesi seguono la lingua dell’utente. L’ora è su 24 ore. Il valore che viene salvato è quello del campo, in forma `aaaa-mm-gg` o `aaaa-mm-ggThh:mm`, non il testo localizzato della cella.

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

| Scrittura | Controllo |
| --- | --- |
| `true` | Il tipo segue il cast del model e, se il cast non c’è, la colonna sul database. |
| `'text'`, `'textarea'`, `'number'`, `'date'`, `'datetime'`, `'time'`, `'select'`, `'boolean'` | Quel controllo. |
| una sottoclasse di `Chikara\DataTables\InlineEditor` | La classe disegna il controllo e salva il valore. |
| array | `type`, `options`, `permission`, `permissions`. |

`false` lascia la cella in sola lettura.

Su una colonna **entity** legata a un campo, `editor` non impostato equivale a `null` e attiva l’editor di default (come `true` in `column()` manuale). Su una colonna `Column::custom`, il default è `false`: nessuna matita finché non si passa una class-string o non si riattiva con `editor()` dopo aver forzato il tipo.

`EntityList` imposta `editor` a `false` se il campo non è `manageable`, anche quando la colonna dichiara un editor. La matita compare solo se `canInline` è vero sulla Screen; senza, la richiesta di salvataggio risponde 403.

Una colonna senza attributo (`Column::custom`) ha una matita solo con una classe `InlineEditor`: senza, la richiesta di salvataggio risponde 404.

| Colonna, quando il tipo non è scritto | Controllo |
| --- | --- |
| testo breve | campo di testo |
| testo lungo, json | area di testo |
| interi, decimali | numero |
| data | data |
| data e ora, timestamp | data e ora |
| ora | ora |
| sì/no | tendina No / Sì |
| enum | tendina con i valori dell’enum |

`options` vale per la tendina e, se c’è, sostituisce i valori dell’enum. Una tendina senza opzioni non diventa modificabile. Il valore inviato deve essere una delle opzioni. Un testo rispetta la lunghezza della colonna, quando il database la dichiara. Un campo che accetta il vuoto può essere svuotato; gli altri no.

Si modifica solo una colonna segnata `editable` e presente in `$fillable`. Una colonna calcolata non si salva: la richiesta viene rifiutata.

`permission` e `permissions` nell’array `editable` (solo tabella manuale) sono quelli di [Permessi](permessi.md). L’operazione `inline` / `canInline` della Screen resta necessaria.

## Editor proprio

```bash
php artisan chikara:inline-editor nomeMioEditor
```

Il comando crea la classe `app/DataTables/InlineEditor/NomeMioEditor.php` e la view `resources/views/chikara/inline-editor/nome-mio-editor.blade.php`. Se uno dei due file esiste, non scrive nulla.

Nella colonna:

```php
$this->column('body', [
    'label' => 'Testo',
    'editable' => \App\DataTables\InlineEditor\NomeMioEditor::class,
]);
```

Nel costruttore, dopo `parent::__construct()`, si sceglie la finestra.

| Metodo | Risultato |
| --- | --- |
| `modal()` | Modale. L’argomento opzionale è `sm`, `lg` o `xl`. |
| `offcanvas()` | Pannello laterale. Il primo argomento opzionale è il lato: `start`, `sx` o `left` a sinistra; `end`, `dx` o `right` a destra. Il secondo è la larghezza in percentuale, da 1 a 100. |
| nessuna chiamata | Modale, misura predefinita. |

L’ultima chiamata vince. Un valore fuori da questi insiemi solleva un errore.

`render()` ritorna l’HTML del controllo. Lo stub rende la view con `name`, `label` e `value`. La view di partenza è una textarea. Ci si mette il widget che serve: il pacchetto non ne sceglie uno. Script e fogli di stile presenti nella vista, compreso `@vite`, vengono caricati con la lista, e solo nelle liste che usano quell’editor.

L’elemento con `data-chikara-editor-input` riceve il valore salvato prima dell’apertura. Poi la pagina emette tre eventi, ascoltabili da uno script della view:

| Evento | Quando | `detail` |
| --- | --- | --- |
| `chikara-inline-open` | la finestra si apre | `name`, `label`, `pane`, `input`, `value` |
| `chikara-inline-sync` | l’utente salva | lo script copia lo stato del widget dentro l’input; Chikara legge `input.value` |
| `chikara-inline-close` | la finestra si chiude | si può distruggere il widget |

Senza uno script, viene salvato il contenuto della textarea.

`validate()` ritorna le regole del valore. `save()` scrive sul model. Una stringa vuota arriva così com’è: se il campo vuoto deve diventare `null`, lo fa `save()`.

Salva chiude la finestra e aggiorna la lista, così la cella mostra il `render` nuovo. Annulla chiude senza scrivere.

La classe non accetta un `permission` accanto al nome. Per nasconderla a qualcuno si usa `permissions` sulla colonna.