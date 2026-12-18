<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Retención de asientos
    |--------------------------------------------------------------------------
    |
    | Minutos que un asiento elegido en el mapa queda apartado para la sesión
    | antes de liberarse. El mismo tiempo se muestra como cuenta regresiva.
    |
    */

    'hold_minutes' => 7,

    // Conexión de Redis donde viven los apartados. Es la única copia: debe
    // tener persistencia (AOF) y no expulsar llaves (noeviction).
    'holds_redis_connection' => env('SEAT_HOLDS_REDIS_CONNECTION', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Fila virtual
    |--------------------------------------------------------------------------
    |
    | Con la fila encendida para un evento, elegir asientos requiere un pase.
    | Cada 10 segundos `virtual-queue:release` deja pasar a la siguiente
    | parte de la fila según las personas por minuto del evento. El pase dura
    | `access_minutes` desde que se entrega; quien deja de consultar la sala de
    | espera por `abandon_seconds` sale de la fila. El pago no pasa por la fila.
    |
    */

    'virtual_queue' => [
        'redis_connection' => env('VIRTUAL_QUEUE_REDIS_CONNECTION', 'default'),
        'default_rate' => (int) env('VIRTUAL_QUEUE_RATE', 30),
        'access_minutes' => (int) env('VIRTUAL_QUEUE_ACCESS_MINUTES', 15),
        'abandon_seconds' => (int) env('VIRTUAL_QUEUE_ABANDON_SECONDS', 180),
        'poll_seconds' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Límites de la compra
    |--------------------------------------------------------------------------
    */

    'max_tickets' => 10,

    // Clientes de prueba (pk_usuario separados por coma): sus compras con
    // tarjeta se cobran en OpenPay por el monto fijo; la compra guarda los
    // totales reales.
    // Traspaso de boletos digitales: el enlace vence a estas horas o al iniciar la
    // función, lo que pase primero.
    'transfer' => [
        'hours' => (int) env('CHECKOUT_TRANSFER_HOURS', 72),
        // Envío del enlace por WhatsApp; apagado: solo por correo.
        'whatsapp' => (bool) env('CHECKOUT_TRANSFER_WHATSAPP', false),
    ],

    'test_charge' => [
        'users' => env('CHECKOUT_TEST_CHARGE_USERS', ''),
        'amount' => env('CHECKOUT_TEST_CHARGE_AMOUNT', 1),
        // En Stripe el mínimo es 10 MXN: un monto menor se cobra como 10.
        'stripe_amount' => env('CHECKOUT_TEST_CHARGE_STRIPE_AMOUNT', 10),
    ],

    // Eventos con un máximo propio de boletos por compra.
    'max_tickets_events' => [
        1204 => 3,
        821 => 1,
    ],

    // Eventos en los que cada cliente solo puede comprar una vez.
    'single_purchase_events' => [1086],

    /*
    |--------------------------------------------------------------------------
    | Cargos adicionales
    |--------------------------------------------------------------------------
    */

    // Cargo fijo por envío digital de cada compra (eventos_compras.total_envio).
    'delivery_fee' => 15,

    // Ticket Defender: porcentaje sobre (precio + cargo por servicio) de cada boleto pagado.
    'defender_rate' => 0.08,

    // Meses sin intereses: tasa de la pasarela por plazo y cargo fijo por operación.
    'installments' => [
        'min_total' => 300,
        'fixed_fee' => 3,
        'plans' => [
            3 => 9,
            6 => 12,
        ],
    ],

    // Pago por transferencia SPEI disponible en el checkout web.
    'transfer_enabled' => (bool) env('CHECKOUT_TRANSFER_ENABLED', false),

    // Después de estos intentos con tarjeta rechazados por OpenPay se ofrece
    // pagar con Stripe Checkout (requiere STRIPE_SECRET). 0 lo desactiva.
    'stripe_after_failures' => (int) env('CHECKOUT_STRIPE_AFTER_FAILURES', 2),

    // Minutos que se recuerdan los intentos fallidos de un cliente en un evento.
    'stripe_failure_minutes' => 120,

    // Minutos que vive la página de pago de Stripe (mínimo 30); al vencer se
    // liberan los boletos.
    'stripe_session_minutes' => 30,

    // Envío por correo del enlace a los boletos de una compra web pagada.
    'purchase_email' => (bool) env('CHECKOUT_PURCHASE_EMAIL', false),

    // Horas que tiene el cliente para pagar una transferencia SPEI.
    'transfer_hours' => 6,

    // Compras con tarjeta esperando pago (estatus 5): la tarea programada las
    // revisa en OpenPay al cumplir estas horas y solo cierra las que ya se
    // cobraron; las demás se quedan como están (no se liberan).
    'card_review_hours' => (int) env('CHECKOUT_CARD_REVIEW_HOURS', 4),

    // Solo entran a esa revisión las compras creadas desde esta fecha.
    'card_review_since' => env('CHECKOUT_CARD_REVIEW_SINCE', '2026-12-01 00:00:00'),

    /*
    |--------------------------------------------------------------------------
    | Reglas por evento heredadas de deboletox
    |--------------------------------------------------------------------------
    */

    'specials' => [
        // Por defecto el tipo de boleto especial solo se ofrece en cada segundo boleto.
        'every_ticket_events' => [1058, 1064, 1065, 1100, 1111, 1113, 1116],
        // Eventos que no ofrecen tipos de boleto especiales en línea.
        'disabled_events' => [1133],
    ],

    // Nombre del producto adicional que se ofrece con el cupo de "estacionamiento".
    'parking_labels' => [
        848 => 'Meet & Greet',
    ],

    'parking_label' => 'Estacionamiento',

    // Páginas legales que se enlazan en el paso de pago.
    'terms_url' => env('CHECKOUT_TERMS_URL'),
    'privacy_url' => env('CHECKOUT_PRIVACY_URL'),

    /*
    |--------------------------------------------------------------------------
    | Cuentas de clientes
    |--------------------------------------------------------------------------
    */

    'customer_type' => 5,

    // Dominios de correo aceptados al registrarse con contraseña.
    'allowed_email_domains' => [
        'gmail.com', 'hotmail.com', 'outlook.com', 'outlook.es', 'icloud.com',
        'live.com.mx', 'live.com', 'yahoo.com', 'yahoo.com.mx', 'pemex.com',
    ],

    /*
    |--------------------------------------------------------------------------
    | Liga MX: aviso de compra para eventos de la categoría deportiva
    |--------------------------------------------------------------------------
    */

    // Categorías que no reciben sus boletos por WhatsApp (salvo eventos de
    // bonos), igual que en deboletox: 1 = Olmecas.
    'whatsapp_skip_categories' => [1],

    'ligamx' => [
        'category' => 1,
        'home_team' => 'Olmecas',
        'stadium' => 'Estadio Centenario 27 de Febrero',
        'state' => 'TABASCO',
        'city' => 'Villahermosa',
    ],

];
