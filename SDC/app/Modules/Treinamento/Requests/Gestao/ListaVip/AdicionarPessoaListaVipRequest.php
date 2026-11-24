<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Gestao\ListaVip;

use App\Modules\Treinamento\Enums\TipoPessoaListaVip;
use Illuminate\Foundation\Http\FormRequest;

/** Pessoa com conta a adicionar na lista VIP. Autorizacao fica na rota. */
class AdicionarPessoaListaVipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tipo' => ['required', 'in:SERVIDOR,CIDADAO'],
            'id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function tipo(): TipoPessoaListaVip
    {
        return TipoPessoaListaVip::from((string) $this->validated('tipo'));
    }
}
