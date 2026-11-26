<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Gestao;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cancelamento de turma. Motivo opcional. Autorizacao fica na rota
 * (treinamento.cursos.cancelar).
 */
class CancelarTurmaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'motivo' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['motivo' => 'motivo'];
    }
}
