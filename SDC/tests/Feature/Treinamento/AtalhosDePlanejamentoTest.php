<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Modules\Treinamento\Models\Treinamento;

/**
 * Atalhos do cartao lateral dos detalhes do curso ("Estrutura do conteudo" e "Cronograma das
 * turmas"): cada url so vem para quem passa nas regras da rota de destino, e o cronograma
 * abre a Gestao ja na ancora do calendario.
 */
class AtalhosDePlanejamentoTest extends TreinamentoGestorTestCase
{
    public function test_gestor_no_ead_recebe_conteudo_e_a_gestao_da_area_do_professor(): void
    {
        $curso = $this->criarCursoEad();
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->assertAtalhos(
            $curso,
            route('treinamentos.professor.conteudo', $curso->id),
            route('treinamentos.professor.gestao', $curso->id).'#cronograma',
        );
        $this->get(route('treinamentos.professor.conteudo', $curso->id))->assertOk();
        $this->get(route('treinamentos.professor.gestao', $curso->id))->assertOk();
    }

    public function test_curso_que_nao_e_ead_nao_tem_conteudo_e_o_cronograma_vai_para_a_gestao_avulsa(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->assertAtalhos($curso, null, route('treinamentos.gestor.show', $curso->id).'#cronograma');
    }

    public function test_professor_designado_sem_gestao_so_recebe_o_conteudo(): void
    {
        $curso = $this->criarCursoEad();
        $professor = $this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.professor.acessar']);
        $this->designarProfessor($curso, $professor);
        $this->logarComo($professor);

        $this->assertAtalhos($curso, route('treinamentos.professor.conteudo', $curso->id), null);
    }

    public function test_quem_so_le_a_gestao_e_nao_leciona_recebe_o_cronograma_na_gestao_avulsa(): void
    {
        $curso = $this->criarCursoEad(['publicado_em' => now()]);
        $this->logarComo($this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.gestor.acessar']));

        $this->assertAtalhos($curso, null, route('treinamentos.gestor.show', $curso->id).'#cronograma');
        $this->get(route('treinamentos.gestor.show', $curso->id))->assertOk();
    }

    private function assertAtalhos(Treinamento $curso, ?string $conteudo, ?string $cronograma): void
    {
        $this->get(route('treinamentos.show', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Treinamento/TreinamentoShow')
                ->where('planejamento.conteudo_url', $conteudo)
                ->where('planejamento.cronograma_url', $cronograma));
    }
}
