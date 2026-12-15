<?php

declare(strict_types=1);

namespace App\Modules\Pae\Domain\Guards;

use App\Modules\Pae\Domain\Contracts\GuardaTransicaoPae;
use App\Modules\Pae\Domain\ContextoTransicao;
use App\Modules\Pae\Domain\Exceptions\TransicaoProibidaException;
use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\Checklist\LeitorChecklist;

/**
 * O checklist GMG 83 move o protocolo: sem ele em ordem nao ha analise final,
 * aprovacao, reprovacao nem certificado, venha o pedido da tela, da API ou de
 * uma chamada direta ao servico.
 */
final class ExigeChecklist implements GuardaTransicaoPae
{
    public function check(PaeProtocolo $protocolo, PaeProtocoloStatus $novo, ContextoTransicao $contexto): void
    {
        $atual = $protocolo->status;

        if ($novo === PaeProtocoloStatus::NOTIFICACAO && ! $contexto->ehNotificacaoEmitida()) {
            throw new TransicaoProibidaException('A etapa de notificação começa com a emissão da notificação ao empreendedor.');
        }

        if ($novo === PaeProtocoloStatus::ANALISE && $atual === PaeProtocoloStatus::NOTIFICACAO) {
            if (! $contexto->ehFimDaEspera()) {
                throw new TransicaoProibidaException('A análise começa com a devolutiva do empreendedor.');
            }

            return;
        }

        // Reabrir serve justamente para corrigir o checklist: nao o exige em ordem.
        if ($novo === PaeProtocoloStatus::ANALISE && $atual === PaeProtocoloStatus::APROVADO) {
            if (! $contexto->ehReabertura()) {
                throw new TransicaoProibidaException('A análise aprovada só volta atrás por reabertura justificada da CEDEC.');
            }

            return;
        }

        if (! in_array($novo, [
            PaeProtocoloStatus::ANALISE,
            PaeProtocoloStatus::APROVADO,
            PaeProtocoloStatus::REPROVADO,
            PaeProtocoloStatus::CCPAE,
        ], true)) {
            return;
        }

        $impedimentos = LeitorChecklist::avaliar($protocolo)->impedimentosPara($novo);
        if ($impedimentos !== []) {
            throw new TransicaoProibidaException(implode(' ', array_column($impedimentos, 'mensagem')));
        }
    }
}
