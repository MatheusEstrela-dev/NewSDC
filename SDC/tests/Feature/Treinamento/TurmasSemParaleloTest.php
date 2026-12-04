<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\TreinamentoService;
use App\Modules\Treinamento\Services\TurmaService;
use DomainException;
use Tests\Feature\Treinamento\Concerns\CursoComTurmas;

/**
 * Issue #88, regra 7: duas turmas ativas da mesma versao nao acontecem ao mesmo
 * tempo. Conflito = inicio < fim da outra E inicio da outra < fim. Encostar pode
 * (uma termina no dia em que a outra comeca); turma sem datas e turma cancelada
 * nao contam. Vale ao criar, ao editar as datas da turma e ao mudar as datas do
 * curso (que sao as da Turma 1). Dado antigo ja sobreposto segue editavel em
 * nome e vagas: a regra so roda quando as datas das aulas mudam.
 */
class TurmasSemParaleloTest extends TreinamentoGestorTestCase
{
    use CursoComTurmas;

    public function test_criar_turma_que_cruza_com_a_turma_1_e_recusado_com_o_nome_dela(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(10), 'data_fim' => $this->dia(20)]);
        $this->logarComo($this->gestor());

        $this->post(route('treinamentos.gestor.turmas.store', $curso->id), $this->aulas(15, 25))
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $mensagem) => str_contains($mensagem, 'coincidem com as de "Turma 1"')
                && str_contains($mensagem, 'não podem acontecer ao mesmo tempo'));

        $this->assertSame(1, Turma::query()->where('treinamento_id', $curso->id)->count());
    }

    public function test_turma_contida_ou_que_envolve_a_outra_tambem_conflita(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(10), 'data_fim' => $this->dia(20)]);

        $this->assertParalelo('Turma 1', fn () => $this->criar($curso, 12, 14));
        $this->assertParalelo('Turma 1', fn () => $this->criar($curso, 5, 30));
        $this->assertParalelo('Turma 1', fn () => $this->criar($curso, 5, 11));
    }

    public function test_encostar_no_mesmo_dia_nao_conflita(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(10), 'data_fim' => $this->dia(20)]);

        // Comeca no dia em que a Turma 1 termina, e termina no dia em que ela comeca.
        $depois = $this->criar($curso, 20, 30);
        $antes = $this->criar($curso, 1, 10);

        $this->assertSame($this->dia(20), $depois->aulas_inicio->toDateString());
        $this->assertSame($this->dia(10), $antes->aulas_fim->toDateString());
        $this->assertSame(3, Turma::query()->where('treinamento_id', $curso->id)->count());
    }

    public function test_turma_sem_datas_nao_conflita(): void
    {
        $curso = $this->cursoComTutoria();

        $this->assertNull($this->turmaPadrao($curso)->aulas_inicio, 'Turma 1 sem datas, como o curso.');
        $this->criar($curso, 5, 15);
        $this->assertSame(2, Turma::query()->where('treinamento_id', $curso->id)->count());
    }

    public function test_turma_cancelada_nao_conta_e_a_pausada_conta(): void
    {
        $curso = $this->cursoComTutoria();
        // cancelada_em e pausada_em ficam fora do fillable: so o TurmaService grava.
        $this->turmaGravada($curso, $this->dia(5), $this->dia(15), ['nome' => 'Cancelada'])->forceFill(['cancelada_em' => now()])->save();
        $pausada = $this->turmaGravada($curso, $this->dia(20), $this->dia(30), ['nome' => 'Pausada']);
        $pausada->forceFill(['pausada_em' => now()])->save();

        $this->criar($curso, 6, 14);
        $this->assertParalelo('Pausada', fn () => $this->criar($curso, 25, 35));
    }

    public function test_turmas_de_outra_versao_nao_contam(): void
    {
        $outra = $this->cursoComTutoria();
        $this->turmaGravada($outra, $this->dia(5), $this->dia(15));
        $curso = $this->cursoComTutoria();

        $this->criar($curso, 5, 15);
        $this->assertSame(2, Turma::query()->where('treinamento_id', $curso->id)->count());
    }

    public function test_editar_as_datas_para_cruzar_com_outra_turma_e_recusado(): void
    {
        $curso = $this->cursoComTutoria();
        $primeira = $this->criar($curso, 1, 10, 'Turma A');
        $segunda = $this->criar($curso, 10, 20, 'Turma B');
        $gestor = $this->gestor();

        $this->assertParalelo('Turma A', fn () => app(TurmaService::class)->atualizar($segunda, ['aulas_inicio' => $this->dia(8)], $gestor));

        // Prorrogar a primeira ate o inicio da segunda e encostar: pode.
        app(TurmaService::class)->atualizar($primeira, $this->aulas(1, 10) + ['nome' => 'Turma A'], $gestor);
        $this->assertParalelo('Turma B', fn () => app(TurmaService::class)->atualizar($primeira, ['aulas_fim' => $this->dia(12)], $gestor));

        $this->assertSame($this->dia(10), $primeira->fresh()->aulas_fim->toDateString());
    }

    public function test_dado_antigo_sobreposto_continua_editavel_em_nome_e_vagas(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(10), 'data_fim' => $this->dia(20)]);
        $antiga = $this->turmaGravada($curso, $this->dia(15), $this->dia(25), ['nome' => 'Antiga', 'vagas' => 10]);
        $this->logarComo($this->gestor());

        // O formulario manda todas as datas, iguais as de antes, junto com nome e vagas.
        $this->put(route('treinamentos.gestor.turmas.update', [$curso->id, $antiga->id]), [
            'nome' => 'Antiga renomeada',
            'inscricoes_inicio' => null,
            'inscricoes_fim' => $this->dia(12),
            'aulas_inicio' => $this->dia(15),
            'aulas_fim' => $this->dia(25),
            'vagas' => 20,
        ])->assertRedirect()->assertSessionHas('success', 'Turma atualizada.');

        $antiga->refresh();
        $this->assertSame('Antiga renomeada', $antiga->nome);
        $this->assertSame(20, $antiga->vagas);
        $this->assertSame($this->dia(12), $antiga->inscricoes_fim->toDateString());

        // Vagas e nome da Turma 1 tambem, pelo formulario e pela Gestao.
        $padrao = $this->turmaPadrao($curso);
        $this->put(route('treinamentos.gestor.turmas.update', [$curso->id, $padrao->id]), [
            'nome' => 'Turma 1',
            'aulas_inicio' => $this->dia(10),
            'aulas_fim' => $this->dia(20),
            'vagas' => 30,
        ])->assertSessionHas('success', 'Turma atualizada.');
        $this->put(route('treinamentos.gestor.vagas.update', $curso->id), ['numero_vagas' => 40])
            ->assertSessionHasNoErrors();
        $this->assertSame(40, (int) $curso->fresh()->numero_vagas);

        // Mudar as aulas de fato passa pela regra.
        $this->put(route('treinamentos.gestor.turmas.update', [$curso->id, $antiga->id]), $this->aulas(16, 25))
            ->assertSessionHas('error', fn (string $mensagem) => str_contains($mensagem, 'coincidem com as de "Turma 1"'));
        $this->assertSame($this->dia(15), $antiga->fresh()->aulas_inicio->toDateString());
    }

    public function test_periodo_do_curso_na_gestao_respeita_as_outras_turmas(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(10)]);
        $this->turmaGravada($curso, $this->dia(10), $this->dia(20), ['nome' => 'Turma 2']);
        $this->logarComo($this->gestor());

        $this->put(route('treinamentos.gestor.periodo.update', $curso->id), ['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(12)])
            ->assertSessionHasErrors(['periodo' => 'As datas das aulas coincidem com as de "Turma 2" (de '
                .Turma::dataCurta(today()->addDays(10)).' a '.Turma::dataCurta(today()->addDays(20)).'). Turmas da mesma versão não podem acontecer ao mesmo tempo: a próxima pode começar no dia em que a anterior termina.']);
        $this->assertSame($this->dia(10), $curso->fresh()->data_fim->toDateString());

        $this->put(route('treinamentos.gestor.periodo.update', $curso->id), ['data_inicio' => $this->dia(2), 'data_fim' => $this->dia(10)])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->dia(2), $this->turmaPadrao($curso)->aulas_inicio->toDateString(), 'O gatilho leva a data para a Turma 1.');
    }

    public function test_formulario_do_curso_respeita_as_outras_turmas_so_quando_as_datas_mudam(): void
    {
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(10), 'data_fim' => $this->dia(20)]);
        $this->turmaGravada($curso, $this->dia(15), $this->dia(25), ['nome' => 'Antiga']);
        $servico = app(TreinamentoService::class);

        // Mesmas datas (dado antigo sobreposto) e outro campo: salva.
        $this->assertTrue($servico->update($curso->id, [
            'titulo' => 'Titulo novo',
            'data_inicio' => $this->dia(10),
            'data_fim' => $this->dia(20),
        ]));
        $this->assertSame('Titulo novo', $curso->fresh()->titulo);

        $this->assertParalelo('Antiga', fn () => $servico->update($curso->id, ['data_fim' => $this->dia(21)]));
        $this->assertSame($this->dia(20), Treinamento::query()->find($curso->id)->data_fim->toDateString());

        // Encostar na outra turma: pode.
        $this->assertTrue($servico->update($curso->id, ['data_inicio' => $this->dia(5), 'data_fim' => $this->dia(15)]));
    }

    private function criar(Treinamento $curso, int $inicio, int $fim, ?string $nome = null): Turma
    {
        $dados = $this->aulas($inicio, $fim) + ($nome === null ? [] : ['nome' => $nome]);

        return app(TurmaService::class)->criar($curso->fresh(), $dados, $this->gestor());
    }

    /** @return array<string, string> */
    private function aulas(int $inicio, int $fim): array
    {
        return ['aulas_inicio' => $this->dia($inicio), 'aulas_fim' => $this->dia($fim)];
    }

    private function assertParalelo(string $outra, callable $acao): void
    {
        try {
            $acao();
            $this->fail('Esperava o conflito com "'.$outra.'".');
        } catch (DomainException $e) {
            $this->assertStringContainsString('coincidem com as de "'.$outra.'"', $e->getMessage());
        }
    }
}
