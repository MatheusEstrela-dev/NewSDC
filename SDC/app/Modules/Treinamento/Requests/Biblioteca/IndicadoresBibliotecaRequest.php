<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Biblioteca;

use App\Modules\Treinamento\Enums\TipoMaterial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros do CSV de indicadores da Biblioteca (periodo, tipo, material).
 * Quem pode ver ja foi decidido pelo middleware da rota (treinamento.indicadores.view).
 */
class IndicadoresBibliotecaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'de' => ['nullable', 'date_format:Y-m-d'],
            'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'],
            'tipo' => ['nullable', Rule::enum(TipoMaterial::class)],
            'material_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'de' => 'data inicial',
            'ate' => 'data final',
            'tipo' => 'tipo',
            'material_id' => 'material',
        ];
    }

    /**
     * Filtros normalizados (so as chaves preenchidas); com validacao falha o
     * Laravel ja devolveu o erro antes de chegar aqui.
     *
     * @return array{de?: string, ate?: string, tipo?: string, material_id?: int}
     */
    public function filtros(): array
    {
        $dados = array_filter($this->validated(), fn ($v) => $v !== null && $v !== '');
        if (isset($dados['material_id'])) {
            $dados['material_id'] = (int) $dados['material_id'];
        }

        return $dados;
    }
}
