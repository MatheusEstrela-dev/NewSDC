<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento\Concerns;

use App\Models\User;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\TurmaService;
use Illuminate\Support\Str;

/**
 * Cenarios de turma dos testes da issue #88 (criar, paralelo, pausa). Usado por
 * classes que estendem TreinamentoGestorTestCase.
 */
trait CursoComTurmas
{
    /**
     * EAD com tutoria (a unica oferta com varias turmas), publicado por padrao.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function cursoComTutoria(array $overrides = [], bool $publicado = true): Treinamento
    {
        $curso = $this->criarCursoEad(array_merge(['com_tutoria' => true], $overrides));

        if ($publicado) {
            $curso->publicarNoPortal();
        }

        return $curso->refresh();
    }

    /**
     * Turma extra gravada direto, sem as regras do TurmaService: monta o cenario ou
     * imita dado antigo (turmas ja sobrepostas).
     *
     * @param  array<string, mixed>  $extra
     */
    protected function turmaGravada(Treinamento $curso, ?string $inicio, ?string $fim, array $extra = []): Turma
    {
        return Turma::create(array_merge([
            'treinamento_id' => $curso->id,
            'nome' => 'Turma '.Str::upper(Str::random(4)),
            'padrao' => false,
            'aulas_inicio' => $inicio,
            'aulas_fim' => $fim,
        ], $extra));
    }

    protected function turmaPadrao(Treinamento $curso): Turma
    {
        return app(TurmaService::class)->padraoDe($curso->fresh());
    }

    /** Data relativa a hoje, no formato do formulario. */
    protected function dia(int $dias): string
    {
        return today()->addDays($dias)->toDateString();
    }

    protected function gestor(): User
    {
        return $this->usuarioComCargo('manager');
    }

    protected function aluno(): User
    {
        return $this->usuarioComPermissoes(['treinamento.cursos.view']);
    }
}
