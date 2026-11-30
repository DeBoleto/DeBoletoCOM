<?php

return [

    /*
    | Animación de bienvenida del sitio (home y detalle del evento). Se muestra
    | solo entre estas fechas (hora de México) y, por navegador, una vez cada
    | `cooldown_hours`.
    */
    'intro' => [
        'starts_at' => env('LAUNCH_INTRO_STARTS_AT', '2026-11-30 00:00:00'),
        'ends_at' => env('LAUNCH_INTRO_ENDS_AT', '2026-12-01 23:59:59'),
        'timezone' => 'America/Mexico_City',
        'cooldown_hours' => 3,
        'routes' => ['home', 'event.detail'],
    ],

];
