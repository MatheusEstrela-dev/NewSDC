<?php

declare(strict_types=1);

namespace App\Modules\Pae\Requests;

use App\Modules\Pae\Services\PaeAdmissibilidadeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class DecidirAdmissibilidadeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        // Admitir ja com analista sao dois atos, cada um com a sua permissao.
        return ($user?->can('pae.protocolos.validar') ?? false)
            && (! $this->filled('analista_id') || $user->can('pae.protocolos.atribuir'));
    }

    public function rules(): array
    {
        return PaeAdmissibilidadeService::regrasDecisao();
    }

    public function messages(): array
    {
        return [
            'submetido_em.before_or_equal' => 'A data da submissão não pode ser futura.',
            'notificado_em.before_or_equal' => 'A data da notificação não pode ser futura.',
        ];
    }

    public function attributes(): array
    {
        return [
            'tipo' => 'resultado',
            'fundamentacao' => 'fundamentação',
            'analista_id' => 'analista',
            'submetido_em' => 'data da submissão',
            'notificado_em' => 'data da notificação',
            'num_sei' => 'número SEI',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        PaeAdmissibilidadeService::validarDecisaoComplementar($validator, $this->all());
    }
}
