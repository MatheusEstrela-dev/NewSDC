<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Exceptions;

use RuntimeException;

/**
 * O KML/KMZ nao rendeu area (sem geometria, ZIP invalido, acima do limite).
 * A mensagem vem do KmlExtrator e ja e legivel para o operador.
 */
final class ArquivoDaAreaInvalidoException extends RuntimeException {}
