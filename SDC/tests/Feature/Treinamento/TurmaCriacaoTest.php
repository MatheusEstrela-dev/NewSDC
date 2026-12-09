<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Enums\TipoEventoCurso;
use App\Modules\Treinamento\Models\CursoEvento;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\InscricaoService;
use App\Modules\Treinamento\Services\TurmaService;
use DomainException;
use Tests\Feature\Treinamento\Concerns\CursoComTurmas;

/**
 * Issue #88, regra 6: turma nova (2..N) so com o curso publicado e ativo, e o
 * botao "Nova turma" diz por que nao cria. Bug junto: a turma criada depois que o
 * agendador encerrou o curso pela data reabre o curso na hora, senao ela nasceria
 * sem inscricao ate a proxima rodada. Encerramento do gestor nao reabre.
 */
class TurmaCriacaoTest extends TreinamentoGestorTestCase
{
    use CursoComTurmas;

    public function test_curso_nao_publicado_nao_recebe_turma_nova_e_a_tela_diz_o_motivo(): void
    {
        $curso = $this->cursoComTutoria(publicado: false);
        $this->logarComo($this->gestor());

        $this->post(route('treinamentos.gestor.turmas.store', $curso->id), $this->dadosDaTurma(5, 15))
            ->assertRedirect()
            ->assertSessionHas('error', 'Publique o curso para criar novas turmas.');

        $this->assertSame(1, Turma::query()->where('treinamento_id', $curso->id)->count(), 'So a Turma 1, criada pelo banco.');

        $this->get(route('treinamentos.professor.gestao', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('turmas_config.admite_varias', true)
                ->where('turmas_config.pode_criar', false)
                ->where('turmas_config.motivo_nao_cria', 'Publique o curso para criar novas turmas.'));
    }

    public function test_depois_da_publicacao_o_gestor_cria_a_turma(): void
    {
        $curso = $this->cursoComTutoria();
        $this->logarComo($this->gestor());

        $this->get(route('treinamentos.professor.gestao', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('turmas_config.pode_criar', true)
                ->where('turmas_config.motivo_nao_cria', null));

        $this->post(route('treinamentos.gestor.turmas.store', $curso->id), $this->dadosDaTurma(5, 15))
            ->assertRedirect()
            ->assertSessionHas('success', 'Turma criada.');

        $turma = Turma::query()->where('treinamento_id', $curso->id)->where('padrao', false)->sole();
        $this->assertSame($this->dia(5), $turma->aulas_inicio->toDateString());
        $this->assertSame('Turma 2', $turma->nome);
    }

    public function test_curso_concluido_nao_recebe_turma_nova(): void
    {
        $curso = $this->cursoComTutoria(['status' => StatusTreinamento::CONCLUIDO->value]);

        $this->assertSame('Curso concluído não recebe novas turmas.', app(TurmaService::class)->motivoParaNaoCriar($curso));
        $this->assertRecusa('Curso concluído não recebe novas turmas.', fn () => app(TurmaService::class)
            ->criar($curso, $this->dadosDaTurma(5, 15), $this->gestor()));
    }

    public function test_curso_cancelado_nao_recebe_turma_nova(): void
    {
        $curso = $this->cursoComTutoria(['status' => StatusTreinamento::CANCELADO->value]);

        $this->assertRecusa('Curso cancelado não recebe novas turmas.', fn () => app(TurmaService::class)
            ->criar($curso, $this->dadosDaTurma(5, 15), $this->gestor()));
    }

    /** Issue #88: quem define o fluxo e a modalidade; a tutoria so acrescenta o tutor. */
    public function test_ead_sem_tutoria_tambem_cria_turma(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => false]);
        $curso->publicarNoPortal();
        $this->logarComo($this->gestor());

        $this->get(route('treinamentos.professor.gestao', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('turmas_config.admite_varias', true)
                ->where('turmas_config.pode_criar', true));

        $turma = app(TurmaService::class)->criar($curso->refresh(), $this->dadosDaTurma(5, 15), $this->gestor());
        $this->assertSame('Turma 2', $turma->nome);
    }

    public function test_presencial_continua_com_turma_unica(): void
    {
        $curso = $this->criarCurso(['modalidade' => \App\Modules\Treinamento\Enums\ModalidadeTreinamento::PRESENCIAL->value]);
        $curso->publicarNoPortal();

        $this->assertRecusa('Só cursos EAD têm várias turmas.', fn () => app(TurmaService::class)
            ->criar($curso->refresh(), $this->dadosDaTurma(5, 15), $this->gestor()));
    }

    public function test_turma_nova_reabre_o_curso_que_o_agendador_encerrou_pela_data(): void
    {
        $curso = $this->cursoComTutoria([
            'status' => StatusTreinamento::EM_ANDAMENTO->value,
            'data_inicio' => $this->dia(-20),
            'data_fim' => $this->dia(-10),
        ]);

        $this->artisan('treinamento:encerrar-vencidos')->assertSuccessful();
        $curso->refresh();
        $this->assertNotNull($curso->encerrado_em, 'O agendador encerrou pela data.');
        $this->assertNull($curso->encerrado_por);

        $turma = app(TurmaService::class)->criar($curso, $this->dadosDaTurma(5, 15), $this->gestor());

        $this->assertNull($curso->encerrado_em, 'A instancia em maos ja sai reaberta.');
        $this->assertNull($curso->fresh()->encerrado_em);
        $this->assertFalse($curso->fresh()->estaEncerrado());

        // Sem a reabertura, o aluno ouviria "Este curso está encerrado" ate a proxima rodada.
        $inscricao = app(InscricaoService::class)->inscrever($curso->fresh(), $this->aluno(), null, null, (int) $turma->id);
        $this->assertSame((int) $turma->id, (int) $inscricao->turma_id);

        $evento = CursoEvento::query()->where('treinamento_id', $curso->id)->where('tipo', TipoEventoCurso::TURMA_CRIADA->value)->sole();
        $this->assertTrue($evento->dados['curso_reaberto']);
        $this->assertStringContainsString('encerrado pela data, foi reaberto', $evento->descricao);

        // A proxima rodada do agendador nao fecha de novo: a turma nova ainda nao terminou.
        $this->artisan('treinamento:encerrar-vencidos')->assertSuccessful();
        $this->assertNull($curso->fresh()->encerrado_em);
    }

    public function test_encerramento_do_gestor_nao_reabre(): void
    {
        $curso = $this->cursoComTutoria([
            'status' => StatusTreinamento::EM_ANDAMENTO->value,
            'data_inicio' => $this->dia(-20),
            'data_fim' => $this->dia(-10),
        ]);
        $gestor = $this->gestor();
        Treinamento::query()->whereKey($curso->id)->update(['encerrado_em' => now()->subDay(), 'encerrado_por' => $gestor->id]);

        app(TurmaService::class)->criar($curso->fresh(), $this->dadosDaTurma(5, 15), $gestor);

        $this->assertNotNull($curso->fresh()->encerrado_em);
        $this->assertSame((int) $gestor->id, (int) $curso->fresh()->encerrado_por);
    }

    public function test_turma_que_ja_terminou_nao_reabre_o_curso(): void
    {
        $curso = $this->cursoComTutoria([
            'status' => StatusTreinamento::EM_ANDAMENTO->value,
            'data_inicio' => $this->dia(-20),
            'data_fim' => $this->dia(-10),
        ]);
        Treinamento::query()->whereKey($curso->id)->update(['encerrado_em' => now()->subDay(), 'encerrado_por' => null]);

        app(TurmaService::class)->criar($curso->fresh(), $this->dadosDaTurma(-9, -5), $this->gestor());

        $this->assertNotNull($curso->fresh()->encerrado_em);
    }

    /** @return array<string, string> */
    private function dadosDaTurma(int $inicio, int $fim): array
    {
        return ['aulas_inicio' => $this->dia($inicio), 'aulas_fim' => $this->dia($fim)];
    }

    private function assertRecusa(string $mensagem, callable $acao): void
    {
        try {
            $acao();
            $this->fail('Esperava a recusa: '.$mensagem);
        } catch (DomainException $e) {
            $this->assertSame($mensagem, $e->getMessage());
        }
    }
}
