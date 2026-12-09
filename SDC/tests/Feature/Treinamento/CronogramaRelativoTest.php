<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Modules\Treinamento\Models\CursoCronograma;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\ConteudoCursoService;
use App\Modules\Treinamento\Services\Gestao\GestaoCursoComandos;
use App\Modules\Treinamento\Services\TurmaService;
use Tests\Feature\Treinamento\Concerns\CursoComTurmas;

/**
 * Issue #88, regra 8: as datas sao da turma e o conteudo e o mesmo para todas. O item do
 * Conteudo guarda o dia relativo ("Dia N, HH:MM", Dia 1 = primeiro dia de aula) e cada turma
 * recebe a data contada do proprio inicio: abrir a Turma 2 nao depende das datas da Turma 1.
 * O ajuste feito na Gestao vale so para aquela turma e o recalculo nao o desfaz.
 */
class CronogramaRelativoTest extends TreinamentoGestorTestCase
{
    use CursoComTurmas;

    public function test_cada_turma_recebe_o_dia_do_item_contado_do_proprio_inicio(): void
    {
        [$curso, $item] = $this->cursoComItem();
        $this->logarComo($this->gestor());

        $this->put(route('treinamentos.professor.itens.agenda', [$curso->id, $item->id]), ['agenda_dia' => 3, 'agenda_hora' => '08:00'])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->dia(1 + 2).' 08:00', $this->dataNa($this->turmaPadrao($curso), $item));

        // Turma 2 criada depois ja nasce com a data do conteudo, contada do inicio dela.
        $turma2 = app(TurmaService::class)->criar($curso->fresh(), ['aulas_inicio' => $this->dia(40), 'aulas_fim' => $this->dia(60)], $this->gestor());
        $this->assertSame($this->dia(40 + 2).' 08:00', $this->dataNa($turma2, $item));

        // Mudar o dia do item move as duas.
        $this->put(route('treinamentos.professor.itens.agenda', [$curso->id, $item->id]), [
            'agenda_dia' => 5, 'agenda_hora' => '14:30', 'agenda_dia_fim' => 6, 'agenda_hora_fim' => '18:00',
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->dia(1 + 4).' 14:30', $this->dataNa($this->turmaPadrao($curso), $item));
        $this->assertSame($this->dia(40 + 4).' 14:30', $this->dataNa($turma2, $item));
        $this->assertSame($this->dia(40 + 5).' 18:00', $this->linhaDe($turma2, $item)->fim->format('Y-m-d H:i'));
    }

    public function test_mudar_o_inicio_da_turma_ou_do_curso_leva_as_datas_junto(): void
    {
        [$curso, $item] = $this->cursoComItem(['agenda_dia' => 2, 'agenda_hora' => '09:00']);
        $gestor = $this->gestor();
        $turma2 = app(TurmaService::class)->criar($curso->fresh(), ['aulas_inicio' => $this->dia(40), 'aulas_fim' => $this->dia(60)], $gestor);

        app(TurmaService::class)->atualizar($turma2, ['aulas_inicio' => $this->dia(45), 'aulas_fim' => $this->dia(65)], $gestor);
        $this->assertSame($this->dia(46).' 09:00', $this->dataNa($turma2, $item));

        // Turma 1: o inicio e o do curso (gatilho), pelo periodo da Gestao.
        app(GestaoCursoComandos::class)->definirPeriodoDoCurso($curso->fresh(), $this->dia(10), $this->dia(30), $gestor);
        $this->assertSame($this->dia(11).' 09:00', $this->dataNa($this->turmaPadrao($curso), $item));
    }

    public function test_turma_sem_datas_fica_sem_data_e_ganha_quando_recebe_o_inicio(): void
    {
        [$curso, $item] = $this->cursoComItem(['agenda_dia' => 1, 'agenda_hora' => '08:00']);
        $turma2 = app(TurmaService::class)->criar($curso->fresh(), [], $this->gestor());

        $this->assertNull($this->linhaDe($turma2, $item));

        app(TurmaService::class)->atualizar($turma2, ['aulas_inicio' => $this->dia(50), 'aulas_fim' => $this->dia(70)], $this->gestor());
        $this->assertSame($this->dia(50).' 08:00', $this->dataNa($turma2, $item));
    }

