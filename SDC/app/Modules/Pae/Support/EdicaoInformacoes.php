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
            (bool) $protocolo->arquivado => ProcessoPae::avisoDeHistorico($protocolo)
                ?? 'Protocolo arquivado: as informações básicas estão disponíveis só para consulta.',
            $protocolo->status->isTerminal() => 'Processo encerrado: as informações básicas estão disponíveis só para consulta.',
            default => null,
        };
    }

    /**
     * Os municipios da ZAS e da ZSS fecham na admissao, que se apoia neles. O processo
     * anterior a triagem nao passou por ela e regulariza a lista a qualquer tempo, mesmo
     * encerrado e nas versoes abertas depois (ProcessoPae): sem ela as COMPDECs nao sao
     * comunicadas.
     */
    public static function aceitaMunicipios(PaeProtocolo $protocolo): bool
    {
        return ! $protocolo->arquivado
            && ($protocolo->status->emTriagem() || ProcessoPae::legado($protocolo));
    }
}
