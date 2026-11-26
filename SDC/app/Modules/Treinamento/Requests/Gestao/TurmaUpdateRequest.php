<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Gestao;

use App\Modules\Treinamento\Requests\Concerns\ValidaDatasDaTurma;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Edicao e prorrogacao da turma. As datas das aulas sao opcionais: a turma
 * padrao pode ficar sem datas, como o curso. Autorizacao fica na rota.
 */
class TurmaUpdateRequest extends FormRequest
{
    use ValidaDatasDaTurma;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->regrasDaTurma(aulasObrigatorias: false);
    }
}
