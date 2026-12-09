<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Gestao;

use App\Models\User;
use App\Modules\Treinamento\Enums\TipoEventoCurso;
use App\Modules\Treinamento\Models\CursoCronograma;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\HistoricoDoCursoService;
use App\Modules\Treinamento\Support\AgendaRelativa;
use App\Modules\Treinamento\Support\ConexaoTreinamento;
use Illuminate\Support\Collection;

/**
 * Mantem o cronograma de cada turma em dia com o dia relativo dos itens do Conteudo
 * (AgendaRelativa): o item diz "Dia N as HH:MM" e cada turma com inicio recebe a data
 * calculada do proprio inicio. Recalcula quando o dia do item muda e quando o inicio da
 * turma muda (inclusive a Turma 1, pelas datas do curso).
 *
 * A entrada ajustada na Gestao (data mudada ou apagada so naquela turma) fica de fora do
 * calculo ate o gestor pedir para ela voltar a seguir o conteudo. Cada recalculo vira uma
 * linha so no historico, nao uma por item.
 *
 * Sem estado: resolvido pelo container e seguro como singleton sob Octane.
 */
class CronogramaRelativoService
{
    public function __construct(private readonly HistoricoDoCursoService $historico) {}

    /** O dia do item mudou (ou entrou, ou saiu): recalcula em todas as turmas ativas da versao. */
    public function sincronizarItem(ModuloItem $item, int $versaoId, ?User $autor = null): int
    {
        $turmas = Turma::query()->where('treinamento_id', $versaoId)->ativas()->get();

        if ($turmas->isEmpty()) {
            return 0;
        }

        $mudancas = ConexaoTreinamento::transacao(function () use ($item, $turmas): int {
            $linhas = CursoCronograma::withTrashed()
                ->where('modulo_item_id', $item->id)
                ->whereIn('turma_id', $turmas->modelKeys())
                ->get()
                ->groupBy('turma_id');

            return $turmas->sum(fn (Turma $turma) => $this->sincronizarLinha($item, $turma, $linhas->get($turma->id, collect())));
        });

        if ($mudancas > 0) {
            $this->historico->registrar(
                $versaoId,
                TipoEventoCurso::CRONOGRAMA_ATUALIZADO,
                'Datas de "'.$item->titulo.'" recalculadas pelo dia do conteúdo ('.($this->rotulo($item) ?? 'sem data').').',
                ['modulo_item_id' => $item->id, 'turmas_alteradas' => $mudancas],
                $autor?->getKey() !== null ? (int) $autor->getKey() : null,
            );
        }

        return $mudancas;
    }

    /** A turma ganhou, mudou ou perdeu o inicio das aulas: recalcula as datas do conteudo nela. */
    public function sincronizarTurma(Turma $turma, ?User $autor = null): int
    {
        if ($turma->estaCancelada()) {
            return 0;
        }

        $mudancas = ConexaoTreinamento::transacao(function () use ($turma): int {
            $itens = ModuloItem::query()
                ->whereHas('modulo', fn ($consulta) => $consulta->where('treinamento_id', $turma->treinamento_id))
                ->get();
            $linhas = CursoCronograma::withTrashed()
                ->where('turma_id', $turma->id)
                ->whereNotNull('modulo_item_id')
                ->get()
                ->groupBy('modulo_item_id');

            return $itens->sum(fn (ModuloItem $item) => $this->sincronizarLinha($item, $turma, $linhas->get($item->id, collect())));
        });

        if ($mudancas > 0) {
            $this->historico->registrar(
                (int) $turma->treinamento_id,
                TipoEventoCurso::CRONOGRAMA_ATUALIZADO,
                'Cronograma da turma "'.$turma->nome.'" recalculado pelo dia do conteúdo ('.$mudancas.' data(s)).',
                ['turma_id' => $turma->id, 'datas_alteradas' => $mudancas],
                $autor?->getKey() !== null ? (int) $autor->getKey() : null,
            );
        }

        return $mudancas;
    }

    /** A entrada ajustada volta a seguir o dia do conteudo (e ja recebe a data calculada). */
    public function seguirConteudo(CursoCronograma $entrada, ?User $autor = null): void
    {
        $item = ModuloItem::query()->find($entrada->modulo_item_id);
        $turma = Turma::query()->find($entrada->turma_id);

        if ($item === null || $turma === null) {
            throw new \DomainException('Esta data não está ligada a um item do conteúdo.');
        }

        ConexaoTreinamento::transacao(function () use ($entrada, $item, $turma): void {
            $entrada->forceFill(['ajustada' => false])->save();
            $this->sincronizarLinha($item, $turma, collect([$entrada]));
        });

        $this->historico->registrar(
            (int) $entrada->treinamento_id,
            TipoEventoCurso::CRONOGRAMA_ATUALIZADO,
            'Data de "'.$item->titulo.'" na turma "'.$turma->nome.'" voltou a seguir o conteúdo.',
            ['modulo_item_id' => $item->id, 'turma_id' => $turma->id],
            $autor?->getKey() !== null ? (int) $autor->getKey() : null,
        );
    }

    /**
     * @param  Collection<int, CursoCronograma>  $linhas  as do par (turma, item), inclusive apagadas
     * @return int 1 quando criou, mudou ou tirou a data; 0 quando nada mudou
     */
    private function sincronizarLinha(ModuloItem $item, Turma $turma, Collection $linhas): int
    {
        $ativa = $linhas->first(fn (CursoCronograma $linha) => ! $linha->trashed());

        // Ajustada na Gestao (data mudada, ou apagada so nesta turma): o calculo nao toca.
        if ($ativa?->ajustada || ($ativa === null && $linhas->contains(fn (CursoCronograma $linha) => $linha->ajustada))) {
            return 0;
        }

        $datas = AgendaRelativa::naTurma($item, $turma);

        if ($datas === null) {
            if ($ativa === null) {
                return 0;
            }

            $ativa->delete();

            return 1;
        }

        if ($ativa !== null) {
            $mesmoInicio = $ativa->inicio->equalTo($datas['inicio']);
            $mesmoFim = $ativa->fim === null ? $datas['fim'] === null : ($datas['fim'] !== null && $ativa->fim->equalTo($datas['fim']));

            if ($mesmoInicio && $mesmoFim) {
                return 0;
            }

            $ativa->forceFill(['inicio' => $datas['inicio'], 'fim' => $datas['fim']])->save();

            return 1;
        }

        CursoCronograma::query()->create([
            'treinamento_id' => $turma->treinamento_id,
            'turma_id' => $turma->id,
            'modulo_item_id' => $item->id,
            'titulo' => $item->titulo,
            'tipo' => $item->tipo->tipoNoCronograma()->value,
            'inicio' => $datas['inicio'],
            'fim' => $datas['fim'],
            'ajustada' => false,
        ]);

        return 1;
    }

    private function rotulo(ModuloItem $item): ?string
    {
        return AgendaRelativa::rotulo($item);
    }
}