    public function test_ajuste_na_gestao_vale_so_para_a_turma_e_pode_voltar_a_seguir_o_conteudo(): void
    {
        [$curso, $item] = $this->cursoComItem(['agenda_dia' => 2, 'agenda_hora' => '08:00']);
        $gestor = $this->gestor();
        $turma2 = app(TurmaService::class)->criar($curso->fresh(), ['aulas_inicio' => $this->dia(40), 'aulas_fim' => $this->dia(60)], $gestor);
        $this->logarComo($gestor);

        $linha = $this->linhaDe($turma2, $item);
        $this->put(route('treinamentos.gestor.cronograma.update', [$curso->id, $linha->id]), ['inicio' => $this->dia(43).' 10:00'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($linha->fresh()->ajustada);

        // O dia do item muda: a Turma 1 acompanha, a Turma 2 (ajustada) fica.
        $this->put(route('treinamentos.professor.itens.agenda', [$curso->id, $item->id]), ['agenda_dia' => 3, 'agenda_hora' => '08:00'])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->dia(3).' 08:00', $this->dataNa($this->turmaPadrao($curso), $item));
        $this->assertSame($this->dia(43).' 10:00', $this->dataNa($turma2, $item));

        $this->put(route('treinamentos.gestor.cronograma.update', [$curso->id, $linha->id]), ['seguir_conteudo' => true])
            ->assertSessionHasNoErrors();
        $this->assertFalse($linha->fresh()->ajustada);
        $this->assertSame($this->dia(42).' 08:00', $this->dataNa($turma2, $item));
    }

    public function test_data_apagada_na_gestao_nao_volta_no_recalculo(): void
    {
        [$curso, $item] = $this->cursoComItem(['agenda_dia' => 2, 'agenda_hora' => '08:00']);
        $gestor = $this->gestor();
        $turma2 = app(TurmaService::class)->criar($curso->fresh(), ['aulas_inicio' => $this->dia(40), 'aulas_fim' => $this->dia(60)], $gestor);

        app(GestaoCursoComandos::class)->removerItemDeCronograma($this->linhaDe($turma2, $item), $gestor);
        app(TurmaService::class)->atualizar($turma2, ['aulas_inicio' => $this->dia(41), 'aulas_fim' => $this->dia(61)], $gestor);

        $this->assertNull($this->linhaDe($turma2, $item), 'Apagada so nesta turma: o recalculo respeita.');
        $this->assertNotNull($this->linhaDe($this->turmaPadrao($curso), $item));
    }

    public function test_dia_sem_horario_e_termino_antes_do_inicio_sao_recusados(): void
    {
        [$curso, $item] = $this->cursoComItem();
        $this->logarComo($this->gestor());
        $rota = route('treinamentos.professor.itens.agenda', [$curso->id, $item->id]);

        $this->put($rota, ['agenda_dia' => 2, 'agenda_hora' => ''])->assertSessionHasErrors('agenda_hora');
        $this->put($rota, ['agenda_dia' => 4, 'agenda_hora' => '08:00', 'agenda_dia_fim' => 3, 'agenda_hora_fim' => '08:00'])
            ->assertSessionHasErrors('agenda_dia_fim');
        $this->put($rota, ['agenda_dia' => 4, 'agenda_hora' => '10:00', 'agenda_dia_fim' => 4, 'agenda_hora_fim' => '09:00'])
            ->assertSessionHasErrors('agenda_dia_fim');
        $this->assertNull($item->fresh()->agenda_dia);
    }

    public function test_conteudo_mostra_o_dia_e_as_datas_por_turma(): void
    {
        [$curso, $item] = $this->cursoComItem(['agenda_dia' => 2, 'agenda_hora' => '08:00']);
        $this->logarComo($this->gestor());

        $this->get(route('treinamentos.professor.conteudo', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('pastas.0.itens.0.agenda_relativa.rotulo', 'Dia 2, 08:00')
                ->where('pastas.0.itens.0.agenda.0.inicio', $this->dia(2).'T08:00')
                ->where('pastas.0.itens.0.agenda.0.ajustada', false)
                ->where('turmas.0.aulas_inicio', $this->dia(1)));
    }

    /**
     * EAD publicado com a Turma 1 de dia 1 a dia 20 (relativos a hoje) e um item de video na primeira pasta.
     *
     * @param  array{agenda_dia?: int, agenda_hora?: string}  $agenda
     * @return array{0: Treinamento, 1: ModuloItem}
     */
    private function cursoComItem(array $agenda = []): array
    {
        // Conteudo antes da publicacao (depois dela o EAD trava); turma nova so depois dela.
        $curso = $this->cursoComTutoria(['data_inicio' => $this->dia(1), 'data_fim' => $this->dia(20)], publicado: false);
        $conteudo = app(ConteudoCursoService::class);
        $pasta = $conteudo->criarPasta($curso, ['titulo' => 'Pasta 1']);
        $item = $conteudo->criarItem($pasta, ['tipo' => 'VIDEO', 'titulo' => 'Aula 1', 'obrigatorio' => true, 'carga_horaria_minutos' => 30], null);
        $curso->publicarNoPortal();

        if ($agenda !== []) {
            app(\App\Modules\Treinamento\Services\Gestao\AgendaDoItemService::class)->definir(
                $item,
                $curso,
                ['dia' => $agenda['agenda_dia'], 'hora' => $agenda['agenda_hora'], 'dia_fim' => null, 'hora_fim' => null],
                $this->gestor(),
            );
        }

        return [$curso->fresh(), $item->fresh()];
    }

    private function linhaDe(Turma $turma, ModuloItem $item): ?CursoCronograma
    {
        return CursoCronograma::query()->where('turma_id', $turma->id)->where('modulo_item_id', $item->id)->first();
    }

    private function dataNa(Turma $turma, ModuloItem $item): ?string
    {
        return $this->linhaDe($turma, $item)?->inicio->format('Y-m-d H:i');
    }
}
