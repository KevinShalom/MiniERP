<?php

return [
    // Datos del emisor que aparecen en el CFDI de ejemplo y en el PDF.
    'emisor' => [
        'rfc' => env('MINIERP_EMISOR_RFC', 'EKU9003173C9'),
        'nombre' => env('MINIERP_EMISOR_NOMBRE', 'ESCUELA KEMPER URGATE'),
        'regimen_fiscal' => env('MINIERP_EMISOR_REGIMEN', '601'),
        'lugar_expedicion' => env('MINIERP_EMISOR_CP', '44100'),
    ],

    'iva' => 0.16,
    'folio_prefix' => 'V-',
];
