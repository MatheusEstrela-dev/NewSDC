<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Gestao;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Mover os alunos de uma turma para outra da mesma versao. O destino e
 * resolvido pelo controller dentro da versao. Autorizacao fica na rota.
 */
class MoverInscricoesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'destino_id' => ['required', 'integer'],
        ];
    }

    public function messages(): array
    {
        return ['destino_id.required' => 'Escolha a turma de destino.'];
    }

    public function attributes(): array
    {
        return ['destino_id' => 'turma de destino'];
    }
}
