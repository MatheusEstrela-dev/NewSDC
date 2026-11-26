<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests;

use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Requests\Concerns\ValidaAcessoDoCurso;
use App\Modules\Treinamento\Requests\Concerns\ValidaClassificacaoDoCurso;
use App\Modules\Treinamento\Rules\CursoSemOutroEad;
use App\Modules\Treinamento\Services\CatalogoService;
use App\Modules\Treinamento\Services\ProfessorService;
use App\Modules\Treinamento\Services\TurmaService;
use App\Modules\Treinamento\Support\ClassificacaoDeOferta;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTreinamentoRequest extends FormRequest
{
    use ValidaAcessoDoCurso, ValidaClassificacaoDoCurso;

    private ?Treinamento $turma = null;

    public function authorize(): bool
    {
        return $this->user()?->can(ProfessorService::PERMISSAO_ADMIN) ?? false;
    }

    public function messages(): array
    {
        return $this->mensagensDeAcesso() + $this->mensagensDeClassificacao();
    }

    /**
     * "Com tutoria" so vale para EAD/online. Tipo e modalidade podem nao vir na
     * requisicao (sometimes): vale o que ja esta gravado. Ao virar presencial ou
     * evento, a opcao e zerada mesmo sem ser enviada.
     */
    protected function prepareForValidation(): void
    {
        $admite = ClassificacaoDeOferta::admiteTutoria(
            $this->has('tipo') ? TipoTreinamento::tryFrom((string) $this->input('tipo')) : $this->turma()?->tipo,
            $this->has('modalidade') ? ModalidadeTreinamento::tryFrom((string) $this->input('modalidade')) : $this->turma()?->modalidade,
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
            ...$this->regrasDeClassificacao(parcial: true, pastaAtual: $this->turma()?->pasta_id),
            // Modalidade: so as escolhiveis, mas curso antigo ONLINE pode manter
            // ONLINE (so nao pode mudar para ele).
            'modalidade' => ['sometimes', 'required', 'string', Rule::enum(ModalidadeTreinamento::class)->only($this->modalidadesAceitas()), $this->regraDeEadSemColisao()],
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
            // Turmas com periodo e tutor definidos (pasta "Cursos com tutoria").
            'com_tutoria' => ['boolean'],
            // Municipio de realizacao (alimenta o painel de indicadores). A tabela
            // municipios fica no banco sdc (conexao padrao), nao no do treinamento.
            'municipio_id' => ['nullable', 'integer', Rule::exists('municipios', 'id')->where('uf', 'MG')],
        ];
    }

    /**
     * Versao com turma extra ativa tem de continuar admitindo varias turmas: tirar a
     * tutoria (ou mudar tipo ou modalidade para algo que nao a admite) deixaria as
     * turmas extras sem lugar. Vale o que ja esta gravado para o que nao veio.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $versao = $this->turma();

            if ($versao === null) {
                return;
            }

            $continuaAdmitindo = ClassificacaoDeOferta::admiteVariasTurmas(
                $this->has('tipo') ? TipoTreinamento::tryFrom((string) $this->input('tipo')) : $versao->tipo,
                $this->has('modalidade') ? ModalidadeTreinamento::tryFrom((string) $this->input('modalidade')) : $versao->modalidade,
                $this->has('com_tutoria') ? $this->boolean('com_tutoria') : (bool) $versao->com_tutoria,
            );

            if (! $continuaAdmitindo && app(TurmaService::class)->temTurmasExtrasAtivas($versao)) {
                $validator->errors()->add('com_tutoria', 'Esta versão tem turmas extras ativas: cancele-as antes de tirar a tutoria.');
            }
        }];
    }

    /** @return list<ModalidadeTreinamento> */
    private function modalidadesAceitas(): array
    {
        $modalidades = ModalidadeTreinamento::escolhiveis();

        return $this->turma()?->modalidade === ModalidadeTreinamento::ONLINE
            ? [...$modalidades, ModalidadeTreinamento::ONLINE]
            : $modalidades;
    }

    /**
     * O curso do catalogo nao muda pelo formulario. Virar EAD numa turma cujo curso
     * ja tem outro EAD estouraria o indice unico: recusado aqui, em `modalidade`.
     * Turma que ja e EAD (as versoes dividem o curso) e turma sem curso passam.
     */
    private function regraDeEadSemColisao(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $turma = $this->turma();

            if ($value !== ModalidadeTreinamento::EAD->value
                || $turma === null
                || $turma->curso_id === null
                || $turma->modalidade === ModalidadeTreinamento::EAD) {
                return;
            }

            if (app(CatalogoService::class)->cursoTemEad((int) $turma->curso_id, (int) $turma->id)) {
                $fail(CursoSemOutroEad::MENSAGEM);
            }
        };
    }

    private function turma(): ?Treinamento
    {
        return $this->turma ??= Treinamento::query()->find((int) $this->route('id'));
    }
}
