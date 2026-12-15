<?php

declare(strict_types=1);

namespace App\Modules\Pae\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Decisoes da CEDEC que voltam o protocolo a Analise: exigem motivo escrito. */
final class JustificarRetomadaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pae.protocolos.validar') ?? false;
    }

    public function rules(): array
    {
        return ['obs' => ['required', 'string', 'min:10', 'max:500']];
    }

    public function attributes(): array
    {
        return ['obs' => 'justificativa'];
    }

    public function observacao(): string
    {
        return trim((string) $this->validated('obs'));
    }
}
