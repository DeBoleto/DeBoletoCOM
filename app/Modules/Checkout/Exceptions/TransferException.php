<?php

namespace App\Modules\Checkout\Exceptions;

use RuntimeException;

/**
 * Un traspaso de boletos no se puede iniciar, cancelar o aceptar; el mensaje
 * se le muestra al cliente.
 */
class TransferException extends RuntimeException {}
