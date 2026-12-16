<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Models\User;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Enums\StatusProgresso;
use App\Modules\Treinamento\Enums\TipoEventoCurso;
use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\CursoEvento;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\ProgressoItem;
use App\Modules\Treinamento\Models\Prova;
use App\Modules\Treinamento\Models\ProvaAlternativa;
use App\Modules\Treinamento\Models\ProvaQuestao;
use App\Modules\Treinamento\Models\ProvaTentativa;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\TreinamentoProfessor;
use App\Modules\Treinamento\Models\TreinamentoRedec;
use App\Modules\Treinamento\Services\Acesso\AcessoDoCursoService;
use App\Modules\Treinamento\Services\RegraDeReinscricaoService;
use App\Modules\Treinamento\Services\TurmaService;
use App\Modules\Treinamento\Services\Versoes\AtualizacaoDeVersaoService;
use App\Modules\Treinamento\Services\Versoes\MudancasDaVersao;
use App\Modules\Treinamento\Services\Versoes\NovaVersaoDoCursoService;
use DomainException;
use Illuminate\Support\Str;

/**
 * Issue #87, "versionamento de cursos": a nova versao (rascunho) copia o conteudo, os
 * professores e o acesso da vigente e nada do que aconteceu nela (inscricoes); o
 * rascunho e retomado em vez de duplicado; e quem concluiu a versao anterior se atualiza
 * para a nova aproveitando os itens que nao mudaram (prova so com aprovacao na origem),
 * sem contar na regra das 3 inscricoes.
 */
class VersionamentoDoCursoTest extends TreinamentoGestorTestCase
{
    private User $gestor;

