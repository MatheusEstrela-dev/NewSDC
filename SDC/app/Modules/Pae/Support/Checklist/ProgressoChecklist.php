<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support\Checklist;

use App\Modules\Pae\Enums\RespostaChecklist;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeProtocolo;
use Illuminate\Database\Eloquent\Builder;

/** Andamento do checklist GMG 83 por pasta, para a lista lateral do protocolo. */
final class ProgressoChecklist
{
    /**
     * @return list<array{slug: string, nome: string, titulo: string, total: int, respondidos: int, nao: int}>
     */
    public static function doProtocolo(PaeProtocolo $protocolo): array
    {
        return PaeChecklistPasta::query()
            ->withCount([
                'itens as total' => static fn (Builder $itens) => $itens->avaliaveis()->visiveisNo($protocolo),
                'itens as respondidos' => static fn (Builder $itens) => $itens->avaliaveis()
                    ->whereHas('respostas', static fn (Builder $r) => $r->where('protocolo_id', $protocolo->id)->whereNotNull('resposta')),
                'itens as nao' => static fn (Builder $itens) => $itens->avaliaveis()
                    ->whereHas('respostas', static fn (Builder $r) => $r->where('protocolo_id', $protocolo->id)->where('resposta', RespostaChecklist::Nao)),
            ])
            ->orderBy('ordem')
            ->get()
            ->map(static fn (PaeChecklistPasta $pasta): array => [
                'slug' => $pasta->slug,
                'nome' => $pasta->nome,
                'titulo' => $pasta->titulo,
                'total' => (int) $pasta->total,
                'respondidos' => (int) $pasta->respondidos,
                'nao' => (int) $pasta->nao,
            ])
            ->all();
    }
}
