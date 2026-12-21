<?php

return [
    // Datos del emisor que aparecen en el CFDI de ejemplo y en el PDF.
    'emisor' => [
        'rfc' => env('MINIERP_EMISOR_RFC', 'EKU9003173C9'),
        'nombre' => env('MINIERP_EMISOR_NOMBRE', 'ESCUELA KEMPER URGATE'),
        'regimen_fiscal' => env('MINIERP_EMISOR_REGIMEN', '601'),
        'lugar_expedicion' => env('MINIERP_EMISOR_CP', '44100'),
    ],

    // Certificado de sello digital. Por defecto, el CSD de pruebas que publica el SAT.
    'csd' => [
        'cer' => env('MINIERP_CSD_CER', resource_path('sat/csd-pruebas/EKU9003173C9.cer')),
        'key' => env('MINIERP_CSD_KEY', resource_path('sat/csd-pruebas/EKU9003173C9.key')),
        'password' => env('MINIERP_CSD_PASSWORD', '12345678a'),
    ],

    'registration' => (bool) env('MINIERP_REGISTRATION', false),

    'iva' => 0.16,

    // Descuento máximo por partida (en %) para quien no tiene el permiso precios.gestionar.
    'max_discount' => (float) env('MINIERP_MAX_DESCUENTO', 10),
    'folio_prefix' => 'V-',
];