    private NovaVersaoDoCursoService $versoes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gestor = $this->usuarioComCargo('manager');
        $this->versoes = app(NovaVersaoDoCursoService::class);
    }

    // ─── Nova versao ───────────────────────────────────────────────────────

    public function test_nova_versao_copia_pastas_itens_e_prova_com_gabarito(): void
    {
        $v1 = $this->cursoV1();

        $resultado = $this->versoes->criar($v1['curso'], $this->gestor);
        $v2 = $resultado->rascunho;

        $this->assertFalse($resultado->retomado);
        $this->assertSame(2, $v2->versao);
        $this->assertSame($v1['curso']->id, $v2->versao_origem_id);
        $this->assertSame($v1['curso']->fresh()->curso_id, $v2->curso_id);
        $this->assertNull($v2->publicado_em);
        $this->assertNull($v2->link_publico_slug);
        $this->assertSame($v1['curso']->titulo, $v2->titulo);

        $itens = $this->itensDe($v2);
        $this->assertCount(3, $itens);
        $this->assertEqualsCanonicalizing(
            [$v1['leitura']->id, $v1['video']->id, $v1['prova_item']->id],
            $itens->pluck('origem_item_id')->all(),
        );
        $this->assertTrue($itens->every(fn (ModuloItem $i) => $i->alterado_desde_copia === false));

        // A prova vem com a mesma configuracao, as questoes e o gabarito.
        $provaCopia = Prova::query()->where('modulo_item_id', $itens->firstWhere('tipo', TipoItem::PROVA)->id)->sole();
        $this->assertSame([70.0, 2], [$provaCopia->nota_minima, $provaCopia->max_tentativas]);
        $questoes = ProvaQuestao::query()->where('prova_id', $provaCopia->id)->pluck('id');
        $this->assertCount(2, $questoes);
        $this->assertSame(2, ProvaAlternativa::query()->whereIn('prova_questao_id', $questoes)->where('correta', true)->count());
        $this->assertSame(6, ProvaAlternativa::query()->whereIn('prova_questao_id', $questoes)->count());
    }

    public function test_nova_versao_leva_professores_e_acesso_mas_nao_inscricoes(): void
    {
        $v1 = $this->cursoV1();
        $professor = $this->usuarioComPermissoes(['treinamento.professor.acessar']);
        $this->designarProfessor($v1['curso'], $professor);
        app(AcessoDoCursoService::class)->definir($v1['curso'], ModoAcesso::REDECS, [1, 2], null, $this->gestor);
        $this->concluiu($v1);

        $v2 = $this->versoes->criar($v1['curso']->fresh(), $this->gestor)->rascunho;

        $this->assertSame([$professor->id], TreinamentoProfessor::query()->where('treinamento_id', $v2->id)->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(ModoAcesso::REDECS, $v2->fresh()->modo_acesso);
        $this->assertEqualsCanonicalizing([1, 2], TreinamentoRedec::query()->where('treinamento_id', $v2->id)->pluck('redec_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(0, Inscricao::query()->where('treinamento_id', $v2->id)->count());
    }

    public function test_nova_versao_registra_o_evento_no_historico(): void
    {
        $v1 = $this->cursoV1();

        $v2 = $this->versoes->criar($v1['curso'], $this->gestor)->rascunho;

        $evento = CursoEvento::query()->where('treinamento_id', $v2->id)->where('tipo', TipoEventoCurso::VERSAO_CRIADA->value)->sole();
        $this->assertSame($v1['curso']->id, (int) $evento->dados['versao_origem_id']);
        $this->assertSame(2, (int) $evento->dados['versao']);
        $this->assertSame($this->gestor->id, (int) $evento->autor_id);
    }

    public function test_pedir_nova_versao_de_novo_retoma_o_rascunho(): void
    {
        $v1 = $this->cursoV1();

        $primeiro = $this->versoes->criar($v1['curso'], $this->gestor);
        $segundo = $this->versoes->criar($v1['curso']->fresh(), $this->gestor);

        $this->assertTrue($segundo->retomado);
        $this->assertSame($primeiro->rascunho->id, $segundo->rascunho->id);
        $this->assertSame(2, Treinamento::query()->where('curso_id', $primeiro->rascunho->curso_id)->count());
    }

    public function test_presencial_e_curso_nao_publicado_nao_tem_nova_versao(): void
    {
        $this->assertRecusa('So cursos EAD podem ter nova versao.', fn () => $this->versoes->criar($this->publicado($this->criarCurso()), $this->gestor));
        $this->assertRecusa('So um curso publicado pode ter nova versao.', fn () => $this->versoes->criar($this->criarCursoEad(), $this->gestor));
    }

    public function test_versao_substituida_nao_gera_nova_versao(): void
    {
        $v1 = $this->cursoV1();
        $this->publicado($this->versoes->criar($v1['curso'], $this->gestor)->rascunho);

        $this->assertRecusa(
            'Somente a versao vigente do curso pode gerar uma nova versao.',
            fn () => $this->versoes->criar($v1['curso']->fresh(), $this->gestor),
        );
    }

    public function test_rascunho_recem_copiado_nao_tem_mudanca_e_item_alterado_tem(): void
    {
        $v1 = $this->cursoV1();
        $v2 = $this->versoes->criar($v1['curso'], $this->gestor)->rascunho;
        $mudancas = app(MudancasDaVersao::class);

        $this->assertTrue($mudancas->semMudanca($v2));

        $this->itensDe($v2)->firstWhere('tipo', TipoItem::PDF)->marcarAlterado();

        $this->assertFalse($mudancas->semMudanca($v2->fresh()));
    }

    // ─── Atualizacao do aluno ──────────────────────────────────────────────

    public function test_quem_concluiu_a_v1_se_atualiza_aproveitando_o_que_nao_mudou(): void
    {
        $v1 = $this->cursoV1();
        [$aluno, $origem] = $this->concluiu($v1, provaAprovada: true);
        $v2 = $this->versaoPublicada($v1, alterarVideo: true);

        $nova = app(AtualizacaoDeVersaoService::class)->atualizar($v2, $aluno);

        $this->assertSame($v2->id, $nova->treinamento_id);
        $this->assertSame($origem->id, (int) $nova->atualizacao_de_inscricao_id);

        // Leitura e prova iguais (prova aprovada na origem) entram concluidas; o video mudou.
        $itens = $this->itensDe($v2)->keyBy(fn (ModuloItem $i) => $i->tipo->value);
        $concluidos = ProgressoItem::query()->where('inscricao_id', $nova->id)
            ->where('status', StatusProgresso::CONCLUIDO->value)->pluck('modulo_item_id')->map(fn ($id) => (int) $id)->all();
        $this->assertEqualsCanonicalizing([$itens['PDF']->id, $itens['PROVA']->id], $concluidos);
        $this->assertNull($nova->fresh()->concluido_em);
    }

    public function test_prova_sem_aprovacao_na_origem_nao_e_aproveitada(): void
    {
        $v1 = $this->cursoV1();
        [$aluno] = $this->concluiu($v1, provaAprovada: false);
        $v2 = $this->versaoPublicada($v1);

        $nova = app(AtualizacaoDeVersaoService::class)->atualizar($v2, $aluno);

        $itens = $this->itensDe($v2)->keyBy(fn (ModuloItem $i) => $i->tipo->value);
        $concluidos = ProgressoItem::query()->where('inscricao_id', $nova->id)->pluck('modulo_item_id')->map(fn ($id) => (int) $id)->all();
        $this->assertEqualsCanonicalizing([$itens['PDF']->id, $itens['VIDEO']->id], $concluidos);
    }

    public function test_so_quem_concluiu_versao_anterior_pode_se_atualizar_e_uma_vez_so(): void
    {
        $v1 = $this->cursoV1();
        [$aluno] = $this->concluiu($v1, provaAprovada: true);
        $v2 = $this->versaoPublicada($v1);
        $atualizacao = app(AtualizacaoDeVersaoService::class);

        $quemNaoFez = $this->usuarioComPermissoes(['treinamento.cursos.view']);
        $this->assertNull($atualizacao->podeAtualizar($v2, $quemNaoFez));
        $this->assertRecusa('Voce nao concluiu uma versao anterior deste curso.', fn () => $atualizacao->atualizar($v2, $quemNaoFez));

        $this->assertNotNull($atualizacao->podeAtualizar($v2, $aluno));
        $atualizacao->atualizar($v2, $aluno);
        $this->assertRecusa('Voce ja possui uma inscricao nesta versao do curso.', fn () => $atualizacao->atualizar($v2->fresh(), $aluno));
    }

    public function test_versao_substituida_nao_recebe_atualizacao(): void
    {
        $v1 = $this->cursoV1();
        [$aluno] = $this->concluiu($v1, provaAprovada: true);
        $this->versaoPublicada($v1);

        $this->assertRecusa(
            'So a versao vigente do curso recebe atualizacao.',
            fn () => app(AtualizacaoDeVersaoService::class)->atualizar($v1['curso']->fresh(), $aluno),
        );
    }

    public function test_atualizacao_nao_conta_na_regra_das_tres_inscricoes(): void
    {
        $v1 = $this->cursoV1();
        [$aluno] = $this->concluiu($v1, provaAprovada: true);
        $v2 = $this->versaoPublicada($v1);
        $regra = app(RegraDeReinscricaoService::class);
        $antes = $regra->situacao((int) $v2->curso_id, $aluno)->contagem;

        app(AtualizacaoDeVersaoService::class)->atualizar($v2, $aluno);

        $this->assertSame($antes, $regra->situacao((int) $v2->curso_id, $aluno)->contagem);
    }

    // ─── Cenario ───────────────────────────────────────────────────────────

    /**
     * EAD v1 publicado com uma pasta: leitura (PDF), video e prova (2 questoes, nota 70).
     *
     * @return array{curso: Treinamento, leitura: ModuloItem, video: ModuloItem, prova_item: ModuloItem, prova: Prova}
     */
    private function cursoV1(): array
    {
        $curso = $this->criarCursoEad(['titulo' => 'Curso versionado '.Str::random(6)]);
        $pasta = Modulo::create(['treinamento_id' => $curso->id, 'titulo' => 'Pasta 1', 'ordem' => 1, 'carga_horaria' => 2]);

        $leitura = $this->item($pasta, TipoItem::PDF, 1, ['total_paginas' => 3]);
        $video = $this->item($pasta, TipoItem::VIDEO, 2);
        $provaItem = $this->item($pasta, TipoItem::PROVA, 3);
        $prova = Prova::create(['modulo_item_id' => $provaItem->id, 'nota_minima' => 70, 'max_tentativas' => 2]);
        foreach ([1, 2] as $q) {
            $questao = ProvaQuestao::create(['prova_id' => $prova->id, 'enunciado' => "Questao {$q}", 'ordem' => $q]);
            foreach ([1, 2, 3] as $a) {
                ProvaAlternativa::create(['prova_questao_id' => $questao->id, 'texto' => "Alt {$a}", 'correta' => $a === 1, 'ordem' => $a]);
            }
        }

        return ['curso' => $this->publicado($curso), 'leitura' => $leitura, 'video' => $video, 'prova_item' => $provaItem, 'prova' => $prova];
    }

    /** @param  array<string, mixed>  $extra */
    private function item(Modulo $pasta, TipoItem $tipo, int $ordem, array $extra = []): ModuloItem
    {
        return ModuloItem::create([
            'modulo_id' => $pasta->id,
            'tipo' => $tipo->value,
            'titulo' => $tipo->value.' '.$ordem,
            'ordem' => $ordem,
            'obrigatorio' => true,
        ] + $extra);
    }

    /**
     * Aluno com a v1 concluida: os tres itens concluidos e uma tentativa de prova
     * (aprovada ou nao).
     *
     * @param  array{curso: Treinamento, leitura: ModuloItem, video: ModuloItem, prova_item: ModuloItem, prova: Prova}  $v1
     * @return array{0: User, 1: Inscricao}
     */
    private function concluiu(array $v1, bool $provaAprovada = true): array
    {
        $aluno = $this->usuarioComPermissoes(['treinamento.cursos.view']);
        $inscricao = Inscricao::create([
            'treinamento_id' => $v1['curso']->id,
            'turma_id' => app(TurmaService::class)->padraoDe($v1['curso'])->id,
            'inscrito_type' => $aluno->getMorphClass(),
            'inscrito_id' => $aluno->getKey(),
            'status' => StatusInscricao::APROVADA->value,
            'data_inscricao' => now()->subMonth(),
            'data_aprovacao' => now()->subMonth(),
            'qr_code_token' => (string) Str::uuid(),
        ]);
        // concluido_em nao e mass assignable: so a conclusao grava.
        $inscricao->forceFill(['concluido_em' => now()->subWeek()])->save();

        foreach ([$v1['leitura'], $v1['video'], $v1['prova_item']] as $item) {
            ProgressoItem::create([
                'inscricao_id' => $inscricao->id,
                'modulo_item_id' => $item->id,
                'status' => StatusProgresso::CONCLUIDO->value,
                'posicao' => 0,
                'concluido_em' => now()->subWeek(),
            ]);
        }

        ProvaTentativa::create([
            'prova_id' => $v1['prova']->id,
            'inscricao_id' => $inscricao->id,
            'numero' => 1,
            'ordem' => [],
            'iniciada_em' => now()->subWeek(),
            'finalizada_em' => now()->subWeek(),
            'nota' => $provaAprovada ? 100 : 0,
            'aprovada' => $provaAprovada,
        ]);

        return [$aluno, $inscricao];
    }

    /**
     * Cria e publica a v2. Com $alterarVideo, o video da copia e marcado como alterado.
     *
     * @param  array{curso: Treinamento}  $v1
     */
    private function versaoPublicada(array $v1, bool $alterarVideo = false): Treinamento
    {
        $v2 = $this->versoes->criar($v1['curso'], $this->gestor)->rascunho;

        if ($alterarVideo) {
            $this->itensDe($v2)->firstWhere('tipo', TipoItem::VIDEO)->marcarAlterado();
        }

        return $this->publicado($v2)->fresh();
    }

    /** @return \Illuminate\Support\Collection<int, ModuloItem> */
    private function itensDe(Treinamento $versao): \Illuminate\Support\Collection
    {
        return ModuloItem::query()
            ->whereIn('modulo_id', Modulo::query()->where('treinamento_id', $versao->id)->select('id'))
            ->orderBy('ordem')
            ->get();
    }

    private function publicado(Treinamento $curso): Treinamento
    {
        $curso->forceFill([
            'publicado_em' => now(),
            'link_publico_slug' => $curso->link_publico_slug ?? 'versao-'.Str::lower(Str::random(10)),
        ])->save();

        return $curso;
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
