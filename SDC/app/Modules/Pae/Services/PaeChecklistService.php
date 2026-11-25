<?php

declare(strict_types=1);

namespace App\Modules\Pae\Services;

use App\Models\User;
use App\Modules\Pae\Enums\RespostaChecklist;
use App\Modules\Pae\Models\PaeChecklistItem;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeChecklistResposta;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\TimelinePae;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Checklist de analise GMG 83 por pasta da lista do protocolo.
 * Respostas sao mutaveis (uma linha por item); o historico fica na timeline.
 */
final class PaeChecklistService
{
    /** @return array<string, mixed> */
    public function pasta(PaeProtocolo $protocolo, PaeChecklistPasta $pasta): array
    {
        $grupos = $pasta->itens()
            ->visiveisNo($protocolo)
            ->with(['respostas' => static fn (HasMany $q) => $q->where('protocolo_id', $protocolo->id)->with('atualizador:id,name')])
            ->orderBy('ordem')
            ->get()
            ->groupBy('grupo')
            ->map(fn (Collection $itens, string $titulo): array => [
                'titulo' => $titulo,
                'itens' => $itens->map($this->paraTela(...))->values()->all(),
            ])
            ->values()
            ->all();

        return [
            'slug' => $pasta->slug,
            'nome' => $pasta->nome,
            'titulo' => $pasta->titulo,
            'grupos' => $grupos,
            'pendencias' => $pasta->consolidaPendencias() ? $this->pendencias($protocolo) : null,
        ];
    }

    /**
     * @param  list<array{codigo: string, resposta?: ?string, observacao?: ?string}>  $respostas
     */
    public function salvar(PaeProtocolo $protocolo, PaeChecklistPasta $pasta, array $respostas, User $user): void
    {
        $itens = $pasta->itens()
            ->visiveisNo($protocolo)
            ->whereIn('codigo', array_column($respostas, 'codigo'))
            ->get()
            ->keyBy('codigo');
        $this->validar($itens, $respostas);

        DB::transaction(static function () use ($protocolo, $pasta, $itens, $respostas, $user): void {
            $locked = PaeProtocolo::query()->whereKey($protocolo->id)->lockForUpdate()->firstOrFail();
            if ($locked->arquivado) {
                throw ValidationException::withMessages(['protocolo' => 'Protocolo arquivado: o checklist está disponível só para consulta.']);
            }

            $preenchidas = [];
            $vazias = [];
            foreach ($respostas as $resposta) {
                $itemId = $itens->get($resposta['codigo'])->id;
                $valor = $resposta['resposta'] ?? null;
                $observacao = trim((string) ($resposta['observacao'] ?? ''));

                if ($valor === null && $observacao === '') {
                    $vazias[] = $itemId;
                    continue;
                }

                $preenchidas[] = [
                    'protocolo_id' => $locked->id,
                    'item_id' => $itemId,
                    'resposta' => $valor,
                    'observacao' => $observacao === '' ? null : $observacao,
                    'updated_by' => $user->id,
                ];
            }

            $locked->checklistRespostas()->whereIn('item_id', $vazias)->delete();
            PaeChecklistResposta::query()->upsert($preenchidas, ['protocolo_id', 'item_id'], ['resposta', 'observacao', 'updated_by']);

            TimelinePae::registrar(
                $locked,
                'checklist_gmg83',
                sprintf('Checklist GMG 83 atualizado: %s (%d item(ns)).', $pasta->nome, count($respostas)),
                $user,
            );
        });
    }

    /**
     * Itens marcados "Nao" em todas as pastas: base dos apontamentos ao empreendedor.
     *
     * @return list<array<string, mixed>>
     */
    private function pendencias(PaeProtocolo $protocolo): array
    {
        return $protocolo->checklistRespostas()
            ->where('resposta', RespostaChecklist::Nao)
            ->with('item.pasta')
            ->get()
            ->sortBy(static fn (PaeChecklistResposta $r): array => [$r->item->pasta->ordem, $r->item->ordem])
            ->map(static fn (PaeChecklistResposta $r): array => [
                'codigo' => $r->item->codigo,
                'texto' => $r->item->texto,
                'pasta' => $r->item->pasta->nome,
                'gravidade' => $r->item->gravidade,
                'artigos' => $r->item->artigos,
                'observacao' => $r->observacao,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<string, PaeChecklistItem>  $itens
     * @param  list<array<string, mixed>>  $respostas
     */
    private function validar(Collection $itens, array $respostas): void
    {
        $erros = [];
        foreach ($respostas as $indice => $resposta) {
            $item = $itens->get($resposta['codigo']);
            if ($item === null) {
                $erros["respostas.{$indice}.codigo"] = 'Item que não pertence a esta pasta do checklist.';
                continue;
            }

            if (! $item->tipo->aceita(RespostaChecklist::tryFrom((string) ($resposta['resposta'] ?? '')))) {
                $erros["respostas.{$indice}.resposta"] = "Resposta inválida para o item {$item->codigo}.";
            }
        }

        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }
    }

    /** @return array<string, mixed> */
    private function paraTela(PaeChecklistItem $item): array
    {
        $resposta = $item->respostas->first();

        return [
            'codigo' => $item->codigo,
            'texto' => $item->texto,
            'base' => $item->base_legal,
            'gravidade' => $item->gravidade,
            'artigos' => $item->artigos,
            'tipo' => $item->tipo->value,
            'resposta' => $resposta?->resposta?->value,
            'observacao' => $resposta?->observacao,
            'atualizado_em' => $resposta?->updated_at?->toIso8601String(),
            'atualizado_por' => $resposta?->atualizador?->name,
        ];
    }
}
