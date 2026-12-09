<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Professor;

use App\Modules\Treinamento\Requests\Concerns\ValidaAgendaDoItem;
use Illuminate\Foundation\Http\FormRequest;

/**
 * So o dia do item no cronograma: e o que o modal do item grava na versao
 * publicada, onde o conteudo trava (TravaDoConteudo) mas as datas seguem livres.
 */
class SalvarAgendaDoItemRequest extends FormRequest
{
    use ValidaAgendaDoItem;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Sempre presente: dia vazio tira o item do cronograma (menos das turmas ajustadas na Gestao).
        return $this->regrasDaAgenda('present');
    }

    public function attributes(): array
    {
        return $this->atributosDaAgenda();
    }
}
