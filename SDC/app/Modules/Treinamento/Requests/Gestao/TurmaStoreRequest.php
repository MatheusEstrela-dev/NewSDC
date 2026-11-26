<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Gestao;

use App\Modules\Treinamento\Requests\Concerns\ValidaDatasDaTurma;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Nova turma da versao. Autorizacao fica na rota (treinamento.cursos.configurar).
 */
class TurmaStoreRequest extends FormRequest
{
    use ValidaDatasDaTurma;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->regrasDaTurma(aulasObrigatorias: true);
    }
}
