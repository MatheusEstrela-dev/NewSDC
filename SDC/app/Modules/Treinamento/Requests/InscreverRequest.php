<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests;

use App\Modules\Treinamento\Enums\Sexo;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Support\VisibilidadeDoCurso;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Inscricao (servidor e cidadao). Quem pode se inscrever e decidido pelo
 * middleware da rota e pelas regras do InscricaoService; aqui so se valida o
 * sexo e a data de nascimento, ambos opcionais ("Prefiro nao informar" chega
 * como vazio e vira null).
 *
 * A regra de visibilidade do curso roda no authorize(), ANTES da validacao:
 * quem nao pode ver o curso recebe 404 mesmo com dados invalidos, e o erro de
 * validacao nunca revela que o curso existe.
 */
class InscreverRequest extends FormRequest
{
    public function authorize(): bool
    {
        $portal = $this->route('slug') !== null;
        $pessoa = $portal ? Auth::guard('cidadao')->user() : $this->user();

        VisibilidadeDoCurso::exigir($this->cursoDaInscricao(), $pessoa);

        return true;
    }

    public function rules(): array
    {
        return [
            'sexo' => ['nullable', Rule::enum(Sexo::class)->only(Sexo::escolhiveis())],
            'data_nascimento' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'turma_id' => ['nullable', 'integer'],
        ];
    }

    /** Curso da rota: pelo binding (servidor) ou pelo slug publico (portal do cidadao). 404 se nao existe. */
    public function cursoDaInscricao(): Treinamento
    {
        $curso = $this->route('treinamento');

        if ($curso instanceof Treinamento) {
            return $curso;
        }

        return Treinamento::query()
            ->publicado()
            ->where('link_publico_slug', $this->route('slug'))
            ->firstOrFail();
    }

    public function sexo(): ?Sexo
    {
        return Sexo::tryFrom((string) $this->validated('sexo'));
    }

    /** Turma escolhida na inscricao (so vale em capacitacao com tutoria; o service decide). */
    public function turmaId(): ?int
    {
        $id = $this->validated('turma_id');

        return $id === null || $id === '' ? null : (int) $id;
    }

    public function dataNascimento(): ?string
    {
        return $this->validated('data_nascimento') ?: null;
    }
}
