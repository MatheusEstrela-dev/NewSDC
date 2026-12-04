<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Versoes;

use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Prova;
use App\Modules\Treinamento\Models\Treinamento;
use Illuminate\Support\Collection;

/**
 * O rascunho de uma nova versao ainda e igual a versao de onde foi copiado? Pela regra 14
 * da issue #88, sem mudanca de conteudo o curso segue na mesma versao: a tela so avisa
 * antes de publicar (nao barra).
 *
 * Compara pastas, itens (pela cadeia origem_item_id e pela marca alterado_desde_copia,
 * que cobre arquivo, video e questoes) e a configuracao das provas. Seis consultas fixas.
 */
class MudancasDaVersao
{
    private const CAMPOS_PASTA = ['titulo', 'descricao', 'ordem'];

    private const CAMPOS_ITEM = [
        'tipo', 'titulo', 'descricao', 'ordem', 'obrigatorio', 'arquivo_path', 'total_paginas',
        'video_id', 'exige_tempo_leitura', 'carga_horaria_minutos',
    ];

    /** true quando o rascunho (versao > 1, nao publicada) nao mudou nada do conteudo copiado. */
    public function semMudanca(Treinamento $rascunho): bool
    {
        if ($rascunho->publicado_em !== null || $rascunho->versao_origem_id === null) {
            return false;
        }

        [$pastas, $itens] = $this->conteudo($rascunho->id);
        [$pastasOrigem, $itensOrigem] = $this->conteudo($rascunho->versao_origem_id);

        if ($this->retrato($pastas, self::CAMPOS_PASTA) !== $this->retrato($pastasOrigem, self::CAMPOS_PASTA)
            || $itens->count() !== $itensOrigem->count()) {
            return false;
        }

        $origens = $itensOrigem->keyBy('id');
        foreach ($itens as $item) {
            $origem = $origens->get($item->origem_item_id);
            if ($origem === null || $item->alterado_desde_copia || $item->only(self::CAMPOS_ITEM) != $origem->only(self::CAMPOS_ITEM)) {
                return false;
            }
        }

        return $this->provasIguais($itens);
    }

    /**
     * @return array{0: Collection<int, Modulo>, 1: Collection<int, ModuloItem>}
     */
    private function conteudo(int $treinamentoId): array
    {
        $pastas = Modulo::query()->porTreinamento($treinamentoId)->ordenados()->get();
        $itens = ModuloItem::query()->whereIn('modulo_id', $pastas->pluck('id'))->get();

        return [$pastas, $itens];
    }

    /** @param  Collection<int, ModuloItem>  $itens */
    private function provasIguais(Collection $itens): bool
    {
        $campos = ['nota_minima', 'max_tentativas'];
        $copias = Prova::query()->whereIn('modulo_item_id', $itens->pluck('id'))->get()->keyBy('modulo_item_id');
        $origens = Prova::query()->whereIn('modulo_item_id', $itens->pluck('origem_item_id'))->get()->keyBy('modulo_item_id');

        foreach ($itens as $item) {
            $copia = $copias->get($item->id);
            $origem = $origens->get($item->origem_item_id);
            if (($copia === null) !== ($origem === null) || ($copia !== null && $copia->only($campos) != $origem->only($campos))) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  Collection<int, Modulo>  $pastas
     * @param  list<string>  $campos
     * @return list<array<string, mixed>>
     */
    private function retrato(Collection $pastas, array $campos): array
    {
        return $pastas->map(fn (Modulo $pasta) => $pasta->only($campos))->values()->all();
    }
}
