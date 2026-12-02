@include('errors.layout', [
    'code' => '404',
    'tone' => 'brand',
    'title' => 'No encontramos esta página',
    'message' => 'La dirección puede estar mal escrita o el evento ya no está a la venta. Busca el evento en la cartelera o vuelve al inicio.',
    'actions' => [
        ['label' => 'Ir al inicio', 'href' => url('/'), 'primary' => true],
        ['label' => 'Buscar eventos', 'href' => url('/buscar')],
    ],
])
