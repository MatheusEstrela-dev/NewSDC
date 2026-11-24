<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests;

use App\Modules\Treinamento\Enums\CategoriaTreinamento;
use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Requests\Concerns\ValidaAcessoDoCurso;
use App\Modules\Treinamento\Rules\CursoSemOutroEad;
use App\Modules\Treinamento\Services\ProfessorService;
use App\Modules\Treinamento\Support\ClassificacaoDeOferta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTreinamentoRequest extends FormRequest
{
    use ValidaAcessoDoCurso;

    public function authorize(): bool
    {
        return $this->user()?->can(ProfessorService::PERMISSAO_ADMIN) ?? false;
    }

    public function messages(): array
    {
        return $this->mensagensDeAcesso();
    }

    /**
     * "Com tutoria" so vale para EAD/online. Categoria e tipo podem nao vir na
     * requisicao (sometimes): vale o que ja esta gravado. Ao virar presencial ou
     * evento, a opcao e zerada mesmo sem ser enviada.
     */
    protected function prepareForValidation(): void
    {
        $treinamento = Treinamento::query()->find((int) $this->route('id'));

        $admite = ClassificacaoDeOferta::admiteTutoria(
            $this->has('categoria') ? CategoriaTreinamento::tryFrom((string) $this->input('categoria')) : $treinamento?->categoria,
            $this->has('tipo') ? TipoTreinamento::tryFrom((string) $this->input('tipo')) : $treinamento?->tipo,
        );

        if (! $admite) {
            $this->merge(['com_tutoria' => false]);
        }
    }

    public function rules(): array
    {
        return [
            ...$this->regrasDeAcesso(),
            'titulo' => ['sometimes', 'required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string'],
            'carga_horaria' => ['sometimes', 'required', 'integer', 'min:1'],
            'categoria' => ['sometimes', 'required', 'string', 'in:EVENTO,CURSO'],
            // Modalidade: so as escolhiveis, mas curso antigo ONLINE pode manter
            // ONLINE (so nao pode mudar para ele).
            'tipo' => ['sometimes', 'required', 'string', Rule::enum(TipoTreinamento::class)->only($this->tiposAceitos())],
            'publico_alvo' => ['sometimes', 'required', 'string', 'in:SERVIDORES,CIDADAOS'],
            'inscricao_aprovacao_automatica' => ['boolean'],
            'instrutor' => ['nullable', 'string', 'max:255'],
            'local' => ['nullable', 'string', 'max:255'],
            'data_inicio' => ['nullable', 'date'],
            'data_fim' => ['nullable', 'date', 'after_or_equal:data_inicio'],
            'hora_inicio' => ['nullable', 'date_format:H:i'],
            'numero_vagas' => ['nullable', 'integer', 'min:1'],
            'percentual_frequencia_minimo' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'presenca_autoconfirmavel' => ['nullable', 'boolean'],
            // Turmas com periodo e tutor definidos (categoria "Cursos com tutoria").
            'com_tutoria' => ['boolean'],
            // Municipio de realizacao (alimenta o painel de indicadores). A tabela
            // municipios fica no banco sdc (conexao padrao), nao no do treinamento.
            'curso_id' => $this->regraDoCurso(),
            'municipio_id' => ['nullable', 'integer', Rule::exists('municipios', 'id')->where('uf', 'MG')],
        ];
    }

    /** @return list<TipoTreinamento> */
    private function tiposAceitos(): array
    {
        $tipos = TipoTreinamento::escolhiveis();
        $atual = Treinamento::query()->find((int) $this->route('id'))?->tipo;

        return $atual === TipoTreinamento::ONLINE ? [...$tipos, TipoTreinamento::ONLINE] : $tipos;
    }

    /**
     * Turma antiga (sem curso) aceita null ate ser vinculada; turma que ja tem
     * curso exige um. O curso atual continua valido mesmo se foi inativado.
     * EAD: nao pode ir para curso que ja tem outro EAD, e o curso de um EAD que
     * tem versoes (versao > 1 ou origem de outra) e imutavel.
     */
    private function regraDoCurso(): array
    {
        $treinamento = Treinamento::query()->find((int) $this->route('id'));
        $atual = $treinamento?->curso_id;
        $tipo = (string) ($this->input('tipo') ?? $treinamento?->tipo?->value);
        $ehEad = $tipo === TipoTreinamento::EAD->value;

        $regras = [
            $atual === null ? 'nullable' : 'required',
            'integer',
            Rule::exists(config('database.treinamento_connection').'.treinamento.cursos', 'id')
                ->where(fn ($q) => $q->whereNull('deleted_at')
                    ->where(fn ($w) => $w->where('ativo', true)->orWhere('id', $atual ?? 0))),
        ];

        if ($ehEad) {
            $regras[] = new CursoSemOutroEad($treinamento?->id, $atual);
        }

        if ($treinamento !== null && $atual !== null && $this->temVersoes($treinamento)) {
            $regras[] = function (string $attribute, mixed $value, \Closure $fail) use ($atual): void {
                if ((int) $value !== (int) $atual) {
                    $fail('O curso de um EAD que tem versoes nao pode ser trocado.');
                }
            };
        }

        return $regras;
    }

    private function temVersoes(Treinamento $treinamento): bool
    {
        return $treinamento->tipo === TipoTreinamento::EAD
            && ($treinamento->versao > 1 || Treinamento::query()->where('versao_origem_id', $treinamento->id)->exists());
    }
}
