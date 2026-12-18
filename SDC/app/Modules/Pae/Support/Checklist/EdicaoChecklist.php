<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support\Checklist;

use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\ProcessoPae;

/**
 * Quando cada pasta do checklist pode ser preenchida. Na entrada so a triagem
 * (Anexo J); as demais, quando o protocolo esta com o analista da CEDEC.
 */
final class EdicaoChecklist
{
    /** Motivo pelo qual a pasta esta so para consulta; null quando pode editar. */
    public static function bloqueio(PaeProtocolo $protocolo, PaeChecklistPasta $pasta): ?string
    {
        if ($protocolo->arquivado) {
            return ProcessoPae::avisoDeHistorico($protocolo) ?? 'Protocolo arquivado: o checklist está disponível só para consulta.';
        }

        return match ($protocolo->status) {
            PaeProtocoloStatus::NOVO,
            PaeProtocoloStatus::ENTRADA_PROCESSO,
            PaeProtocoloStatus::CRIACAO_SDC => $pasta->ehTriagem()
                ? null
                : 'Esta pasta abre depois que a CEDEC admitir o protocolo e atribuir o analista. Antes disso, preencha as Informações básicas e o Anexo J.',
            PaeProtocoloStatus::GERENCIAMENTO,
            PaeProtocoloStatus::ANALISE,
            PaeProtocoloStatus::ESPERAR_TRATATIVA,
            PaeProtocoloStatus::DILACAO => $protocolo->analista_atual_id === null
                ? 'Atribua o protocolo a um analista para preencher o checklist.'
                : null,
            PaeProtocoloStatus::NOTIFICACAO => 'Aguardando a devolutiva do empreendedor: o checklist reabre na etapa de análise.',
            default => 'Análise encerrada: o checklist está disponível só para consulta.',
        };
    }
}
