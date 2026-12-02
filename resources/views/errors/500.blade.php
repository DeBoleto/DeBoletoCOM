@include('errors.layout', [
    'code' => '500',
    'tone' => 'danger',
    'title' => 'No pudimos cargar esta página',
    'message' => 'Algo falló de nuestro lado. Vuelve a intentarlo en unos minutos; si estabas pagando, revisa tus compras en tu perfil antes de pagar otra vez.',
    'actions' => [
        ['label' => 'Reintentar', 'reload' => true, 'primary' => true],
        ['label' => 'Ir al inicio', 'href' => url('/')],
    ],
])
