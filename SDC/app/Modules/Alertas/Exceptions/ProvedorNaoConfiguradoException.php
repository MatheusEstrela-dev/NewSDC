<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Exceptions;

use App\Modules\Alertas\Enums\CanalAlerta;
use RuntimeException;

/** Canal sem integracao: nada foi enviado a ninguem. */
final class ProvedorNaoConfiguradoException extends RuntimeException
{
    public static function para(CanalAlerta $canal): self
    {
        return new self(sprintf(
            'Disparo por %s indisponivel: a integracao com a API ainda nao foi configurada. Nada foi enviado.',
            $canal->rotulo(),
        ));
    }
}
