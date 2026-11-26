<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Gestao;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Troca de turma de uma inscricao, feita pelo gestor. A turma e resolvida pelo
 * controller dentro da versao. Autorizacao fica na rota.
 */
class TrocarTurmaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'turma_id' => ['required', 'integer'],
        ];
    }

    public function messages(): array
    {
        return ['turma_id.required' => 'Escolha a turma.'];
    }

    public function attributes(): array
    {
        return ['turma_id' => 'turma'];
    }
}
