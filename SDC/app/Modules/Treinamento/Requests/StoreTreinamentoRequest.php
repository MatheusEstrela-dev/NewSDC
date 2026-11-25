<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests;

use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Requests\Concerns\ValidaAcessoDoCurso;
use App\Modules\Treinamento\Requests\Concerns\ValidaClassificacaoDoCurso;
use App\Modules\Treinamento\Rules\CursoSemOutroEad;
use App\Modules\Treinamento\Services\CatalogoService;
use App\Modules\Treinamento\Support\ClassificacaoDeOferta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTreinamentoRequest extends FormRequest
{
    use ValidaAcessoDoCurso, ValidaClassificacaoDoCurso;

    public function authorize(): bool
    {
        return $this->user()?->can('treinamento.cursos.create') ?? false;
    }

    public function messages(): array
    {
        return $this->mensagensDeAcesso() + $this->mensagensDeClassificacao();
    }

    /** "Com tutoria" so vale para EAD/online: nos demais e gravado como false. */
    protected function prepareForValidation(): void
    {
        $admite = ClassificacaoDeOferta::admiteTutoria(
            TipoTreinamento::tryFrom((string) $this->input('tipo')),
            ModalidadeTreinamento::tryFrom((string) $this->input('modalidade')),
        );

        if (! $admite) {
            $this->merge(['com_tutoria' => false]);
        }
    }

    public function rules(): array
    {
        return [
            ...$this->regrasDeAcesso(),
            // EAD: o titulo liga a capacitacao ao curso do catalogo, que so pode ter um EAD.
            'titulo' => array_filter([
                'required',
                'string',
                'max:255',
                $this->input('modalidade') === ModalidadeTreinamento::EAD->value ? new CursoSemOutroEad(app(CatalogoService::class)) : null,
            ]),
            'descricao' => ['nullable', 'string'],
            'carga_horaria' => ['required', 'integer', 'min:1'],
            ...$this->regrasDeClassificacao(parcial: false),
            // Modalidade: so as escolhiveis (ONLINE e legado, igual ao EAD).
            'modalidade' => ['required', 'string', Rule::enum(ModalidadeTreinamento::class)->only(ModalidadeTreinamento::escolhiveis())],
            'publico_alvo' => ['required', 'string', 'in:SERVIDORES,CIDADAOS'],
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
}
