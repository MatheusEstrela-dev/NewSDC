<?php

declare(strict_types=1);

namespace App\Modules\Pae\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class IdentificarPaeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pae.protocolos.edit') ?? false;
    }

    public function rules(): array
    {
        return [
            'barragem_nome' => ['nullable', 'string', 'max:255'],
            'empreendedor_nome' => ['nullable', 'string', 'max:255'],
            'municipio_id' => ['nullable', 'integer', 'exists:municipios,id'],
            'coord_pae_nome' => ['nullable', 'string', 'max:255'],
            'coord_pae_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'barragem_nome' => 'barragem',
            'empreendedor_nome' => 'empreendedor',
            'municipio_id' => 'município',
            'coord_pae_nome' => 'coordenador do PAE',
            'coord_pae_email' => 'e-mail do coordenador',
        ];
    }
}
