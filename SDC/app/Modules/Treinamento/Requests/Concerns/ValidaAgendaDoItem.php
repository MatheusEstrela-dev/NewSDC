<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Concerns;

/**
 * Data do item do Conteudo no cronograma da Gestao (AgendaDoItemService), lancada
 * pelo modal do item: junto com o item (SalvarItemRequest) ou sozinha, na versao
 * publicada, onde o conteudo trava mas as datas seguem livres (SalvarAgendaDoItemRequest).
 */
trait ValidaAgendaDoItem
{
    private const CAMPOS_DA_AGENDA = ['agenda_inicio', 'agenda_fim', 'agenda_turma_id'];

    /** @return array<string, list<string>> */
    protected function regrasDaAgenda(string $presenca = 'sometimes'): array
    {
        return [
            'agenda_inicio' => [$presenca, 'nullable', 'date', 'required_with:agenda_fim'],
            'agenda_fim' => ['sometimes', 'nullable', 'date', 'after_or_equal:agenda_inicio'],
            'agenda_turma_id' => ['sometimes', 'nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    protected function atributosDaAgenda(): array
    {
        return ['agenda_inicio' => 'início', 'agenda_fim' => 'término', 'agenda_turma_id' => 'turma'];
    }

    /**
     * Agenda pedida no modal; null quando o pedido nao fala dela (a data atual fica como esta).
     *
     * @return array{inicio: ?string, fim: ?string, turma_id: ?int}|null
     */
    public function agenda(): ?array
    {
        if (! $this->has('agenda_inicio')) {
            return null;
        }

        $turmaId = $this->validated('agenda_turma_id');

        return [
            'inicio' => $this->validated('agenda_inicio'),
            'fim' => $this->validated('agenda_fim'),
            'turma_id' => $turmaId !== null ? (int) $turmaId : null,
        ];
    }
}
