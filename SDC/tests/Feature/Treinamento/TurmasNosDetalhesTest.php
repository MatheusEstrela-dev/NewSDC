<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Modules\Treinamento\Services\TurmaService;
use Tests\Feature\Treinamento\Concerns\CursoComTurmas;

/**
 * Aba Turmas dos detalhes do curso (issue #88): o aluno ve as turmas da versao, com
 * situacao, datas e vagas, antes de se inscrever; o gestor ve tambem as canceladas e
 * o "Gerenciar turmas", que abre a Gestao na secao das turmas.
 */
class TurmasNosDetalhesTest extends TreinamentoGestorTestCase
{
    use CursoComTurmas;

    public function test_gestor_ve_todas_as_turmas_e_o_link_de_gerenciar(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(10)]);
        $this->turmaGravada($curso, $this->dia(20), $this->dia(30), ['nome' => 'Turma 2']);
        $cancelada = $this->turmaGravada($curso, $this->dia(40), $this->dia(50), ['nome' => 'Turma 3']);
        app(TurmaService::class)->cancelar($cancelada, $this->gestor());
        app(TurmaService::class)->criar($curso->fresh(), ['nome' => 'Turma 4'], $this->gestor());
        $this->logarComo($this->gestor());

        $this->get(route('treinamentos.show', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('planejamento.turmas_url', route('treinamentos.professor.gestao', $curso->id).'#turmas')
                ->has('turmas', 4)
                ->where('turmas.1.nome', 'Turma 2')
                ->where('turmas.2.cancelada', true)
                ->where('turmas.3.situacao', 'SEM_DATAS')
                ->missing('turmas.0.pode_cancelar'));
    }

    public function test_aluno_ve_as_turmas_sem_as_canceladas_e_sem_o_link(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(10)]);
        $this->turmaGravada($curso, $this->dia(20), $this->dia(30), ['nome' => 'Turma 2']);
        $cancelada = $this->turmaGravada($curso, $this->dia(40), $this->dia(50), ['nome' => 'Turma 3']);
        app(TurmaService::class)->cancelar($cancelada, $this->gestor());
        $this->logarComo($this->aluno());

        $this->get(route('treinamentos.show', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('planejamento.turmas_url', null)
                ->has('turmas', 2)
                ->where('turmas.0.situacao', 'INSCRICOES_ABERTAS')
                ->where('turmas.1.nome', 'Turma 2'));
    }

    public function test_oferta_de_turma_unica_nao_tem_a_aba(): void
    {
        $curso = $this->criarCurso(['modalidade' => \App\Modules\Treinamento\Enums\ModalidadeTreinamento::PRESENCIAL->value]);
        $this->logarComo($this->gestor());

        $this->get(route('treinamentos.show', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('turmas', []));
    }
}
