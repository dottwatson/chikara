# Filtri

## Tabella scritta a mano

`filter` in `column()` aggiunge un campo sotto l’intestazione della colonna. Senza questa chiave la colonna resta, e la ricerca in alto continua a interrogarla finché `searchable` è `true`.

```php
$this->column('title', [
    'label' => 'Titolo',
    'filter' => [
        'type' => 'text',
        'placeholder' => 'Titolo',
    ],
]);
```

| Chiave | Se manca | Effetto |
| --- | --- | --- |
| `type` | `text` | `text`, `number`, `date` o `list`. Un altro valore non disegna il campo. |
| `placeholder` | vuoto | Testo nell’input di testo, numero e data. L’elenco non lo usa. |
| `options` | nessuna voce | Solo per `list`. Mappa valore → etichetta, oppure una lista di `{value, label}`. |
| `logic` | il confronto predefinito del tipo | Closure che applica il filtro al posto di quello predefinito. |

L’etichetta del filtro è `label` della colonna. Se la colonna è nascosta da un permesso, il filtro non c’è.

## Filtri da Index

In `filters(Filters $filters)` sulla classe `Index` si configura un filtro per colonna listable che ha un tipo filtro (default da `ColumnType` del campo). Si chiama `$filters->filter('nome_campo')`.

| Metodo su `Filter` | Se non si chiama | Effetto |
| --- | --- | --- |
| `type(string)` | tipo da `ColumnType::filterType()` del campo | `text`, `number`, `date`, `select`, `boolean`, `relation`. Valore vuoto solleva `InvalidArgumentException`. |
| `label(string)` | etichetta della colonna | Etichetta sotto l’intestazione. Vuoto solleva `InvalidArgumentException`. |
| `options(array)` | relation: `relation` e `model`; altri tipi: `[]` | Contenitore opzioni aggiuntive. Le voci della tendina stanno nella chiave `options` dentro questo array. La chiave `logic`, se presente, deve essere una `Closure`. |

Esempio tendina:

```php
$filters->filter('status')->type('select')->options([
    'options' => [
        'draft' => 'Bozza',
        'published' => 'Pubblicato',
    ],
]);
```

`logic` personalizzata:

```php
$filters->filter('title')->options([
    'logic' => function ($query, string $type, string $name, string $condition, string|array|null $value): void {
        $query->where($name, 'like', '%'.$value.'%');
    },
]);
```

`EntityList` non cambia il tipo dichiarato; `DatatablesAdapter` in tabella traduce `select` e `boolean` in `list`. `relation` diventa `list` solo se il contenitore ha chiave `options` con un array di voci. Tipo non traducibile: nessun filtro in pagina per quella colonna.

Il placeholder del filtro in tabella, se non è nel contenitore, è l’etichetta della colonna.

## Cosa vede chi usa la lista

Testo, numero e data hanno un menu di confronto e, sotto, i valori.

| Tipo in tabella | Si applica | Voci |
| --- | --- | --- |
| `text` | con Invio nel campo; il menu applica subito | contiene, non contiene, uguale, diverso, inizia con, finisce con, vuoto, non vuoto |
| `number` | con Invio | uguale, diverso, maggiore, maggiore o uguale, minore, minore o uguale, compreso tra, vuoto, non vuoto |
| `date` | alla scelta nel calendario | uguale, diverso, dopo, prima, compreso tra, vuoto, non vuoto |
| `list` | al cambio della selezione | tendina a scelta multipla |

Il confronto di una data è sul giorno, anche quando la colonna ha l’ora. «Compreso tra» di un numero mostra Da e A: compilare un solo estremo lascia l’altro aperto. «Compreso tra» di una data mostra due calendari e parte quando sono scelti entrambi i giorni.

Il calendario usa la lingua dell’utente per i nomi dei mesi e dei giorni e per l’ordine di giorno, mese e anno. Il valore che arriva al filtro è `aaaa-mm-gg`. L’ora, quando il campo la chiede, è su 24 ore.

`list` serve a un sì/no o a un elenco chiuso. Chiusa, la tendina dice «Tutti», oppure quanti valori sono segnati; sotto restano le etichette scelte. Nessuna voce segnata non filtra.

```php
$this->column('status', [
    'label' => 'Stato',
    'filter' => [
        'type' => 'list',
        'options' => [
            'draft' => 'Bozza',
            'published' => 'Pubblicato',
        ],
    ],
]);
```

Una colonna `time` non ha un filtro. Anche lo scaffold non gliene assegna uno.

## Filtro proprio

`logic` sostituisce il confronto predefinito di quella colonna. Il campo in pagina resta quello del `type`. La closure parte quando il filtro ha un valore. Con il campo vuoto, o con la tendina su Tutti, non parte. La ricerca in alto non passa da questa closure: su quella colonna resta «contiene», insieme alle altre colonne ricercabili.

```php
'filter' => [
    'type' => 'text',
    'placeholder' => 'Titolo',
    'logic' => function ($query, string $type, string $name, string $condition, string|array|null $value): void {
        $query->where($name, 'like', '%'.$value.'%');
    },
],
```

Il ritorno si ignora. I vincoli si scrivono sulla query ricevuta.

| Caso | `$condition` | `$value` |
| --- | --- | --- |
| Testo, numero, data | la voce scelta: `contains`, `equal`, `greater`, `empty`, … | stringa. Per `empty` e `notEmpty` è `null` |
| Compreso tra | `between` | array `[from, to]`. L’estremo vuoto è `''` |
| Elenco | `in` | array dei valori segnati |

`$type` è il tipo usato in tabella (`list` per select/boolean da Index o entity).

## Ricerca e memoria

Il campo Cerca, in alto a destra, interroga le colonne `searchable`. È indipendente dai filtri sotto le intestazioni. In `Index` la colonna nasce fuori da quella ricerca: `searchable()` la include e lascia attivo il suo filtro. Parte dopo una breve pausa dalla digitazione.

I filtri di colonna restano quando si torna sulla stessa lista. Azzera filtri li svuota e ridisegna la tabella. Lascia intatti la ricerca in alto e l’ordinamento. Se almeno un filtro è attivo, il bottone mostra il numero in un badge primario: un confronto con un valore, «vuoto» o «non vuoto», un intervallo con almeno un estremo, oppure una tendina con almeno una voce. Senza filtri attivi il numero non compare.

`plugins()` senza `filters` toglie i campi sotto le intestazioni e Azzera filtri. La richiesta `rows` non applica più quei confronti, nemmeno se li porta nel body. Il campo Cerca continua a interrogare le colonne `searchable`. Dettaglio dei plugin in [Colonne](colonne.md).