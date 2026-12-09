<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Concerns;

use Illuminate\Validation\Validator;

/**
 * Dia do item do Conteudo no cronograma, relativo ao inicio das aulas de cada turma
 * (AgendaRelativa): "Dia N as HH:MM" e, opcionalmente, ate "Dia M as HH:MM". Lancado pelo
 * modal do item: junto com o item (SalvarItemRequest) ou sozinho, na versao publicada, onde o
 * conteudo trava mas as datas seguem livres (SalvarAgendaDoItemRequest).
 */
trait ValidaAgendaDoItem
{
    private const CAMPOS_DA_AGENDA = ['agenda_dia', 'agenda_hora', 'agenda_dia_fim', 'agenda_hora_fim'];

    /** Teto do dia: 10 anos de curso. */
    private const DIA_MAXIMO = 3650;

    /** @return array<string, list<string>> */
    protected function regrasDaAgenda(string $presenca = 'sometimes'): array
    {
        return [
            'agenda_dia' => [$presenca, 'nullable', 'integer', 'min:1', 'max:'.self::DIA_MAXIMO],
            'agenda_hora' => ['nullable', 'date_format:H:i', 'required_with:agenda_dia'],
            'agenda_dia_fim' => ['nullable', 'integer', 'min:1', 'max:'.self::DIA_MAXIMO],
            'agenda_hora_fim' => ['nullable', 'date_format:H:i', 'required_with:agenda_dia_fim'],
        ];
    }

    /** O termino precisa do inicio e nao vem antes dele. */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $dia = $this->input('agenda_dia');
            $diaFim = $this->input('agenda_dia_fim');

            if ($diaFim === null || $diaFim === '') {
                return;
            }

            if ($dia === null || $dia === '') {
                $validator->errors()->add('agenda_dia', 'Informe o dia de início antes do término.');

                return;
            }

            $antes = (int) $diaFim < (int) $dia
                || ((int) $diaFim === (int) $dia && (string) $this->input('agenda_hora_fim') < (string) $this->input('agenda_hora'));

            if ($antes) {
                $validator->errors()->add('agenda_dia_fim', 'O término não pode ser antes do início.');
            }
        }];
    }

    /** @return array<string, string> */
    protected function atributosDaAgenda(): array
    {
        return [
            'agenda_dia' => 'dia',
            'agenda_hora' => 'horário',
            'agenda_dia_fim' => 'dia do término',
            'agenda_hora_fim' => 'horário do término',
        ];
    }

    /**
     * Agenda pedida no modal; null quando o pedido nao fala dela (o dia atual fica como esta).
     *
     * @return array{dia: ?int, hora: ?string, dia_fim: ?int, hora_fim: ?string}|null
     */
    public function agenda(): ?array
    {
        if (! $this->has('agenda_dia')) {
            return null;
        }

        $dia = $this->validated('agenda_dia');
        $diaFim = $this->validated('agenda_dia_fim');

        return [
            'dia' => $dia !== null ? (int) $dia : null,
            'hora' => $this->validated('agenda_hora'),
            'dia_fim' => $diaFim !== null ? (int) $diaFim : null,
            'hora_fim' => $this->validated('agenda_hora_fim'),
        ];
    }
}
