<?php

return [

    'name' => env('APP_NAME', 'Chikara'),

    'prefix' => 'admin',

    /*
    | Locale del pannello. Null usa la locale dell'applicazione.
    */
    'locale' => null,

    /*
    | Modo di partenza, se il browser non ha ancora una scelta.
    */
    'theme' => 'light',

    /*
    | Skin di partenza, se il browser non ha ancora una scelta.
    | neutral è Bootstrap più la palette del pacchetto. Le altre sono i CSS Bootswatch.
    */
    'skin' => 'neutral',

    'logo' => null,

    'logo_dark' => null,

    /*
    | Barra in alto e colonna a sinistra. Ognuna si accende da sola.
    */
    'topbar' => true,

    'sidebar' => true,

    /*
    | Adapter di lista quando l'entità non indica un motore proprio.
    | Un controller indice può sovrascrivere tableAdapter().
    */
    'table' => Chikara\DataTables\DatatablesAdapter::class,

    /*
    | Canale di log del pacchetto. La retention è il numero di file giornalieri tenuti.
    */
    'log' => [
        'enabled' => true,
        'retention' => 14,
    ],

];
