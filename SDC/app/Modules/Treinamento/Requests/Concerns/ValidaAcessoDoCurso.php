<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Concerns;

use App\Modules\Decretacoes\Services\RedecService;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Support\ColagemDeCpfs;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * Campos de "Acesso ao curso" dos formularios de criar e editar (DRY entre os dois
 * Requests). modo_acesso e opcional: sem ele o acesso do curso nao muda (na criacao
 * vale o padrao ABERTO do banco), assim quem cria curso pela API segue funcionando.
 */
trait ValidaAcessoDoCurso
{
    /** Chaves de acesso: nao vao para Treinamento::create/update. */
    private const CHAVES_DE_ACESSO = ['modo_acesso', 'redecs', 'compdecs', 'cpfs_lista_vip'];

    /** @return array<string, mixed> */
    protected function regrasDeAcesso(): array
    {
        $modo = ModoAcesso::tryFrom((string) $this->input('modo_acesso'));

        return [
            'modo_acesso' => ['sometimes', 'required', new Enum(ModoAcesso::class)],
            'redecs' => $modo === ModoAcesso::REDECS
                ? ['required', 'array', 'min:1']
                : ['nullable', 'array'],
            'redecs.*' => ['exclude_unless:modo_acesso,'.ModoAcesso::REDECS->value, 'integer', Rule::in(RedecService::ids())],
            'compdecs' => $modo === ModoAcesso::COMPDECS
                ? ['required', 'array', 'min:1']
                : ['nullable', 'array'],
            'compdecs.*' => [
                'exclude_unless:modo_acesso,'.ModoAcesso::COMPDECS->value,
                'integer',
                Rule::exists('municipios', 'id')->where('uf', 'MG'),
            ],
            'cpfs_lista_vip' => array_filter([
                'nullable',
                'string',
                'max:20000',
                $modo === ModoAcesso::LISTA_VIP ? $this->regraDeCpfsColados() : null,
            ]),
        ];
    }

    /** @return array<string, string> */
    protected function mensagensDeAcesso(): array
    {
        return [
            'redecs.required' => 'Escolha ao menos uma REDEC.',
            'redecs.min' => 'Escolha ao menos uma REDEC.',
            'redecs.*.in' => 'REDEC inválida.',
            'compdecs.required' => 'Escolha ao menos uma COMPDEC.',
            'compdecs.min' => 'Escolha ao menos uma COMPDEC.',
            'compdecs.*.exists' => 'COMPDEC inválida.',
            'compdecs.*.integer' => 'COMPDEC inválida.',
        ];
    }

    /** Nada some calado: um CPF invalido na colagem reprova o formulario inteiro. */
    private function regraDeCpfsColados(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $invalidos = ColagemDeCpfs::analisar((string) $value)['invalidos'];

            if ($invalidos !== []) {
                $fail('CPFs inválidos: '.implode(', ', $invalidos));
            }
        };
    }

    /** O validado sem as chaves de acesso (elas nao sao colunas do curso, a nao ser modo_acesso, tratado a parte). */
    public function dadosDoCurso(): array
    {
        return array_diff_key($this->validated(), array_flip(self::CHAVES_DE_ACESSO));
    }

    /** @return array{modo: ModoAcesso, redecs: list<int>, compdecs: list<int>, cpfs: ?string}|null null quando modo_acesso nao veio */
    public function acessoDoCurso(): ?array
    {
        $dados = $this->validated();
        $modo = ModoAcesso::tryFrom((string) ($dados['modo_acesso'] ?? ''));

        if ($modo === null) {
            return null;
        }

        return [
            'modo' => $modo,
            'redecs' => array_values(array_unique(array_map('intval', $dados['redecs'] ?? []))),
            'compdecs' => array_values(array_unique(array_map('intval', $dados['compdecs'] ?? []))),
            'cpfs' => $dados['cpfs_lista_vip'] ?? null,
        ];
    }
}
