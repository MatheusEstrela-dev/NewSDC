<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Models\User;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Enums\SituacaoTurma;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Enums\TipoEventoCurso;
use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\CursoEvento;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\InscricaoService;
use App\Modules\Treinamento\Services\TrilhaService;
use App\Modules\Treinamento\Services\TurmaService;
use DomainException;
use Illuminate\Support\Str;
use Tests\Feature\Treinamento\Concerns\CursoComTurmas;

/**
 * Issue #88, regras 10 e 11: pausar a turma e o substatus ao lado do cancelar.
 * Reversivel (retomar), so antes de as aulas comecarem, inclusive na Turma 1, com
 * a permissao do cancelar. Pausada: sem inscricao nova, fora da grade do curso e
 * com a sala fechada mesmo depois da data de inicio. Fica no historico do curso.
 */
class TurmaPausaTest extends TreinamentoGestorTestCase
{
    use CursoComTurmas;

    private const MSG_INSCRICAO = 'Esta turma está pausada e não recebe inscrições no momento.';

    private const MSG_SO_ANTES = 'Só é possível pausar turma cujas aulas ainda não começaram.';

    public function test_gestor_pausa_e_retoma_a_turma_e_o_historico_registra(): void
    {
        $curso = $this->cursoComTutoria();
        $turma = $this->turmaGravada($curso, $this->dia(10), $this->dia(20), ['nome' => 'Turma de janeiro']);
        $gestor = $this->logarComo($this->gestor());

        $this->post(route('treinamentos.gestor.turmas.pausar', [$curso->id, $turma->id]))
            ->assertRedirect()
            ->assertSessionHas('success', 'Turma pausada.');

        $turma->refresh();
        $this->assertTrue($turma->estaPausada());
        $this->assertSame((int) $gestor->id, $turma->pausada_por);
        $this->assertSame(SituacaoTurma::PAUSADA, $turma->situacao());
        $this->assertTurmaNaGestao($curso, $turma, ['situacao' => 'PAUSADA', 'situacao_label' => 'Pausada', 'pausada' => true, 'pode_pausar' => false, 'pode_retomar' => true]);

        $pausa = CursoEvento::query()->where('treinamento_id', $curso->id)->where('tipo', TipoEventoCurso::TURMA_PAUSADA->value)->sole();
        $this->assertSame('Turma "Turma de janeiro" pausada.', $pausa->descricao);
        $this->assertSame((int) $gestor->id, (int) $pausa->autor_id);

        $this->post(route('treinamentos.gestor.turmas.retomar', [$curso->id, $turma->id]))
            ->assertRedirect()
            ->assertSessionHas('success', 'Turma retomada.');

        $turma->refresh();
        $this->assertFalse($turma->estaPausada());
        $this->assertNull($turma->pausada_por);
        $this->assertSame(SituacaoTurma::INSCRICOES_ABERTAS, $turma->situacao());
        $this->assertTurmaNaGestao($curso, $turma, ['situacao' => 'INSCRICOES_ABERTAS', 'pausada' => false, 'pode_pausar' => true, 'pode_retomar' => false]);
        $this->assertTrue(CursoEvento::query()->where('treinamento_id', $curso->id)->where('tipo', TipoEventoCurso::TURMA_RETOMADA->value)->exists());

        $this->get(route('treinamentos.professor.gestao', $curso->id))
            ->assertInertia(fn ($page) => $page
                ->where('historico.data.0.tipo_label', 'Turma retomada')
                ->where('historico.data.1.tipo_label', 'Turma pausada')
                ->where('historico.data.1.variant', 'warning'));
    }

