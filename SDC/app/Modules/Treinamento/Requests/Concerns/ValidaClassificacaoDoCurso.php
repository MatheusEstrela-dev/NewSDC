<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Concerns;

use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Models\Pasta;
use Illuminate\Validation\Rule;

/** Tipo e pasta da capacitacao (DRY entre os formularios de criar e editar). */
trait ValidaClassificacaoDoCurso
{
    /**
     * @param  bool  $parcial  na edicao os campos so valem quando enviados
     * @param  ?int  $pastaAtual  a pasta em que a turma ja esta continua valida, mesmo "em breve"
     * @return array<string, mixed>
     */
    protected function regrasDeClassificacao(bool $parcial, ?int $pastaAtual = null): array
    {
        $presenca = $parcial ? ['sometimes', 'required'] : ['required'];

        return [
            'tipo' => [...$presenca, Rule::enum(TipoTreinamento::class)],
            'pasta_id' => [
                ...$presenca,
                'integer',
                Rule::exists(config('database.treinamento_connection').'.treinamento.pastas', 'id')
                    ->where(fn ($q) => $q->where(fn ($w) => $w->where('em_breve', false)
                        ->where('chave', '!=', Pasta::INTEGRACAO_SABERES)
                        ->when($pastaAtual !== null, fn ($o) => $o->orWhere('id', $pastaAtual)))),
            ],
        ];
    }

    /** @return array<string, string> */
    protected function mensagensDeClassificacao(): array
    {
        return [
            'pasta_id.required' => 'Escolha a pasta da capacitação.',
            'pasta_id.integer' => 'Escolha a pasta da capacitação.',
            'pasta_id.exists' => 'Escolha uma pasta válida para a capacitação.',
            'tipo.required' => 'Escolha o tipo da capacitação.',
            'tipo.enum' => 'Escolha um tipo válido para a capacitação.',
        ];
    }
}
