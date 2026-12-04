<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Models\User;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Enums\StatusCertificado;
use App\Modules\Treinamento\Enums\StatusFrequencia;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\Certificado;
use App\Modules\Treinamento\Models\Frequencia;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\ArquivoCursoService;
use App\Modules\Treinamento\Support\CartoesDaGestao;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Issue #88: o curso presencial abre a area do curso como o EAD. O Conteudo monta a grade (as
 * pastas sao as aulas da chamada) e a Gestao e a da area; prova, correcoes, previa, capa e o
 * publicar do conteudo continuam so do EAD. A chamada lista as pastas, a frequencia conta sobre
 * elas e a conclusao (curso concluido + frequencia + avaliacao) emite o certificado.
 */
class AreaDoCursoPresencialTest extends TreinamentoGestorTestCase
{
    // ─── Acesso a area ──────────────────────────────────────────────────────

    public function test_quem_edita_cursos_abre_conteudo_e_gestao_da_area_no_presencial(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->get(route('treinamentos.professor.conteudo', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Treinamento/Professor/Conteudo')
                ->where('curso.ead', false)
                ->where('curso.area_do_curso', true)
                ->where('curso.tipos_de_item', [TipoItem::PDF->value, TipoItem::VIDEO->value]));

        $this->get(route('treinamentos.professor.gestao', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Treinamento/Professor/Gestao')
                ->where('curso.ead', false)
                ->where('curso.area_do_curso', true));
    }

    public function test_semipresencial_e_online_tambem_abrem_a_grade(): void
    {
        $this->logarComo($this->usuarioComCargo('manager'));

        foreach ([ModalidadeTreinamento::SEMI_PRESENCIAL, ModalidadeTreinamento::ONLINE] as $modalidade) {
            $curso = $this->criarCurso(['modalidade' => $modalidade->value]);

            $this->get(route('treinamentos.professor.conteudo', $curso->id))->assertOk();
        }
    }

    public function test_o_que_e_da_sala_do_ead_continua_404_no_presencial(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComCargo('manager'));

        foreach (['alunos', 'correcoes', 'previa', 'provas'] as $tela) {
            $this->get(route("treinamentos.professor.{$tela}", $curso->id))->assertNotFound();
        }

        $this->post(route('treinamentos.professor.publicar', $curso->id))->assertNotFound();
        $this->delete(route('treinamentos.professor.capa.destroy', $curso->id))->assertNotFound();
    }

    public function test_professor_sem_cursos_edit_nao_abre_a_area_do_presencial_nem_designado(): void
    {
        $curso = $this->criarCurso();
        $professor = $this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.professor.acessar']);
        // Designacao que sobrou de quando o curso era EAD: fora do EAD ela nao abre a area.
        $this->designarProfessor($curso, $professor);
        $this->logarComo($professor);

        $this->get(route('treinamentos.professor.conteudo', $curso->id))->assertForbidden();
        $this->post(route('treinamentos.professor.pastas.store', $curso->id), ['titulo' => 'Aula 1'])->assertForbidden();
    }

    public function test_designacao_de_professor_segue_so_no_ead(): void
    {
        $curso = $this->criarCurso();
        $candidato = $this->usuarioComPermissoes(['treinamento.professor.acessar']);
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->post(route('treinamentos.professores.store', $curso->id), ['user_id' => $candidato->id])
            ->assertSessionHasErrors();

        $this->assertFalse($curso->professores()->exists());
    }

    // ─── Itens da grade ─────────────────────────────────────────────────────

    public function test_presencial_nao_aceita_prova_nem_projeto(): void
    {
        $curso = $this->criarCurso();
        $aula = Modulo::create(['treinamento_id' => $curso->id, 'titulo' => 'Aula 1', 'ordem' => 1, 'carga_horaria' => 2]);
        $this->logarComo($this->usuarioComCargo('manager'));

        foreach ([TipoItem::PROVA, TipoItem::PROJETO] as $tipo) {
            $this->post(route('treinamentos.professor.itens.store', [$curso->id, $aula->id]), [
                'tipo' => $tipo->value,
                'titulo' => 'Item '.$tipo->value,
                'carga_horaria_minutos' => 30,
                'obrigatorio' => true,
            ])->assertSessionHasErrors('tipo');
        }

        $this->assertSame(0, ModuloItem::query()->where('modulo_id', $aula->id)->count());
    }

    public function test_presencial_aceita_material_em_pdf_e_video(): void
    {
        Storage::fake(ArquivoCursoService::DISK);
        $curso = $this->criarCurso();
        $aula = Modulo::create(['treinamento_id' => $curso->id, 'titulo' => 'Aula 1', 'ordem' => 1, 'carga_horaria' => 2]);
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->post(route('treinamentos.professor.itens.store', [$curso->id, $aula->id]), [
            'tipo' => TipoItem::PDF->value,
            'titulo' => 'Apostila da aula',
            'carga_horaria_minutos' => 30,
            'obrigatorio' => false,
            'total_paginas' => 3,
            'arquivo' => UploadedFile::fake()->create('apostila.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->post(route('treinamentos.professor.itens.store', [$curso->id, $aula->id]), [
            'tipo' => TipoItem::VIDEO->value,
            'titulo' => 'Video de apoio',
            'carga_horaria_minutos' => 15,
            'obrigatorio' => false,
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            [TipoItem::PDF, TipoItem::VIDEO],
            ModuloItem::query()->where('modulo_id', $aula->id)->get()->pluck('tipo')->all(),
        );

        $pdf = ModuloItem::query()->where('modulo_id', $aula->id)->where('tipo', TipoItem::PDF->value)->sole();
        $this->get(route('treinamentos.professor.itens.arquivo', [$curso->id, $pdf->id]))->assertOk();
    }

    public function test_ead_continua_aceitando_projeto(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => true]);
        $pasta = Modulo::create(['treinamento_id' => $curso->id, 'titulo' => 'Pasta 1', 'ordem' => 1, 'carga_horaria' => 2]);
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->post(route('treinamentos.professor.itens.store', [$curso->id, $pasta->id]), [
            'tipo' => TipoItem::PROJETO->value,
            'titulo' => 'Projeto final',
            'carga_horaria_minutos' => 60,
            'obrigatorio' => true,
        ])->assertSessionHasNoErrors();

        $this->assertTrue(ModuloItem::query()->where('modulo_id', $pasta->id)->where('tipo', TipoItem::PROJETO->value)->exists());
    }

    // ─── Ponta a ponta: pasta -> presenca -> frequencia -> certificado ──────

    public function test_presencial_de_ponta_a_ponta_da_pasta_ao_certificado(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComCargo('manager'));

        // 1. As aulas nascem no Conteudo da area.
        $this->post(route('treinamentos.professor.pastas.store', $curso->id), ['titulo' => 'Aula 1', 'carga_horaria' => 4])
            ->assertSessionHasNoErrors();
        $this->post(route('treinamentos.professor.pastas.store', $curso->id), ['titulo' => 'Aula 2', 'carga_horaria' => 4])
            ->assertSessionHasNoErrors();
        [$aula1, $aula2] = Modulo::query()->porTreinamento($curso->id)->ordenados()->get()->all();

        // 2. A chamada lista as pastas, na ordem do Conteudo.
        $aluno = $this->usuarioComPermissoes(['treinamento.cursos.view']);
        $inscricao = $this->inscrever($curso, $aluno);

        $this->get(route('treinamentos.inscricoes.index', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Treinamento/Inscricoes/Index')
                ->where('treinamento.modulos.0.id', $aula1->id)
                ->where('treinamento.modulos.0.titulo', 'Aula 1')
                ->where('treinamento.modulos.1.id', $aula2->id)
                ->where('treinamento.conteudo_url', route('treinamentos.professor.conteudo', $curso->id)));

        // 3. Curso em andamento, presenca liberada e a chamada da primeira aula.
        $this->post(route('treinamentos.status', $curso->id), ['status' => StatusTreinamento::EM_ANDAMENTO->value])
            ->assertSessionHasNoErrors();
        $this->post(route('treinamentos.liberar-presenca', $curso->id))->assertSessionHasNoErrors();

        $this->postJson(route('treinamentos.presencas.manual'), ['inscricao_id' => $inscricao->id, 'modulo_id' => $aula1->id])
            ->assertOk();

        $this->assertSame(50.0, $inscricao->fresh()->calcularPercentualFrequencia());
        $this->assertFalse($inscricao->fresh()->estaAprovadoPorFrequencia());

        // 4. Segunda aula: 100% na lista de inscritos.
        $this->postJson(route('treinamentos.presencas.manual'), ['inscricao_id' => $inscricao->id, 'modulo_id' => $aula2->id])
            ->assertOk();

        $this->get(route('treinamentos.inscricoes.index', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('inscricoes.data.0.percentual_frequencia', 100));

        // 5. Concluir o curso nao emite sem a avaliacao; a avaliacao do aluno conclui e emite.
        $this->post(route('treinamentos.status', $curso->id), ['status' => StatusTreinamento::CONCLUIDO->value])
            ->assertSessionHasNoErrors();
        $this->assertNull($inscricao->fresh()->concluido_em);

        $this->logarComo($aluno);
        $this->post(route('treinamentos.aluno.avaliacao', $curso), [
            'nota' => 5,
            'nota_relevancia' => 5,
            'comentario' => 'A chamada por aula funcionou.',
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($inscricao->fresh()->concluido_em);
        $certificado = Certificado::query()->where('inscricao_id', $inscricao->id)->sole();
        $this->assertSame(StatusCertificado::GERADO, $certificado->status);
        $this->assertNotNull($certificado->codigo_verificacao);
    }

    public function test_chamada_sem_aulas_leva_quem_abre_a_area_ao_conteudo(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->get(route('treinamentos.inscricoes.index', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('treinamento.modulos', [])
                ->where('treinamento.conteudo_url', route('treinamentos.professor.conteudo', $curso->id)));

        $this->logarComo($this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.inscricoes.view', 'treinamento.presencas.registrar']));

        $this->get(route('treinamentos.inscricoes.index', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('treinamento.conteudo_url', null));
    }

    /**
     * A frequencia conta aulas distintas e ativas: a chamada da mesma aula em outro dia nao soma
     * de novo e a aula excluida da grade sai da conta (o percentual nunca passa de 100%).
     */
    public function test_frequencia_conta_cada_aula_ativa_uma_vez(): void
    {
        $curso = $this->criarCurso();
        $aula1 = Modulo::create(['treinamento_id' => $curso->id, 'titulo' => 'Aula 1', 'ordem' => 1, 'carga_horaria' => 2]);
        $aula2 = Modulo::create(['treinamento_id' => $curso->id, 'titulo' => 'Aula 2', 'ordem' => 2, 'carga_horaria' => 2]);
        $aluno = $this->usuarioComPermissoes(['treinamento.cursos.view']);
        $inscricao = $this->inscrever($curso, $aluno);

        foreach ([now()->subDay(), now()] as $dia) {
            Frequencia::create([
                'modulo_id' => $aula1->id,
                'inscricao_id' => $inscricao->id,
                'status' => StatusFrequencia::PRESENTE->value,
                'data_aula' => $dia->toDateString(),
            ]);
        }

        $this->assertSame(50.0, $inscricao->fresh()->calcularPercentualFrequencia());

        Inscricao::precarregarFrequencia([$lote = $inscricao->fresh()], $curso->fresh());
        $this->assertSame(50.0, $lote->calcularPercentualFrequencia());

        // Aula 1 sai da grade: sobra a Aula 2, sem presenca.
        $aula1->delete();
        $this->assertSame(0.0, $inscricao->fresh()->calcularPercentualFrequencia());
        $this->assertNotNull($aula2->fresh());
    }

    // ─── Gestao, Lista VIP e cartoes ────────────────────────────────────────

    public function test_gestao_avulsa_continua_para_quem_so_tem_a_gestao(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.gestor.acessar']));

        $this->get(route('treinamentos.gestor.show', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Treinamento/Gestao/Show')
                ->where('curso.area_do_curso', false));

        $this->get(route('treinamentos.professor.gestao', $curso->id))->assertForbidden();
    }

    public function test_gestao_avulsa_de_quem_abre_a_area_mostra_o_conteudo_no_menu(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->get(route('treinamentos.gestor.show', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('curso.area_do_curso', true));
    }

    public function test_lista_vip_volta_para_a_gestao_da_area_de_quem_a_abre(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->get(route('treinamentos.gestor.lista-vip', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('curso.area_do_curso', true)
                ->where('links.gestao', route('treinamentos.professor.gestao', $curso->id)));

        $this->logarComo($this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.gestor.acessar']));

        $this->get(route('treinamentos.gestor.lista-vip', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('curso.area_do_curso', false)
                ->where('links.gestao', route('treinamentos.gestor.show', $curso->id)));
    }

    public function test_cartao_do_presencial_leva_ao_conteudo_e_a_gestao_da_area(): void
    {
        $curso = $this->criarCurso();
        $ead = $this->criarCursoEad(['com_tutoria' => true]);
        // fresh(): o cartao le colunas com padrao do banco (modo de acesso, situacao).
        [$curso, $ead] = [$curso->fresh(), $ead->fresh()];
        $cartoes = app(CartoesDaGestao::class)->paraLista(collect([$curso, $ead]), $this->usuarioComCargo('manager'));

        $this->assertSame(route('treinamentos.professor.conteudo', $curso->id), $cartoes[$curso->id]['url_conteudo']);
        $this->assertSame(route('treinamentos.professor.gestao', $curso->id), $cartoes[$curso->id]['url_gestao']);
        $this->assertSame(route('treinamentos.professor.gestao', $ead->id), $cartoes[$ead->id]['url_gestao']);

        $soGestao = $this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.gestor.acessar']);
        $cartoes = app(CartoesDaGestao::class)->paraLista(collect([$curso, $ead]), $soGestao);

        $this->assertNull($cartoes[$curso->id]['url_conteudo']);
        $this->assertSame(route('treinamentos.gestor.show', $curso->id), $cartoes[$curso->id]['url_gestao']);
        $this->assertNull($cartoes[$ead->id]['url_gestao']);
    }

    // ─── Publicacao ─────────────────────────────────────────────────────────

    public function test_presencial_continua_publicando_pela_rota_do_curso(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->post(route('treinamentos.publicar', $curso->id))->assertSessionHasNoErrors();

        $this->assertTrue($curso->fresh()->estaPublicado());
    }

    private function inscrever(Treinamento $curso, User $aluno): Inscricao
    {
        return Inscricao::create([
            'treinamento_id' => $curso->id,
            'inscrito_type' => $aluno->getMorphClass(),
            'inscrito_id' => $aluno->getKey(),
            'status' => StatusInscricao::APROVADA->value,
            'data_inscricao' => now(),
            'data_aprovacao' => now(),
            'qr_code_token' => (string) Str::uuid(),
        ]);
    }
}
