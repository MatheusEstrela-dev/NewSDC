<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Services\Provedores;

use App\Modules\Alertas\Contracts\ProvedorDeDisparo;
use App\Modules\Alertas\DTOs\ResultadoDisparoDTO;
use App\Modules\Alertas\Enums\CanalAlerta;
use App\Modules\Alertas\Exceptions\ProvedorNaoConfiguradoException;
use App\Modules\Alertas\Models\Alerta;

/**
 * Provedor padrao de todo canal ate a API chegar. Lanca, e nao devolve
 * aceito=false: recusa de negocio seria gravada como tentativa de envio, e
 * aqui nao houve tentativa nenhuma.
 */
final class ProvedorNaoConfigurado implements ProvedorDeDisparo
{
    public function __construct(
        private readonly CanalAlerta $canal,
    ) {}

    public function disponivel(): bool
    {
        return false;
    }

    public function disparar(Alerta $alerta): ResultadoDisparoDTO
    {
        throw ProvedorNaoConfiguradoException::para($this->canal);
    }

    public function cancelar(Alerta $alerta, string $protocoloExterno): ResultadoDisparoDTO
    {
        throw ProvedorNaoConfiguradoException::para($this->canal);
    }
}
