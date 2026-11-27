<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Gestao;

use App\Models\User;
use App\Modules\Treinamento\Models\CursoCronograma;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\TurmaService;

/**
 * Data do item do Conteudo no cronograma da Gestao. O modal do item lanca a data ali mesmo e a
 * entrada fica ligada ao item (modulo_item_id), uma por turma, com o tipo que o item tem no
 * calendario (TipoItem::tipoNoCronograma). Grava pelos comandos da Gestao, que validam e
 * registram no historico; no item de prova a entrada e a propria data de prova.
 *
 * Sem estado: resolvido pelo container e seguro como singleton sob Octane.
 */
class AgendaDoItemService
{
    public function __construct(
        private readonly GestaoCursoComandos $comandos,
        private readonly TurmaService $turmas,
    ) {}

    /**
     * Cria ou atualiza a entrada do item na turma (sem turma, a padrao); inicio vazio tira o
     * item do cronograma dessa turma. Agenda null (o pedido nao falou dela) nao mexe em nada.
     *
     * @param  array{inicio: ?string, fim: ?string, turma_id: ?int}|null  $agenda
     */
    public function aplicar(ModuloItem $item, Treinamento $curso, ?array $agenda, User $autor): void
    {
        if ($agenda === null) {
            return;
        }

        $turmaId = $agenda['turma_id'] ?? (int) $this->turmas->padraoDe($curso)->id;
        $existente = CursoCronograma::query()
            ->where('modulo_item_id', $item->id)
            ->where('turma_id', $turmaId)
            ->first();

        if (empty($agenda['inicio'])) {
            if ($existente !== null) {
                $this->comandos->removerItemDeCronograma($existente, $autor);
            }

            return;
        }

        $datas = ['inicio' => $agenda['inicio'], 'fim' => $agenda['fim'] ?? null];

        if ($existente !== null) {
            // So a data muda: titulo e tipo podem ter sido ajustados na Gestao.
            $this->comandos->atualizarItemDeCronograma($existente, $datas + ['modulo_item_id' => $item->id], $autor);

            return;
        }

        $this->comandos->adicionarItemDeCronograma($curso, $datas + [
            'titulo' => $item->titulo,
            'tipo' => $item->tipo->tipoNoCronograma()->value,
            'turma_id' => $turmaId,
            'modulo_item_id' => $item->id,
        ], $autor);
    }

    /** Renomear o item renomeia as entradas que levavam o nome antigo (as retituladas na Gestao ficam). */
    public function renomear(ModuloItem $item, string $tituloAnterior): void
    {
        if ($item->titulo === $tituloAnterior) {
            return;
        }

        CursoCronograma::query()
            ->where('modulo_item_id', $item->id)
            ->where('titulo', $tituloAnterior)
            ->update(['titulo' => $item->titulo]);
    }

    /**
     * Itens excluidos do Conteudo (um item ou a pasta inteira) saem do cronograma de todas as
     * turmas, com registro no historico.
     *
     * @param  list<int>  $itemIds
     */
    public function removerDosItens(array $itemIds, User $autor): void
    {
        if ($itemIds === []) {
            return;
        }

        CursoCronograma::query()
            ->whereIn('modulo_item_id', $itemIds)
            ->get()
            ->each(fn (CursoCronograma $entrada) => $this->comandos->removerItemDeCronograma($entrada, $autor));
    }

    /**
     * Datas dos itens por turma, para o modal do Conteudo mostrar e editar.
     *
     * @param  list<int>  $itemIds
     * @return array<int, list<array{turma_id: int, inicio: string, fim: ?string}>>
     */
    public function dosItens(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        return CursoCronograma::query()
            ->whereIn('modulo_item_id', $itemIds)
            ->orderBy('inicio')
            ->get(['modulo_item_id', 'turma_id', 'inicio', 'fim'])
            ->groupBy('modulo_item_id')
            ->map(fn ($entradas) => $entradas->map(fn (CursoCronograma $entrada) => [
                'turma_id' => (int) $entrada->turma_id,
                'inicio' => $entrada->inicio->format('Y-m-d\TH:i'),
                'fim' => $entrada->fim?->format('Y-m-d\TH:i'),
            ])->values()->all())
            ->all();
    }
}
