<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Modules\Treinamento\Enums\SituacaoTurma;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\InscricaoService;
use App\Modules\Treinamento\Services\TurmaService;
use App\Modules\Treinamento\Support\PeriodoDeInscricao;
use DomainException;
use Illuminate\Support\Str;
use Tests\Feature\Treinamento\Concerns\CursoComTurmas;

/**
 * Turma 2..N criada sem as datas das aulas (o gestor nem sempre as tem na hora). Ela
 * fica "Sem datas": nao recebe inscricao e a sala nao abre, senao abriria na hora, em
 * paralelo com a turma em andamento. Com as datas informadas em Editar, segue as regras
 * de sempre (inclusive a de nao acontecer junto com outra turma).
 */
class TurmaSemDatasTest extends TreinamentoGestorTestCase
{
    use CursoComTurmas;

    public function test_gestor_cria_turma_sem_datas_e_ela_espera_fechada(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(10)]);
        $this->logarComo($this->gestor());

        $this->post(route('treinamentos.gestor.turmas.store', $curso->id), ['nome' => '', 'aulas_inicio' => '', 'aulas_fim' => '', 'vagas' => 20])
            ->assertRedirect()
            ->assertSessionHas('success', 'Turma criada.');

        $turma = Turma::query()->where('treinamento_id', $curso->id)->where('padrao', false)->sole()->load('treinamento');
        $this->assertNull($turma->aulas_inicio);
        $this->assertNull($turma->aulas_fim);
        $this->assertTrue($turma->aguardaDatas());
        $this->assertSame(SituacaoTurma::SEM_DATAS, $turma->situacao());
        $this->assertFalse($turma->inscricoesAbertas());
        $this->assertFalse($turma->aulasComecaram(), 'A sala nao abre sem as datas.');
        $this->assertFalse($turma->podeSerPausada(), 'Ja esta fechada: nada a pausar.');
        $this->assertNotContains($turma->id, $curso->fresh()->turmasParaInscricao()->pluck('id')->all());

        $this->get(route('treinamentos.professor.gestao', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('turmas', fn ($turmas) => collect($turmas)
                ->contains(fn ($t) => $t['id'] === $turma->id && $t['situacao'] === 'SEM_DATAS' && $t['situacao_label'] === 'Sem datas')));
    }

    public function test_aluno_nao_se_inscreve_na_turma_sem_datas_nem_escolhendo_ela(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(10)]);
        $turma = app(TurmaService::class)->criar($curso, [], $this->gestor());

        $this->assertRecusa(PeriodoDeInscricao::SEM_DATAS, fn () => app(InscricaoService::class)
            ->inscrever($curso->fresh(), $this->aluno(), null, null, (int) $turma->id));
        $this->assertFalse(Inscricao::query()->where('turma_id', $turma->id)->exists());
    }

    public function test_gestor_nao_move_alunos_para_turma_sem_datas(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(10)]);
        $semDatas = app(TurmaService::class)->criar($curso, [], $this->gestor());

        $this->assertRecusa(
            'Informe as datas das aulas da turma de destino antes de mover alunos para ela.',
            fn () => app(TurmaService::class)->moverInscricoes($this->turmaPadrao($curso), $semDatas, [1], $this->gestor()),
        );
    }

    public function test_uma_data_so_e_recusada(): void
    {
        $curso = $this->cursoComTutoria();

        $this->assertRecusa(
            'Informe o início e o fim das aulas, ou deixe os dois em branco para definir depois.',
            fn () => app(TurmaService::class)->criar($curso, ['aulas_inicio' => $this->dia(20)], $this->gestor()),
        );
        $this->assertSame(1, Turma::query()->where('treinamento_id', $curso->id)->count());
    }

    public function test_com_as_datas_informadas_depois_a_turma_abre_e_respeita_o_paralelo(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(10)]);
        $servico = app(TurmaService::class);
        $gestor = $this->gestor();
        $turma = $servico->criar($curso, [], $gestor);

        // Em cima da Turma 1 (dias 1 a 10): recusada pela regra de sempre.
        try {
            $servico->atualizar($turma, ['aulas_inicio' => $this->dia(5), 'aulas_fim' => $this->dia(15)], $gestor);
            $this->fail('Esperava a recusa do paralelo.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('não podem acontecer ao mesmo tempo', $e->getMessage());
        }

        $servico->atualizar($turma, ['aulas_inicio' => $this->dia(10), 'aulas_fim' => $this->dia(20)], $gestor);
        $turma = $turma->fresh()->load('treinamento');

        $this->assertFalse($turma->aguardaDatas());
        $this->assertSame(SituacaoTurma::INSCRICOES_ABERTAS, $turma->situacao());
        $this->assertContains($turma->id, $curso->fresh()->turmasParaInscricao()->pluck('id')->all());
    }

    public function test_turma_com_inscrito_nao_volta_a_ficar_sem_datas(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(10)]);
        $turma = $this->turmaGravada($curso, $this->dia(20), $this->dia(30), ['nome' => 'Turma 2']);
        $aluno = $this->aluno();
        Inscricao::create([
            'treinamento_id' => $curso->id,
            'turma_id' => $turma->id,
            'inscrito_type' => $aluno->getMorphClass(),
            'inscrito_id' => $aluno->getKey(),
            'status' => StatusInscricao::APROVADA->value,
            'data_inscricao' => now(),
            'data_aprovacao' => now(),
            'qr_code_token' => (string) Str::uuid(),
        ]);

        $this->assertRecusa(
            'A turma já tem inscritos: as datas das aulas não podem ficar em branco.',
            fn () => app(TurmaService::class)->atualizar($turma, ['aulas_inicio' => null, 'aulas_fim' => null], $this->gestor()),
        );
        $this->assertSame($this->dia(20), $turma->fresh()->aulas_inicio->toDateString());
    }

    public function test_turma_padrao_sem_datas_continua_aberta_como_o_curso(): void
    {
        $curso = $this->cursoComTutoria();
        $padrao = $this->turmaPadrao($curso);

        $this->assertNull($padrao->aulas_inicio);
        $this->assertFalse($padrao->aguardaDatas());
        $this->assertSame(SituacaoTurma::INSCRICOES_ABERTAS, $padrao->situacao());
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
