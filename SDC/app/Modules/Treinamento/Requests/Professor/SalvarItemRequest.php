<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Professor;

use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Requests\Concerns\ValidaAgendaDoItem;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Criacao (tipo vem do corpo) e edicao (tipo e o do item da rota, imutavel).
 */
class SalvarItemRequest extends FormRequest
{
    use ValidaAgendaDoItem;

    private const MAX_KB = 51200;

    /** Mesmo teto que a pasta tinha em horas (1000 h). */
    private const MAX_MINUTOS = 60000;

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
            // Regra 12 da issue #88: todo item tem tempo; a soma e a carga da pasta.
            'carga_horaria_minutos' => ['required', 'integer', 'min:1', 'max:'.self::MAX_MINUTOS],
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
        return $regras + $this->regrasDaAgenda();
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
        return ['carga_horaria_minutos' => 'tempo do item'] + $this->atributosDaAgenda();
    }

    /** Campos do item, sem o arquivo e sem a agenda (que vai para o cronograma). */
    public function dadosDoItem(): array
    {
        return $this->safe()->except(['arquivo', ...self::CAMPOS_DA_AGENDA]);
    }
}
