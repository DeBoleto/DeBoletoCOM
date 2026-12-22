<?php

return [

    'purchases_limit' => (int) env('PROFILE_PURCHASES_LIMIT', 30),

    'scan_poll_seconds' => (int) env('PROFILE_SCAN_POLL_SECONDS', 35),

    // El cliente puede cambiar los datos de los participantes de su compra de carrera hasta el
    // día que cae estos días antes de la entrega de kits (eventos_kits.entrega_fecha), inclusive.
    'participants_edit_days_before_kit' => (int) env('PROFILE_PARTICIPANTS_EDIT_DAYS', 2),

    // Logos de patrocinadores al pie del boleto digital. `events` reemplaza la
    // lista para un evento: [pk_evento => [[...], ...]]; una lista vacía los oculta.
    'sponsors' => [
        'default' => [
            ['name' => 'Flor de Tabasco', 'image' => '/images/patrocinadores/flor-de-tabasco.png', 'url' => 'https://flordetabasco.com/'],
        ],
        'events' => [],
        'hide_on_races' => true,
    ],

    // Catálogos de las columnas fijas de evento_boleto_carrera (registro de
    // deboletox: guarda la posición, empezando en 1). Los registros de la compra
    // web v2 muestran sus respuestas del cuestionario en su lugar.
    'race' => [
        'sizes' => ['Chica', 'Mediana', 'Grande', 'Extra Grande'],
        'blood_types' => ['A', 'B', 'AB', 'O+', 'O-'],
        'genders' => ['Masculino', 'Femenino', 'Omitido'],
        // Tallas propias de un evento; un texto fijo reemplaza la talla registrada.
        'event_sizes' => [
            723 => ['XS', 'S', 'M', 'L', 'XL'],
            1157 => 'Unisex',
        ],
    ],

];
