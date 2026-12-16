<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support\Checklist;

use App\Modules\Pae\Models\PaeChecklistItem;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeProtocolo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Carrega os itens visiveis no protocolo, com as respostas, para AvaliacaoChecklist. */
final class LeitorChecklist
{
    public static function avaliar(PaeProtocolo $protocolo, ?string $pastaSlug = null): AvaliacaoChecklist
    {
        $pastas = PaeChecklistPasta::query()
            ->when($pastaSlug !== null, static fn ($q) => $q->where('slug', $pastaSlug))
            ->with(['itens' => static fn (HasMany $q) => $q
                ->visiveisNo($protocolo)
                ->with(['respostas' => static fn (HasMany $r) => $r->where('protocolo_id', $protocolo->id)])
                ->orderBy('ordem')])
            ->orderBy('ordem')
            ->get();

        return new AvaliacaoChecklist($pastas->flatMap(
            static fn (PaeChecklistPasta $pasta) => $pasta->itens->map(static fn (PaeChecklistItem $item): array => self::linha($pasta, $item)),
        )->all());
    }

    /** @return array<string, ?string> */
    private static function linha(PaeChecklistPasta $pasta, PaeChecklistItem $item): array
    {
        $resposta = $item->respostas->first();

        return [
            'codigo' => $item->codigo,
            'texto' => $item->texto,
            'pasta' => $pasta->nome,
            'pasta_slug' => $pasta->slug,
            'tipo' => $item->tipo->value,
            'gravidade' => $item->gravidade,
            'artigos' => $item->artigos,
            'desfavoravel' => $item->resposta_desfavoravel,
            'resposta' => $resposta?->resposta?->value,
            'observacao' => $resposta?->observacao,
        ];
    }
}
