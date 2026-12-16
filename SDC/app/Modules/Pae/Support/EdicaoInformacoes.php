<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support;

use App\Modules\Pae\Models\PaeProtocolo;

/** Quando as informacoes basicas podem mudar: ate o fim do processo, para corrigir um nome ou contato. */
final class EdicaoInformacoes
{
    public static function bloqueio(PaeProtocolo $protocolo): ?string
    {
        return match (true) {
            (bool) $protocolo->arquivado => 'Protocolo arquivado: as informações básicas estão disponíveis só para consulta.',
            $protocolo->status->isTerminal() => 'Processo encerrado: as informações básicas estão disponíveis só para consulta.',
            default => null,
        };
    }
}
