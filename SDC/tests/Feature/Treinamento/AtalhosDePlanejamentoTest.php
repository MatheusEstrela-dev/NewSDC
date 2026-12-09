<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Modules\Treinamento\Models\Treinamento;
use Illuminate\Support\Str;

/**
 * Atalhos do cartao lateral dos detalhes do curso ("Estrutura do conteudo" e "Cronograma das
 * turmas"): cada url so vem para quem passa nas regras da rota de destino, e o cronograma
 * abre a Gestao ja na ancora do calendario (a da area do curso, para quem a abre, no EAD e no
 * presencial). Cobre tambem o que a tela fazia antes com a designacao do professor (404 do EAD
 * nao publicado e o motivo sem inscricao).
 */
class AtalhosDePlanejamentoTest extends TreinamentoGestorTestCase
{
    public function test_gestor_no_ead_com_tutoria_recebe_conteudo_e_a_gestao_da_area_do_professor(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => true]);
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->assertAtalhos(
            $curso,
            route('treinamentos.professor.conteudo', $curso->id),
            route('treinamentos.professor.gestao', $curso->id).'#cronograma',
        );
        $this->get(route('treinamentos.professor.conteudo', $curso->id))->assertOk();
        $this->get(route('treinamentos.professor.gestao', $curso->id))->assertOk();
    }

    /** Sem tutoria o EAD tambem tem turmas com datas: o cronograma vale igual. */
    public function test_ead_sem_tutoria_tambem_tem_cronograma(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => false]);
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->assertAtalhos(
            $curso,
            route('treinamentos.professor.conteudo', $curso->id),
            route('treinamentos.professor.gestao', $curso->id).'#cronograma',
        );
    }

    public function test_presencial_para_quem_abre_a_area_recebe_conteudo_e_a_gestao_da_area(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->assertAtalhos(
            $curso,
            route('treinamentos.professor.conteudo', $curso->id),
            route('treinamentos.professor.gestao', $curso->id).'#cronograma',
        );
        $this->get(route('treinamentos.professor.conteudo', $curso->id))->assertOk();
        $this->get(route('treinamentos.professor.gestao', $curso->id))->assertOk();
    }

    public function test_presencial_para_quem_so_tem_a_gestao_vai_para_a_gestao_avulsa_sem_conteudo(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.gestor.acessar']));

        $this->assertAtalhos($curso, null, route('treinamentos.gestor.show', $curso->id).'#cronograma');
        $this->get(route('treinamentos.gestor.show', $curso->id))->assertOk();
    }

    /** Fora do EAD a area do curso e de quem edita cursos: o acesso de professor sozinho nao a abre. */
    public function test_presencial_para_professor_sem_cursos_edit_nao_tem_conteudo(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.professor.acessar']));

        $this->assertAtalhos($curso, null, null);
        $this->get(route('treinamentos.professor.conteudo', $curso->id))->assertForbidden();
    }

    public function test_professor_designado_sem_gestao_so_recebe_o_conteudo(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => true]);
        $professor = $this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.professor.acessar']);
        $this->designarProfessor($curso, $professor);
        $this->logarComo($professor);

        $this->assertAtalhos($curso, route('treinamentos.professor.conteudo', $curso->id), null);
        $this->get(route('treinamentos.professor.conteudo', $curso->id))->assertOk();
    }

    public function test_professor_designado_com_gestao_vai_para_a_gestao_da_area_do_professor(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => true]);
        $professor = $this->usuarioComPermissoes([
            'treinamento.cursos.view', 'treinamento.professor.acessar', 'treinamento.gestor.acessar',
        ]);
        $this->designarProfessor($curso, $professor);
        $this->logarComo($professor);

        $this->assertAtalhos(
            $curso,
            route('treinamentos.professor.conteudo', $curso->id),
            route('treinamentos.professor.gestao', $curso->id).'#cronograma',
        );
        $this->get(route('treinamentos.professor.gestao', $curso->id))->assertOk();
    }

    /** A Gestao de um EAD e a da area do curso: sem abrir a area, nao ha atalho. */
    public function test_quem_tem_gestao_mas_nao_abre_a_area_do_professor_nao_recebe_atalho_no_ead(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => true]);
        $this->logarComo($this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.gestor.acessar']));

        $this->assertAtalhos($curso, null, null);
    }

    public function test_professor_nao_designado_nao_recebe_atalho(): void
    {
        $curso = $this->criarCursoEad($this->publicado(['com_tutoria' => true]));
        $this->logarComo($this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.professor.acessar']));

        $this->assertAtalhos($curso, null, null);
        $this->get(route('treinamentos.professor.conteudo', $curso->id))->assertForbidden();
    }

    public function test_quem_so_ve_cursos_nao_recebe_atalho(): void
    {
        $curso = $this->criarCursoEad($this->publicado(['com_tutoria' => true]));
        $this->logarComo($this->usuarioComPermissoes(['treinamento.cursos.view']));

        $this->assertAtalhos($curso, null, null);
    }

    public function test_ead_nao_publicado_continua_404_para_quem_nao_gerencia_nem_leciona(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => true]);
        $this->logarComo($this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.professor.acessar']));

        $this->get(route('treinamentos.show', $curso->id))->assertNotFound();
    }

    public function test_professor_designado_continua_sem_poder_se_inscrever(): void
    {
        $curso = $this->criarCursoEad($this->publicado(['com_tutoria' => true]));
        $professor = $this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.professor.acessar']);
        $this->designarProfessor($curso, $professor);
        $this->logarComo($professor);

        $this->get(route('treinamentos.show', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('pode_se_inscrever', false)
                ->where('motivo_sem_inscricao', 'Professor do curso não pode se inscrever como aluno.'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function publicado(array $overrides = []): array
    {
        return array_merge(['publicado_em' => now(), 'link_publico_slug' => 'atalhos-'.Str::lower(Str::random(10))], $overrides);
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
