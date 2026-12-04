<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services;

use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Prova;
use App\Modules\Treinamento\Models\ProvaQuestao;
use App\Modules\Treinamento\Models\Treinamento;
use Illuminate\Support\Str;

/**
 * Pendencias que impedem publicar um curso EAD (spec 8.6): a prova final e
 * opcional (RN12), mas, quando a pasta tem prova, ela precisa ter questoes com
 * exatamente uma alternativa correta. Uma mensagem por problema, ja com o nome
 * da pasta.
 *
 * Todo item precisa de tempo (issue #88, regra 12), mas so numa publicacao nova
 * (primeira da versao): item antigo sem tempo nao derruba curso ja publicado; ele
 * aparece quando a nova versao (copia) for publicada.
 */
class VerificacaoPublicacaoService
{
    /**
     * @return list<string>
     */
    public function problemas(Treinamento $treinamento): array
    {
        $pastas = Modulo::query()
            ->porTreinamento($treinamento->id)
            ->ordenados()
            ->with('itens')
            ->get();

        $provas = Prova::query()
            ->with('questoes.alternativas')
            ->whereIn('modulo_item_id', $pastas->pluck('itens')->flatten()->pluck('id'))
            ->get()
            ->keyBy('modulo_item_id');

        $exigeTempo = $treinamento->publicado_em === null;

        $problemas = [];
        foreach ($pastas as $pasta) {
            if ($exigeTempo) {
                array_push($problemas, ...$this->itensSemTempo($pasta));
            }
            array_push($problemas, ...$this->problemasDaPasta($pasta, $provas));
        }

        return $problemas;
    }

    /**
     * @return list<string>
     */
    private function itensSemTempo(Modulo $pasta): array
    {
        return $pasta->itens
            ->whereNull('carga_horaria_minutos')
            ->map(fn (ModuloItem $item) => "Pasta \"{$pasta->titulo}\", item \"{$item->titulo}\": informe o tempo do item, em minutos.")
            ->values()
            ->all();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Prova>  $provas  por modulo_item_id
     * @return list<string>
     */
    private function problemasDaPasta(Modulo $pasta, $provas): array
    {
        $problemas = [];

        foreach ($pasta->itens->where('tipo', TipoItem::PROVA) as $item) {
            array_push($problemas, ...$this->problemasDaProva($pasta, $item, $provas->get($item->id)));
        }

        return $problemas;
    }

    /**
     * @return list<string>
     */
    private function problemasDaProva(Modulo $pasta, ModuloItem $item, ?Prova $prova): array
    {
        $rotulo = "Pasta \"{$pasta->titulo}\", prova \"{$item->titulo}\"";

        if ($prova === null || $prova->questoes->isEmpty()) {
            return ["{$rotulo}: a prova nao tem questoes."];
        }

        $problemas = [];
        foreach ($prova->questoes->values() as $posicao => $questao) {
            if ($this->corretas($questao) !== 1) {
                $numero = $posicao + 1;
                $trecho = Str::limit($questao->enunciado, 40);
                $problemas[] = "{$rotulo}: a questao {$numero} (\"{$trecho}\") precisa ter exatamente uma alternativa correta.";
            }
        }

        return $problemas;
    }

    private function corretas(ProvaQuestao $questao): int
    {
        return $questao->alternativas->where('correta', true)->count();
    }
}
