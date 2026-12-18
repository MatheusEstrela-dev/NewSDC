<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support;

use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Models\PaeProtocolo;

/**
 * Quando os arquivos do protocolo podem mudar. Enviar vale ate o fim do
 * processo (o empreendedor responde durante a notificacao, e a DCO e anual);
 * remover, so antes da aprovacao, porque depois o arquivo e prova da decisao.
 */
final class EdicaoAnexos
{
    private const DEPOIS_DA_DECISAO = [
        PaeProtocoloStatus::APROVADO,
        PaeProtocoloStatus::CCPAE,
        PaeProtocoloStatus::ATIVO_3_ANOS,
        PaeProtocoloStatus::SUSPENSO,
    ];

    public static function bloqueioEnvio(PaeProtocolo $protocolo): ?string
    {
        return match (true) {
            // Na versao anterior do processo os anexos sao o historico do ciclo; o envio novo vai para a vigente.
            (bool) $protocolo->arquivado => ProcessoPae::avisoDeHistorico($protocolo)
                ?? 'Protocolo arquivado: os anexos estão disponíveis só para consulta.',
            $protocolo->status->isTerminal() => 'Processo encerrado: os anexos estão disponíveis só para consulta.',
            default => null,
        };
    }

    public static function bloqueioRemocao(PaeProtocolo $protocolo): ?string
    {
        return self::bloqueioEnvio($protocolo)
            ?? (in_array($protocolo->status, self::DEPOIS_DA_DECISAO, true)
                ? 'Protocolo já aprovado: os anexos são prova da decisão e não podem ser removidos.'
                : null);
    }
}
