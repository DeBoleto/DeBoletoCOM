@include('errors.layout', [
    'code' => '403',
    'tone' => 'warning',
    'title' => 'No tienes acceso a esta página',
    'message' => 'Tu cuenta no tiene permiso para entrar aquí. Si crees que deberías tenerlo, inicia sesión con la cuenta correcta o pide acceso a quien administra tu cuenta.',
    'actions' => [
        ['label' => 'Ir al inicio', 'href' => url('/'), 'primary' => true],
        ['label' => 'Buscar eventos', 'href' => url('/buscar')],
    ],
])
