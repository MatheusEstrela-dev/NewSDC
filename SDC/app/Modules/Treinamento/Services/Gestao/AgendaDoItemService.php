<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Gestao;

use App\Models\User;
use App\Modules\Treinamento\Models\CursoCronograma;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Support\AgendaRelativa;

/**
 * Data do item do Conteudo no cronograma (issue #88, regra 8): o modal do item lanca o dia
 * relativo ("Dia N as HH:MM", contado do inicio das aulas) e cada turma recebe a data calculada
 * do proprio inicio (CronogramaRelativoService). A entrada fica ligada ao item
 * (modulo_item_id), uma por turma, com o tipo que o item tem no calendario
 * (TipoItem::tipoNoCronograma); no item de prova e a propria data de prova. Ajuste de uma
 * turma so e feito na Gestao.
 *
 * Sem estado: resolvido pelo container e seguro como singleton sob Octane.
 */
class AgendaDoItemService
{
    public function __construct(
        private readonly GestaoCursoComandos $comandos,
        private readonly CronogramaRelativoService $relativo,
    ) {}

    /**
     * Grava o dia relativo do item e recalcula as turmas. Dia vazio tira o item do cronograma
     * (menos das turmas em que ele foi ajustado). Agenda null (o pedido nao falou dela) nao
     * mexe em nada. Data e agenda, nao conteudo: vale tambem na versao travada.
     *
     * @param  array{dia: ?int, hora: ?string, dia_fim: ?int, hora_fim: ?string}|null  $agenda
     */
    public function definir(ModuloItem $item, Treinamento $curso, ?array $agenda, User $autor): void
    {
        if ($agenda === null) {
            return;
        }

        $semDia = $agenda['dia'] === null;
        $semFim = $semDia || $agenda['dia_fim'] === null;

        $item->forceFill([
            'agenda_dia' => $semDia ? null : $agenda['dia'],
            'agenda_hora' => $semDia ? null : $agenda['hora'],
            'agenda_dia_fim' => $semFim ? null : $agenda['dia_fim'],
            'agenda_hora_fim' => $semFim ? null : $agenda['hora_fim'],
        ]);

        if ($item->isDirty()) {
            $item->save();
        }

        $this->relativo->sincronizarItem($item, (int) $curso->id, $autor);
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
     * @return array<int, list<array{turma_id: int, inicio: string, fim: ?string, ajustada: bool}>>
     */
    public function dosItens(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        return CursoCronograma::query()
            ->whereIn('modulo_item_id', $itemIds)
            ->orderBy('inicio')
            ->get(['modulo_item_id', 'turma_id', 'inicio', 'fim', 'ajustada'])
            ->groupBy('modulo_item_id')
            ->map(fn ($entradas) => $entradas->map(fn (CursoCronograma $entrada) => [
                'turma_id' => (int) $entrada->turma_id,
                'inicio' => $entrada->inicio->format('Y-m-d\TH:i'),
                'fim' => $entrada->fim?->format('Y-m-d\TH:i'),
                'ajustada' => (bool) $entrada->ajustada,
            ])->values()->all())
            ->all();
    }

    /**
     * Dia relativo do item, para o modal e o selo do Conteudo.
     *
     * @return array{dia: ?int, hora: ?string, dia_fim: ?int, hora_fim: ?string, rotulo: ?string}
     */
    public static function relativaDo(ModuloItem $item): array
    {
        return [
            'dia' => $item->agenda_dia,
            'hora' => AgendaRelativa::hora($item->agenda_hora),
            'dia_fim' => $item->agenda_dia_fim,
            'hora_fim' => AgendaRelativa::hora($item->agenda_hora_fim),
            'rotulo' => AgendaRelativa::rotulo($item),
        ];
    }
}
