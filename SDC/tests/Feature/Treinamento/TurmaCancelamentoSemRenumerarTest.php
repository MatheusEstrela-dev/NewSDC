<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\TurmaService;
use Tests\Feature\Treinamento\Concerns\CursoComTurmas;

/**
 * Issue #88, regra 11: cancelar uma turma nao renumera as outras. A turma cancelada
 * continua contando na numeracao, entao as seguintes mantem o nome e a proxima turma
 * criada nao reaproveita o numero da cancelada.
 */
class TurmaCancelamentoSemRenumerarTest extends TreinamentoGestorTestCase
{
    use CursoComTurmas;

    public function test_cancelar_a_turma_do_meio_nao_renumera_as_outras(): void
    {
        $curso = $this->cursoPublicado();
        $turmas = app(TurmaService::class);
        $gestor = $this->gestor();

        $t2 = $turmas->criar($curso, $this->periodo(5, 10), $gestor);
        $t3 = $turmas->criar($curso->refresh(), $this->periodo(20, 25), $gestor);
        $this->assertSame(['Turma 2', 'Turma 3'], [$t2->nome, $t3->nome]);

        $turmas->cancelar($t2->refresh(), $gestor, 'Sem demanda.');

        $this->assertTrue($t2->refresh()->estaCancelada());
        $this->assertSame('Turma 2', $t2->nome);
        $this->assertSame('Turma 3', $t3->refresh()->nome);
        $this->assertSame(
            ['Turma 2', 'Turma 3'],
            Turma::query()->where('treinamento_id', $curso->id)->where('padrao', false)->orderBy('id')->pluck('nome')->all(),
        );
    }

    public function test_turma_nova_depois_do_cancelamento_nao_reaproveita_o_numero(): void
    {
        $curso = $this->cursoPublicado();
        $turmas = app(TurmaService::class);
        $gestor = $this->gestor();

        $t2 = $turmas->criar($curso, $this->periodo(5, 10), $gestor);
        $turmas->criar($curso->refresh(), $this->periodo(20, 25), $gestor);
        $turmas->cancelar($t2->refresh(), $gestor);

        $t4 = $turmas->criar($curso->refresh(), $this->periodo(40, 45), $gestor);

        $this->assertSame('Turma 4', $t4->nome);
        $this->assertSame(1, Turma::query()->where('treinamento_id', $curso->id)->where('nome', 'Turma 2')->count());
    }

    public function test_cancelar_a_ultima_turma_tambem_nao_libera_o_numero(): void
    {
        $curso = $this->cursoPublicado();
        $turmas = app(TurmaService::class);
        $gestor = $this->gestor();

        $t2 = $turmas->criar($curso, $this->periodo(5, 10), $gestor);
        $turmas->cancelar($t2->refresh(), $gestor);

        $this->assertSame('Turma 3', $turmas->criar($curso->refresh(), $this->periodo(20, 25), $gestor)->nome);
    }

    public function test_cancelamento_guarda_quem_quando_e_o_motivo_sem_apagar_a_turma(): void
    {
        $curso = $this->cursoPublicado();
        $turmas = app(TurmaService::class);
        $gestor = $this->gestor();

        $t2 = $turmas->criar($curso, $this->periodo(5, 10), $gestor);
        $turmas->cancelar($t2->refresh(), $gestor, '  Sem demanda.  ');

        $cancelada = Turma::query()->findOrFail($t2->id);
        $this->assertNotNull($cancelada->cancelada_em);
        $this->assertSame((int) $gestor->getKey(), (int) $cancelada->cancelada_por);
        $this->assertSame('Sem demanda.', $cancelada->cancelamento_motivo);
    }

    private function cursoPublicado(): Treinamento
    {
        $curso = $this->criarCursoEad(['com_tutoria' => false]);
        $curso->publicarNoPortal();

        return $curso->refresh();
    }

    /** @return array<string, string> */
    private function periodo(int $inicio, int $fim): array
    {
        return ['aulas_inicio' => $this->dia($inicio), 'aulas_fim' => $this->dia($fim)];
    }
}
