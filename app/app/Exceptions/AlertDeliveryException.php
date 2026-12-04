<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Indica que el proveedor de correo o SMS no confirmó la aceptación de la alerta.
 */
class AlertDeliveryException extends RuntimeException
{
}
