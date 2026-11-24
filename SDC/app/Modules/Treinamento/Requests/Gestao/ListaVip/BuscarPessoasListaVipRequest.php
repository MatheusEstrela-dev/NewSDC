<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Gestao\ListaVip;

use Illuminate\Foundation\Http\FormRequest;

/** Busca de pessoas para a lista VIP. Autorizacao fica na rota. */
class BuscarPessoasListaVipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:100']];
    }

    public function termo(): string
    {
        return trim((string) $this->validated('q', ''));
    }
}