    public function test_turma_1_tambem_pausa(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(3), 'data_fim' => $this->dia(9)]);
        $padrao = $this->turmaPadrao($curso);

        app(TurmaService::class)->pausar($padrao, $this->gestor());

        $this->assertSame(SituacaoTurma::PAUSADA, $padrao->fresh()->situacao());
    }

    public function test_so_pausa_antes_de_as_aulas_comecarem(): void
    {
        $curso = $this->cursoComTutoria();
        $servico = app(TurmaService::class);
        $gestor = $this->gestor();

        $hoje = $this->turmaGravada($curso, $this->dia(0), $this->dia(10));
        $this->assertRecusa(self::MSG_SO_ANTES, fn () => $servico->pausar($hoje, $gestor));

        // Turma sem inicio abre na hora: tambem ja comecou.
        $this->assertRecusa(self::MSG_SO_ANTES, fn () => $servico->pausar($this->turmaPadrao($curso), $gestor));

        // Agendada (inscricoes ainda nao abriram) pausa.
        $agendada = $this->turmaGravada($curso, $this->dia(20), $this->dia(30), ['inscricoes_inicio' => $this->dia(5)]);
        $this->assertSame(SituacaoTurma::AGENDADA, $agendada->situacao());
        $servico->pausar($agendada, $gestor);
        $this->assertTrue($agendada->fresh()->estaPausada());
    }

    /** Sem tutoria a turma segue o calendario como as demais: antes do inicio, pausa. */
    public function test_ead_sem_tutoria_pausa_antes_do_inicio(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => false, 'data_inicio' => $this->dia(5), 'data_fim' => $this->dia(10)]);

        $padrao = $this->turmaPadrao($curso);
        $this->assertTrue($padrao->podeSerPausada());
        app(TurmaService::class)->pausar($padrao, $this->gestor());
        $this->assertTrue($padrao->fresh()->estaPausada());
    }

    public function test_turma_padrao_sem_inicio_nao_pausa_porque_a_sala_abre_na_hora(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => false]);

        $padrao = $this->turmaPadrao($curso);
        $this->assertFalse($padrao->podeSerPausada());
        $this->assertRecusa(self::MSG_SO_ANTES, fn () => app(TurmaService::class)->pausar($padrao, $this->gestor()));
    }

    public function test_pausa_repetida_turma_cancelada_e_retomar_sem_pausa_sao_recusados(): void
    {
        $curso = $this->cursoComTutoria();
        $servico = app(TurmaService::class);
        $gestor = $this->gestor();

        $turma = $this->turmaGravada($curso, $this->dia(10), $this->dia(20));
        $this->assertRecusa('Esta turma não está pausada.', fn () => $servico->retomar($turma, $gestor));
        $servico->pausar($turma, $gestor);
        $this->assertRecusa('Esta turma já está pausada.', fn () => $servico->pausar($turma, $gestor));

        // Cancelar continua como esta, mesmo com a turma pausada; depois disso nada volta.
        $servico->cancelar($turma, $gestor);
        $this->assertSame(SituacaoTurma::CANCELADA, $turma->fresh()->situacao());
        $this->assertRecusa('Esta turma foi cancelada.', fn () => $servico->retomar($turma->fresh(), $gestor));

        $cancelada = $this->turmaGravada($curso, $this->dia(30), $this->dia(40));
        $servico->cancelar($cancelada, $gestor);
        $this->assertRecusa('Esta turma foi cancelada.', fn () => $servico->pausar($cancelada->fresh(), $gestor));
    }

    public function test_pausar_exige_a_permissao_do_cancelar_e_a_turma_do_curso(): void
    {
        $curso = $this->cursoComTutoria();
        $turma = $this->turmaGravada($curso, $this->dia(10), $this->dia(20));

        $this->logarComo($this->usuarioComPermissoes(['treinamento.gestor.acessar', 'treinamento.cursos.configurar']));
        $this->post(route('treinamentos.gestor.turmas.pausar', [$curso->id, $turma->id]))->assertForbidden();
        $this->post(route('treinamentos.gestor.turmas.retomar', [$curso->id, $turma->id]))->assertForbidden();

        $this->logarComo($this->gestor());
        $outro = $this->cursoComTutoria();
        $this->post(route('treinamentos.gestor.turmas.pausar', [$outro->id, $turma->id]))->assertNotFound();
        $this->assertFalse($turma->fresh()->estaPausada());
    }

    public function test_turma_pausada_nao_aceita_inscricao_e_volta_ao_retomar(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(5)]);
        $turma = $this->turmaGravada($curso, $this->dia(10), $this->dia(20), ['nome' => 'Turma 2']);
        $gestor = $this->gestor();
        app(TurmaService::class)->pausar($turma, $gestor);

        $this->assertRecusa(self::MSG_INSCRICAO, fn () => app(InscricaoService::class)
            ->inscrever($curso->fresh(), $this->aluno(), null, null, (int) $turma->id));
        $this->assertFalse(Inscricao::query()->where('turma_id', $turma->id)->exists());

        // Pela rota do aluno o motivo chega igual.
        $this->logarComo($this->aluno());
        $this->post(route('treinamentos.inscrever', $curso->id), ['turma_id' => $turma->id, 'sexo' => 'M', 'data_nascimento' => '1990-01-01'])
            ->assertSessionHasErrors(['inscricao' => self::MSG_INSCRICAO]);

        app(TurmaService::class)->retomar($turma, $gestor);

        $inscricao = app(InscricaoService::class)->inscrever($curso->fresh(), $this->aluno(), null, null, (int) $turma->id);
        $this->assertSame((int) $turma->id, (int) $inscricao->turma_id);
    }

    public function test_turma_unica_pausada_recusa_a_inscricao(): void
    {
        // Presencial: turma unica, a Turma 1, com calendario.
        $curso = $this->criarCurso(['modalidade' => ModalidadeTreinamento::PRESENCIAL->value, 'data_inicio' => $this->dia(10), 'data_fim' => $this->dia(12)]);
        app(TurmaService::class)->pausar($this->turmaPadrao($curso), $this->gestor());

        $this->assertFalse($curso->fresh()->podeReceberInscricao());
        $this->assertRecusa(self::MSG_INSCRICAO, fn () => app(InscricaoService::class)->inscrever($curso->fresh(), $this->aluno()));
    }

    public function test_grade_do_curso_nao_oferece_a_turma_pausada(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(5)]);
        $pausada = $this->turmaGravada($curso, $this->dia(10), $this->dia(20));
        $aberta = $this->turmaGravada($curso, $this->dia(20), $this->dia(30));
        app(TurmaService::class)->pausar($pausada, $this->gestor());

        $this->logarComo($this->aluno());
        $ids = collect($this->getJson(route('treinamentos.aluno.grade', $curso->id))->assertOk()->json('turmas'))->pluck('id')->all();

        $this->assertContains((int) $aberta->id, $ids);
        $this->assertNotContains((int) $pausada->id, $ids);
    }

    public function test_sala_nao_abre_com_a_turma_pausada_nem_quando_chega_a_data(): void
    {
        $curso = $this->cursoComTutoria();
        $turma = $this->turmaGravada($curso, $this->dia(3), $this->dia(30));
        $item = $this->itemObrigatorio($curso);
        $aluno = $this->aluno();
        $inscricao = $this->inscricaoAprovada($curso, $turma, $aluno);
        $gestor = $this->gestor();

        app(TurmaService::class)->pausar($turma, $gestor);

        // Passou a data de inicio: sem a pausa a sala ja estaria aberta.
        $this->travelTo(now()->addDays(5));
        $this->logarComo($aluno);

        $this->get(route('treinamentos.aluno.sala', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Treinamento/Aluno/SalaDeAula')
                ->where('turma.aguardando_inicio', true)
                ->where('turma.pausada', true)
                ->where('turma.mensagem_inicio', 'Turma pausada. A sala abre quando a turma for retomada.')
                ->where('estado.pastas.0.liberada', false));
        $this->assertFalse(app(TrilhaService::class)->itemLiberado($inscricao->fresh(), $item));
        $this->get(route('treinamentos.aluno.itens.arquivo', [$curso->id, $item->id]))->assertForbidden();

        app(TurmaService::class)->retomar($turma, $gestor);

        $this->get(route('treinamentos.aluno.sala', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('turma.aguardando_inicio', false)
                ->where('turma.pausada', false)
                ->where('turma.mensagem_inicio', null)
                ->where('estado.pastas.0.liberada', true));
        $this->assertTrue(app(TrilhaService::class)->itemLiberado($inscricao->fresh(), $item));
    }

    public function test_antes_da_data_a_sala_segue_com_a_mensagem_de_inicio(): void
    {
        $curso = $this->cursoComTutoria();
        $turma = $this->turmaGravada($curso, $this->dia(3), $this->dia(30));
        $this->itemObrigatorio($curso);
        $aluno = $this->aluno();
        $this->inscricaoAprovada($curso, $turma, $aluno);
        $this->logarComo($aluno);

        $this->get(route('treinamentos.aluno.sala', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('turma.aguardando_inicio', true)
                ->where('turma.pausada', false)
                ->where('turma.mensagem_inicio', 'As aulas começam em '.Turma::dataCurta(today()->addDays(3)).'.'));
    }

    /** @param  array<string, mixed>  $esperado */
    private function assertTurmaNaGestao(Treinamento $curso, Turma $turma, array $esperado): void
    {
        $this->get(route('treinamentos.professor.gestao', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('turmas', function ($turmas) use ($turma, $esperado) {
                $daTurma = collect($turmas)->firstWhere('id', $turma->id);

                foreach ($esperado as $campo => $valor) {
                    $this->assertSame($valor, $daTurma[$campo] ?? null, "Campo {$campo} da turma na Gestao.");
                }

                return true;
            }));
    }

    private function itemObrigatorio(Treinamento $curso): ModuloItem
    {
        $modulo = Modulo::create(['treinamento_id' => $curso->id, 'titulo' => 'Pasta 1', 'ordem' => 1, 'carga_horaria' => 1]);

        return ModuloItem::create([
            'modulo_id' => $modulo->id,
            'tipo' => TipoItem::PDF->value,
            'titulo' => 'Leitura obrigatoria',
            'ordem' => 1,
            'obrigatorio' => true,
            'total_paginas' => 1,
        ]);
    }

    private function inscricaoAprovada(Treinamento $curso, Turma $turma, User $aluno): Inscricao
    {
        return Inscricao::create([
            'treinamento_id' => $curso->id,
            'turma_id' => $turma->id,
            'inscrito_type' => $aluno->getMorphClass(),
            'inscrito_id' => $aluno->getKey(),
            'status' => StatusInscricao::APROVADA->value,
            'data_inscricao' => now(),
            'data_aprovacao' => now(),
            'qr_code_token' => (string) Str::uuid(),
        ]);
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
