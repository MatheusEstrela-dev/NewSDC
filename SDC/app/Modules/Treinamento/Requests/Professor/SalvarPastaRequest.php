<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Professor;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A carga da pasta nao e digitada: e a soma do tempo dos itens (issue #88,
 * regra 12), recalculada pelo ConteudoCursoService a cada mudanca de item.
 */
class SalvarPastaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
