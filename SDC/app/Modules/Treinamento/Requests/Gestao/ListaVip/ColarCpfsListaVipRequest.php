<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Gestao\ListaVip;

use Illuminate\Foundation\Http\FormRequest;

/** Texto com CPFs colados. Autorizacao fica na rota; CPF invalido nao barra, volta listado. */
class ColarCpfsListaVipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['cpfs' => ['required', 'string', 'max:20000']];
    }
}
