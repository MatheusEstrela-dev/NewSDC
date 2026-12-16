<?php

declare(strict_types=1);

namespace App\Modules\Pae\Requests;

use App\Modules\Pae\Enums\PaeProtocoloStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AlterarStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pae.protocolos.edit') ?? false;
    }

    public function rules(): array
    {
        return [
            'novo_status' => ['required', Rule::enum(PaeProtocoloStatus::class)],
            'obs' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['obs' => 'fundamentação'];
    }

    public function status(): PaeProtocoloStatus
    {
        return PaeProtocoloStatus::from($this->validated('novo_status'));
    }

    public function observacao(): string
    {
        return trim((string) $this->validated('obs'));
    }
}
