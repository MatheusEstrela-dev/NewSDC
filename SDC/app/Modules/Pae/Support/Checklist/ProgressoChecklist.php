<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support\Checklist;

use App\Modules\Pae\Enums\TipoItemChecklist;
use App\Modules\Pae\Models\PaeChecklistItem;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeChecklistResposta;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\PaeListagem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/** Andamento do checklist GMG 83: por pasta, na lista lateral, e por protocolo, na listagem. */
final class ProgressoChecklist
{
    /**
     * @return list<array{slug: string, nome: string, titulo: string, total: int, respondidos: int, pendencias: int}>
     */
    public static function doProtocolo(PaeProtocolo $protocolo): array
    {
        return PaeChecklistPasta::query()
            ->withCount([
                'itens as total' => static fn (Builder $itens) => $itens->avaliaveis()->visiveisNo($protocolo),
                'itens as respondidos' => static fn (Builder $itens) => $itens->avaliaveis()
                    ->whereHas('respostas', static fn (Builder $r) => $r->where('protocolo_id', $protocolo->id)->whereNotNull('resposta')),
                'itens as pendencias' => static fn (Builder $itens) => $itens
                    ->whereHas('respostas', static fn (Builder $r) => $r->where('protocolo_id', $protocolo->id)
                        ->whereColumn('pae_checklist_respostas.resposta', 'pae_checklist_itens.resposta_desfavoravel')),
            ])
            ->orderBy('ordem')
            ->get()
            ->map(static fn (PaeChecklistPasta $pasta): array => [
                'slug' => $pasta->slug,
                'nome' => $pasta->nome,
                'titulo' => $pasta->titulo,
                'total' => (int) $pasta->total,
                'respondidos' => (int) $pasta->respondidos,
                'pendencias' => (int) $pasta->pendencias,
            ])
            ->all();
    }

    /** Acrescenta a cada protocolo da pagina o total respondido e as pendencias, numa consulta so. */
    public static function anotarListagem(LengthAwarePaginator $pagina): LengthAwarePaginator
    {
        return PaeListagem::anotar(
            $pagina,
            static fn (array $ids): array => [
                'total' => PaeChecklistItem::query()->avaliaveis()->where('ativo', true)->count(),
                'protocolos' => PaeChecklistResposta::query()
                    ->join('pae_checklist_itens as i', 'i.id', '=', 'pae_checklist_respostas.item_id')
                    ->whereIn('protocolo_id', $ids)
                    ->groupBy('protocolo_id')
                    ->toBase()
                    ->selectRaw('protocolo_id, COUNT(*) FILTER (WHERE i.tipo = ? AND resposta IS NOT NULL) AS respondidos, COUNT(*) FILTER (WHERE resposta = i.resposta_desfavoravel) AS pendencias', [TipoItemChecklist::Resposta->value])
                    ->get()->keyBy('protocolo_id'),
            ],
            static fn (int $id, array $contexto): array => ['checklist' => [
                'total' => $contexto['total'],
                'respondidos' => (int) ($contexto['protocolos']->get($id)?->respondidos ?? 0),
                'pendencias' => (int) ($contexto['protocolos']->get($id)?->pendencias ?? 0),
            ]],
        );
    }
}
