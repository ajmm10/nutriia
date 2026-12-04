<?php

namespace App\Nutrition\Ai;

use RuntimeException;

/** Falla al pedir el menú a la IA (red, tiempo de espera, llave, servicio). El mensaje se muestra al nutriólogo. */
class AiMenuException extends RuntimeException {}
