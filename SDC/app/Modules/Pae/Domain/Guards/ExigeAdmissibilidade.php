<?php

declare(strict_types=1);

namespace App\Modules\Pae\Domain\Guards;

use App\Modules\Pae\Domain\Contracts\GuardaTransicaoPae;
use App\Modules\Pae\Domain\ContextoTransicao;
use App\Modules\Pae\Domain\Exceptions\TransicaoProibidaException;
use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\ProcessoPae;

final class ExigeAdmissibilidade implements GuardaTransicaoPae
{
    public function check(PaeProtocolo $protocolo, PaeProtocoloStatus $novo, ContextoTransicao $contexto): void
    {
        if ($novo === PaeProtocoloStatus::REPROVADO_SUMARIAMENTE) {
            if (! $contexto->ehDecisaoAdmissibilidade()
                || $protocolo->decisoesAdmissibilidade()->first()?->tipo !== 'reprovado_sumariamente') {
                throw new TransicaoProibidaException('A reprovação sumária exige decisão de admissibilidade registrada.');
            }

            return;
        }

        if (! in_array($novo, [PaeProtocoloStatus::CRIACAO_SDC, PaeProtocoloStatus::CCPAE], true)) {
            return;
        }

        // A versao aberta pela devolutiva nao passa pela triagem: vale a admissao do processo.
        $triagem = ProcessoPae::raiz($protocolo);
        if (! $triagem->exigeAdmissao()) {
            return;
        }

        $decisao = $triagem->decisoesAdmissibilidade()->first();
        if ($decisao?->tipo !== 'admitido') {
            throw new TransicaoProibidaException('Registre a admissão antes de avançar o PAE.');
        }

        if ($triagem->admissibilidade_triagem_versao !== $decisao->triagem_versao) {
            throw new TransicaoProibidaException('A triagem foi alterada após a admissão; registre nova decisão.');
        }
    }
}
