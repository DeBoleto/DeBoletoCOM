<?php

return [

    // Catálogo de bancos de reembolso_compra.banco (mismos valores que deboletox).
    'banks' => [
        1 => 'BBVA',
        2 => 'HSBC',
        3 => 'Scotiabank',
        4 => 'Santander',
        5 => 'Banamex',
        6 => 'Otro',
    ],

    'other_bank' => 6,

    // Disco privado donde se guardan la identificación, los boletos y el comprobante.
    'disk' => env('REFUNDS_DISK', 'local'),

    'directory' => 'reembolsos',

    'max_upload_kb' => 10240,

    // Los archivos que subió deboletox ("uploads/…") viven en su servidor; con esta
    // URL el panel enlaza a ellos (deboletox los sirve en /reembolsos/doc/{archivo}).
    'legacy_files_url' => env('REFUNDS_LEGACY_FILES_URL'),

    'business_days' => 10,

];
