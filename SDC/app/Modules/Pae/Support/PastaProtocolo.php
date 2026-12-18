<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support;

use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\Checklist\ProgressoChecklist;

/**
 * Dados do protocolo que toda tela da pasta (anexos e checklist) recebe,
 * incluindo as versoes do mesmo processo e o andamento do checklist.
 *
 * Versoes compartilham o prefixo dd.mm.aaaa-NNNN de num_protocolo e mudam so o
 * sufixo -VVV (ver PaeProtocoloService::relacionar e CicloProtocolo).
 */
final class PastaProtocolo
{
    private const PADRAO_VERSAO = '/^(\d{2}\.\d{2}\.\d{4}-\d{4})-\d{3}$/';

    /** @return array<string, mixed> */
    public static function props(PaeProtocolo $protocolo): array
    {
        $protocolo->loadMissing('analistaAtual:id,name');

        return [
            'id' => $protocolo->id,
            'num_protocolo' => $protocolo->num_protocolo,
            'status' => $protocolo->status?->value,
            'status_label' => $protocolo->status?->getLabel(),
            'arquivado' => (bool) $protocolo->arquivado,
            'barragem_nome' => $protocolo->barragem_nome,
            'empreendedor_nome' => $protocolo->empreendedor_nome,
            'analista_nome' => $protocolo->analistaAtual?->name,
            'versoes' => self::versoes($protocolo),
            'checklist' => ProgressoChecklist::doProtocolo($protocolo),
        ];
    }

    /**
     * Pasta em que o trabalho parou: na entrada, a triagem; depois, a primeira
     * incompleta; com tudo respondido, a conclusao.
     */
    public static function inicial(PaeProtocolo $protocolo): string
    {
        if ($protocolo->status->ehEntrada()) {
            return PaeChecklistPasta::SLUG_TRIAGEM;
        }

        foreach (ProgressoChecklist::doProtocolo($protocolo) as $pasta) {
            if ($pasta['respondidos'] < $pasta['total']) {
                return $pasta['slug'];
            }
        }

        return PaeChecklistPasta::SLUG_CONSOLIDADA;
    }

    /**
     * `historico`: versao que a devolutiva encerrou e que continua na seguinte (ProcessoPae).
     *
     * @return list<array{id: int, num_protocolo: string, status_label: ?string, arquivado: bool, historico: bool, atual: bool}>
     */
    private static function versoes(PaeProtocolo $protocolo): array
    {
        if (preg_match(self::PADRAO_VERSAO, (string) $protocolo->num_protocolo, $m) !== 1) {
            return [];
        }

        $versoes = PaeProtocolo::query()
            ->where('num_protocolo', 'like', $m[1] . '-%')
            ->orderBy('num_protocolo')
            ->get(['id', 'num_protocolo', 'status', 'arquivado']);
        $continuadas = PaeProtocolo::query()->continuacoes()
            ->whereIn('protocolo_origem_id', $versoes->modelKeys())
            ->pluck('protocolo_origem_id')
            ->flip();

        return $versoes
            ->map(fn (PaeProtocolo $versao): array => [
                'id' => $versao->id,
                'num_protocolo' => $versao->num_protocolo,
                'status_label' => $versao->status?->getLabel(),
                'arquivado' => (bool) $versao->arquivado,
                'historico' => (bool) $versao->arquivado && $continuadas->has($versao->id),
                'atual' => $versao->id === $protocolo->id,
            ])
            ->values()
            ->all();
    }
}
