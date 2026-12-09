<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Gestao;

use App\Modules\Treinamento\Requests\Concerns\ValidaDatasDaTurma;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Nova turma da versao, com ou sem as datas (sem elas, a turma espera fechada).
 * Autorizacao fica na rota (treinamento.cursos.configurar).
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
        return $this->regrasDaTurma();
    }
}
