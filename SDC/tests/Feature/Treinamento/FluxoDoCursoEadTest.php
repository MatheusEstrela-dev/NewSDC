<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\TurmaService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Fluxo do curso EAD da issue #88: iniciar so depois de publicar, o "Criar conteudo" em
 * destaque enquanto o curso nao tem item e a contagem regressiva da sala fechada.
 */
class FluxoDoCursoEadTest extends TreinamentoGestorTestCase
{
    // ─── (a) Iniciar Treinamento so depois de publicar ─────────────────────

    public function test_ead_nao_publicado_nao_pode_ser_iniciado(): void
    {
        $curso = $this->criarCursoEad();
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->post(route('treinamentos.status', $curso), ['status' => StatusTreinamento::EM_ANDAMENTO->value])
            ->assertRedirect()
            ->assertSessionHasErrors(['status' => 'Publique o curso antes de iniciar o treinamento: o EAD só começa com o conteúdo publicado.']);

        $this->assertSame(StatusTreinamento::PLANEJADO, $curso->fresh()->status);
    }

    public function test_ead_publicado_pode_ser_iniciado(): void
    {
        $curso = $this->criarCursoEad($this->publicado());
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->post(route('treinamentos.status', $curso), ['status' => StatusTreinamento::EM_ANDAMENTO->value])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(StatusTreinamento::EM_ANDAMENTO, $curso->fresh()->status);
    }

    public function test_presencial_continua_iniciando_sem_publicar(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->post(route('treinamentos.status', $curso), ['status' => StatusTreinamento::EM_ANDAMENTO->value])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(StatusTreinamento::EM_ANDAMENTO, $curso->fresh()->status);
    }

    public function test_cancelar_ead_nao_publicado_continua_permitido(): void
    {
        $curso = $this->criarCursoEad();
        $this->logarComo($this->usuarioComCargo('super-admin'));

        $this->post(route('treinamentos.status', $curso), ['status' => StatusTreinamento::CANCELADO->value])
            ->assertSessionHasNoErrors();

        $this->assertSame(StatusTreinamento::CANCELADO, $curso->fresh()->status);
    }

    // ─── (b) Indicador de conteudo vazio para o "Criar conteudo" ───────────

    public function test_ead_nao_publicado_sem_item_tem_conteudo_vazio(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => true]);
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->assertConteudoVazio($curso, true);
    }

    public function test_pasta_sem_item_continua_conteudo_vazio(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => true]);
        Modulo::create(['treinamento_id' => $curso->id, 'titulo' => 'Pasta 1', 'ordem' => 1, 'carga_horaria' => 1]);
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->assertConteudoVazio($curso, true);
    }

    public function test_ead_com_item_nao_tem_conteudo_vazio(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => true]);
        $this->criarItem($curso);
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->assertConteudoVazio($curso, false);
    }

    public function test_ead_publicado_nao_tem_conteudo_vazio(): void
    {
        $curso = $this->criarCursoEad($this->publicado(['com_tutoria' => true]));
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->assertConteudoVazio($curso, false);
    }

    public function test_presencial_nao_tem_conteudo_vazio(): void
    {
        $curso = $this->criarCurso();
        $this->logarComo($this->usuarioComCargo('manager'));

        $this->assertConteudoVazio($curso, false);
    }

    /** Sem acesso a area do professor nao ha botao: o indicador acompanha a url. */
    public function test_quem_nao_abre_o_conteudo_nao_recebe_o_indicador(): void
    {
        $curso = $this->criarCursoEad(['com_tutoria' => true]);
        $this->logarComo($this->usuarioComPermissoes(['treinamento.cursos.view', 'treinamento.gestor.acessar']));

        $this->get(route('treinamentos.show', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('planejamento.conteudo_url', null)
                ->where('planejamento.conteudo_vazio', false));
    }

    // ─── (e) Contagem regressiva da sala fechada ───────────────────────────

    public function test_sala_fechada_manda_o_instante_e_os_segundos_ate_as_aulas(): void
    {
        // 10/12 09:30 em Sao Paulo; aulas no dia 12: faltam 1 dia, 14h30 ate 00:00 do dia 12.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:30:00', 'America/Sao_Paulo'));
        [$curso] = $this->salaComAulasEm('2026-12-12');

        $this->get(route('treinamentos.aluno.sala', $curso))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('turma.aguardando_inicio', true)
                ->where('turma.aulas_comecam_em', '2026-12-12T00:00:00-03:00')
                ->where('turma.segundos_para_inicio', (24 + 14) * 3600 + 30 * 60));
    }

    public function test_sala_aberta_nao_manda_contagem(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-12 00:00:01', 'America/Sao_Paulo'));
        [$curso] = $this->salaComAulasEm('2026-12-12');

        $this->get(route('treinamentos.aluno.sala', $curso))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('turma.aguardando_inicio', false)
                ->where('turma.aulas_comecam_em', null)
                ->where('turma.segundos_para_inicio', null));
    }

    /**
     * EAD com tutoria (tem calendario), publicado, com um item e o aluno inscrito na turma
     * padrao com as aulas no dia informado.
     *
     * @return array{0: Treinamento, 1: Inscricao}
     */
    private function salaComAulasEm(string $dia): array
    {
        $curso = $this->criarCursoEad($this->publicado(['com_tutoria' => true, 'publico_alvo' => PublicoAlvo::SERVIDORES->value]));
        $this->criarItem($curso);

        $turma = app(TurmaService::class)->padraoDe($curso);
        $turma->update(['aulas_inicio' => $dia, 'aulas_fim' => CarbonImmutable::parse($dia)->addMonth()->toDateString()]);

        $aluno = $this->usuarioComPermissoes(['treinamento.cursos.view']);
        $inscricao = Inscricao::create([
            'treinamento_id' => $curso->id,
            'turma_id' => $turma->id,
            'inscrito_type' => $aluno->getMorphClass(),
            'inscrito_id' => $aluno->getKey(),
            'status' => StatusInscricao::APROVADA->value,
            'data_inscricao' => now(),
            'data_aprovacao' => now(),
            'qr_code_token' => (string) Str::uuid(),
        ]);
        $this->logarComo($aluno);

        return [$curso->refresh(), $inscricao];
    }

    private function criarItem(Treinamento $curso): ModuloItem
    {
        $modulo = Modulo::create(['treinamento_id' => $curso->id, 'titulo' => 'Pasta 1', 'ordem' => 1, 'carga_horaria' => 1]);

        return ModuloItem::create([
            'modulo_id' => $modulo->id,
            'tipo' => TipoItem::PDF->value,
            'titulo' => 'Leitura',
            'ordem' => 1,
            'obrigatorio' => true,
            'total_paginas' => 1,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function publicado(array $overrides = []): array
    {
        return array_merge(['publicado_em' => now(), 'link_publico_slug' => 'fluxo-'.Str::lower(Str::random(10))], $overrides);
    }

    private function assertConteudoVazio(Treinamento $curso, bool $vazio): void
    {
        $this->get(route('treinamentos.show', $curso->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Treinamento/TreinamentoShow')
                ->where('planejamento.conteudo_vazio', $vazio));
    }
}
