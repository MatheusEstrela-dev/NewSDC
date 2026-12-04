<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Professor;

use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Criacao (tipo vem do corpo) e edicao (tipo e o do item da rota, imutavel).
 */
class SalvarItemRequest extends FormRequest
{
    private const MAX_KB = 51200;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $item = $this->route('item');
        $edicao = $item instanceof ModuloItem;
        $tipo = $edicao ? $item->tipo->value : $this->input('tipo');
        $pdf = $tipo === TipoItem::PDF->value;

        $regras = [
            'titulo' => ['required', 'string', 'max:255'],
            // Texto rico da barra de formatacao (HTML limpo por TextoRico ao gravar): mais folga que texto puro.
            'descricao' => ['nullable', 'string', 'max:20000'],
            'obrigatorio' => ['required', 'boolean'],
            'total_paginas' => $pdf
                ? [$edicao ? 'sometimes' : 'required', 'integer', 'min:1']
                : ['nullable', 'integer', 'min:1'],
            'exige_tempo_leitura' => $pdf ? ['sometimes', 'boolean'] : ['exclude'],
            // Material de leitura: PDF ou apresentacao PPTX (vista na sala, slides contam como paginas).
            // O PPTX e um ZIP: gravado fora do PowerPoint, o detector pode ve-lo so como zip; a
            // extensao continua presa a pdf/pptx.
            'arquivo' => $pdf
                ? [$edicao ? 'nullable' : 'required', 'file', 'extensions:pdf,pptx', 'mimes:pdf,pptx,zip', 'max:'.self::MAX_KB]
                : ['nullable', 'file', 'max:'.self::MAX_KB],
        ];

        if ($tipo === TipoItem::PROVA->value) {
            $regras['nota_minima'] = ['sometimes', 'numeric', 'between:0,100'];
            $regras['max_tentativas'] = ['sometimes', 'integer', 'between:1,20'];
        }

        if (! $edicao) {
            $regras['tipo'] = ['required', 'in:'.implode(',', array_column($this->tiposDoCurso(), 'value'))];
        }

        // Agenda (opcional): a data do item no cronograma da Gestao, lancada no proprio modal.
        $regras['agenda_inicio'] = ['sometimes', 'nullable', 'date', 'required_with:agenda_fim'];
        $regras['agenda_fim'] = ['sometimes', 'nullable', 'date', 'after_or_equal:agenda_inicio'];
        $regras['agenda_turma_id'] = ['sometimes', 'nullable', 'integer'];

        return $regras;
    }

    /**
     * Fora do EAD (sem sala) a grade nao aceita prova nem projeto (TipoItem::disponiveisPara).
     *
     * @return list<TipoItem>
     */
    private function tiposDoCurso(): array
    {
        $curso = $this->route('treinamento');

        return $curso instanceof Treinamento ? TipoItem::disponiveisPara($curso) : TipoItem::cases();
    }

    public function attributes(): array
    {
        return ['agenda_inicio' => 'início', 'agenda_fim' => 'término', 'agenda_turma_id' => 'turma'];
    }

    /** Campos do item, sem o arquivo e sem a agenda (que vai para o cronograma). */
    public function dadosDoItem(): array
    {
        return $this->safe()->except(['arquivo', 'agenda_inicio', 'agenda_fim', 'agenda_turma_id']);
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
