<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Models\User;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Enums\StatusProgresso;
use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Exceptions\TentativaEncerrada;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\ProgressoItem;
use App\Modules\Treinamento\Models\Prova;
use App\Modules\Treinamento\Models\ProvaAlternativa;
use App\Modules\Treinamento\Models\ProvaLiberacao;
use App\Modules\Treinamento\Models\ProvaQuestao;
use App\Modules\Treinamento\Models\ProvaResposta;
use App\Modules\Treinamento\Models\ProvaTentativa;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\ProvaService;
use App\Modules\Treinamento\Services\TurmaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;

/**
 * Issue #86: prova com perguntas variaveis e o service de execucao. Cobre o
 * sorteio congelado na tentativa, o autosave da resposta, a correcao no
 * backend (nota, aprovada, correta), o limite de tentativas com a liberacao
 * do professor e as travas (prova bloqueada, tentativa enviada, tentativa de
 * outra inscricao).
 */
class ProvaServiceTest extends TreinamentoGestorTestCase
{
    private ProvaService $provas;

    protected function setUp(): void
    {
        parent::setUp();

        $this->provas = app(ProvaService::class);
    }

    // ─── Sorteio ───────────────────────────────────────────────────────────

    public function test_iniciar_sorteia_todas_as_questoes_e_alternativas_e_congela_a_ordem(): void
    {
        $cenario = $this->cursoComProva(questoes: 4);
        $inscricao = $this->inscrever($cenario['curso']);

        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);

        $this->assertSame(1, $tentativa->numero);
        $this->assertNotNull($tentativa->iniciada_em);
        $this->assertNull($tentativa->finalizada_em);
        $this->assertTrue($tentativa->estaAberta());

        // A ordem e uma permutacao das questoes, e cada questao uma permutacao das suas alternativas.
        $this->assertEqualsCanonicalizing(
            array_keys($cenario['gabarito']),
            array_column($tentativa->ordem, 'questao_id'),
        );
        foreach ($tentativa->ordem as $linha) {
            $this->assertEqualsCanonicalizing(
                $cenario['alternativas'][$linha['questao_id']],
                $linha['alternativas'],
            );
        }

        // Congelada: a mesma ordem volta do banco.
        $this->assertSame($tentativa->ordem, ProvaTentativa::query()->findOrFail($tentativa->id)->ordem);
    }

    public function test_questao_sem_alternativa_ativa_fica_fora_do_sorteio(): void
    {
        $cenario = $this->cursoComProva(questoes: 2);
        $semAlternativa = ProvaQuestao::create(['prova_id' => $cenario['prova']->id, 'enunciado' => 'Sem alternativa', 'ordem' => 99]);
        $inscricao = $this->inscrever($cenario['curso']);

        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);

        $this->assertNotContains($semAlternativa->id, array_column($tentativa->ordem, 'questao_id'));
        $this->assertCount(2, $tentativa->ordem);
    }

    public function test_alunos_diferentes_recebem_ordens_diferentes(): void
    {
        $cenario = $this->cursoComProva(questoes: 6);

        // 6 questoes = 720 ordens; 8 alunos com a mesma ordem por acaso e praticamente impossivel.
        $ordens = [];
        for ($i = 0; $i < 8; $i++) {
            $tentativa = $this->provas->iniciar($this->inscrever($cenario['curso']), $cenario['item']);
            $ordens[] = implode(',', array_column($tentativa->ordem, 'questao_id'));
        }

        $this->assertGreaterThan(1, count(array_unique($ordens)), 'O sorteio devolveu sempre a mesma ordem.');
    }

    public function test_iniciar_de_novo_retoma_a_tentativa_aberta_sem_sortear_outra(): void
    {
        $cenario = $this->cursoComProva(questoes: 3);
        $inscricao = $this->inscrever($cenario['curso']);

        $primeira = $this->provas->iniciar($inscricao, $cenario['item']);
        $segunda = $this->provas->iniciar($inscricao, $cenario['item']);

        $this->assertSame($primeira->id, $segunda->id);
        $this->assertSame($primeira->ordem, $segunda->ordem);
        $this->assertSame(1, ProvaTentativa::query()->where('inscricao_id', $inscricao->id)->count());
    }

    public function test_prova_sem_questoes_nao_abre(): void
    {
        $cenario = $this->cursoComProva(questoes: 0);
        $inscricao = $this->inscrever($cenario['curso']);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Esta prova ainda nao tem questoes.');

        $this->provas->iniciar($inscricao, $cenario['item']);
    }

    public function test_prova_fica_bloqueada_ate_concluir_o_item_obrigatorio_da_pasta(): void
    {
        $cenario = $this->cursoComProva(questoes: 2, comLeituraAntes: true);
        $inscricao = $this->inscrever($cenario['curso']);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('Esta prova ainda está bloqueada.');

        $this->provas->iniciar($inscricao, $cenario['item']);
    }

    public function test_item_que_nao_e_prova_responde_404(): void
    {
        $cenario = $this->cursoComProva(questoes: 1, comLeituraAntes: true);

        $this->expectException(ModelNotFoundException::class);

        $this->provas->daItem($cenario['leitura']);
    }

    // ─── Resposta (autosave) ───────────────────────────────────────────────

    public function test_responder_grava_e_troca_a_resposta_da_questao(): void
    {
        $cenario = $this->cursoComProva(questoes: 2);
        $inscricao = $this->inscrever($cenario['curso']);
        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);
        $questaoId = $tentativa->ordem[0]['questao_id'];
        [$primeira, $segunda] = $tentativa->ordem[0]['alternativas'];

        $this->provas->responder($inscricao, $cenario['item'], $tentativa->id, $questaoId, $primeira);
        $this->provas->responder($inscricao, $cenario['item'], $tentativa->id, $questaoId, $segunda);

        $respostas = ProvaResposta::query()->where('prova_tentativa_id', $tentativa->id)->get();
        $this->assertCount(1, $respostas);
        $this->assertSame($segunda, $respostas->first()->prova_alternativa_id);
    }

    public function test_responder_com_alternativa_de_outra_questao_e_recusado(): void
    {
        $cenario = $this->cursoComProva(questoes: 2);
        $inscricao = $this->inscrever($cenario['curso']);
        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);
        $questaoId = $tentativa->ordem[0]['questao_id'];
        $deOutraQuestao = $tentativa->ordem[1]['alternativas'][0];

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Resposta invalida para esta tentativa.');

        $this->provas->responder($inscricao, $cenario['item'], $tentativa->id, $questaoId, $deOutraQuestao);
    }

    public function test_tentativa_de_outra_inscricao_nao_e_encontrada(): void
    {
        $cenario = $this->cursoComProva(questoes: 2);
        $dona = $this->inscrever($cenario['curso']);
        $intrusa = $this->inscrever($cenario['curso']);
        $tentativa = $this->provas->iniciar($dona, $cenario['item']);

        $this->expectException(ModelNotFoundException::class);

        $this->provas->enviar($intrusa, $cenario['item'], $tentativa->id);
    }

    // ─── Envio e correcao ──────────────────────────────────────────────────

    public function test_enviar_corrige_no_backend_e_aprova_quem_atinge_a_nota_minima(): void
    {
        $cenario = $this->cursoComProva(questoes: 4, notaMinima: 70);
        $inscricao = $this->inscrever($cenario['curso']);
        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);

        // 3 certas e 1 errada: 75%.
        $this->responderTudo($inscricao, $cenario, $tentativa, erradas: 1);

        $enviada = $this->provas->enviar($inscricao, $cenario['item'], $tentativa->id);

        $this->assertSame(75.0, $enviada->nota);
        $this->assertTrue($enviada->aprovada);
        $this->assertNotNull($enviada->finalizada_em);
        $this->assertSame(3, ProvaResposta::query()->where('prova_tentativa_id', $tentativa->id)->where('correta', true)->count());
        $this->assertSame(1, ProvaResposta::query()->where('prova_tentativa_id', $tentativa->id)->where('correta', false)->count());
        $this->assertSame(StatusProgresso::CONCLUIDO, $this->progressoDoItem($inscricao, $cenario['item'])?->status);
    }

    public function test_reprovado_nao_conclui_o_item_da_prova(): void
    {
        $cenario = $this->cursoComProva(questoes: 4, notaMinima: 70);
        $inscricao = $this->inscrever($cenario['curso']);
        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);

        // 2 certas e 2 erradas: 50%.
        $this->responderTudo($inscricao, $cenario, $tentativa, erradas: 2);

        $enviada = $this->provas->enviar($inscricao, $cenario['item'], $tentativa->id);

        $this->assertSame(50.0, $enviada->nota);
        $this->assertFalse($enviada->aprovada);
        $this->assertNotSame(StatusProgresso::CONCLUIDO, $this->progressoDoItem($inscricao, $cenario['item'])?->status);
    }

    public function test_questao_sem_resposta_conta_como_errada(): void
    {
        $cenario = $this->cursoComProva(questoes: 4, notaMinima: 50);
        $inscricao = $this->inscrever($cenario['curso']);
        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);

        // Responde certo so a primeira questao: 1 de 4.
        $primeira = $tentativa->ordem[0]['questao_id'];
        $this->provas->responder($inscricao, $cenario['item'], $tentativa->id, $primeira, $cenario['gabarito'][$primeira]);

        $enviada = $this->provas->enviar($inscricao, $cenario['item'], $tentativa->id);

        $this->assertSame(25.0, $enviada->nota);
        $this->assertFalse($enviada->aprovada);
    }

    public function test_nota_exatamente_na_minima_aprova(): void
    {
        $cenario = $this->cursoComProva(questoes: 2, notaMinima: 50);
        $inscricao = $this->inscrever($cenario['curso']);
        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);

        $this->responderTudo($inscricao, $cenario, $tentativa, erradas: 1);

        $this->assertTrue($this->provas->enviar($inscricao, $cenario['item'], $tentativa->id)->aprovada);
    }

    public function test_alternativa_correta_excluida_depois_do_sorteio_ainda_vale_o_acerto(): void
    {
        $cenario = $this->cursoComProva(questoes: 1, notaMinima: 100);
        $inscricao = $this->inscrever($cenario['curso']);
        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);
        $questaoId = $tentativa->ordem[0]['questao_id'];
        $correta = $cenario['gabarito'][$questaoId];
        $this->provas->responder($inscricao, $cenario['item'], $tentativa->id, $questaoId, $correta);

        // O professor exclui (soft delete) a alternativa no meio da prova.
        ProvaAlternativa::query()->findOrFail($correta)->delete();

        $enviada = $this->provas->enviar($inscricao, $cenario['item'], $tentativa->id);

        $this->assertSame(100.0, $enviada->nota);
        $this->assertTrue($enviada->aprovada);
    }

    public function test_tentativa_enviada_nao_aceita_resposta_nem_novo_envio(): void
    {
        $cenario = $this->cursoComProva(questoes: 2);
        $inscricao = $this->inscrever($cenario['curso']);
        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);
        $this->provas->enviar($inscricao, $cenario['item'], $tentativa->id);
        $questaoId = $tentativa->ordem[0]['questao_id'];

        $this->assertLanca(TentativaEncerrada::class, fn () => $this->provas->responder(
            $inscricao, $cenario['item'], $tentativa->id, $questaoId, $tentativa->ordem[0]['alternativas'][0],
        ));
        $this->assertLanca(TentativaEncerrada::class, fn () => $this->provas->enviar($inscricao, $cenario['item'], $tentativa->id));

        // O primeiro envio nao foi recalculado.
        $this->assertSame(0.0, ProvaTentativa::query()->findOrFail($tentativa->id)->nota);
    }

    // ─── Limite de tentativas ──────────────────────────────────────────────

    public function test_tentativas_esgotadas_bloqueiam_nova_tentativa(): void
    {
        $cenario = $this->cursoComProva(questoes: 2, maxTentativas: 1);
        $inscricao = $this->inscrever($cenario['curso']);
        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);
        $this->provas->enviar($inscricao, $cenario['item'], $tentativa->id);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('As tentativas desta prova se esgotaram.');

        $this->provas->iniciar($inscricao, $cenario['item']);
    }

    public function test_liberacao_do_professor_abre_mais_uma_tentativa(): void
    {
        $cenario = $this->cursoComProva(questoes: 2, maxTentativas: 1);
        $inscricao = $this->inscrever($cenario['curso']);
        $primeira = $this->provas->iniciar($inscricao, $cenario['item']);
        $this->provas->enviar($inscricao, $cenario['item'], $primeira->id);

        ProvaLiberacao::create([
            'prova_id' => $cenario['prova']->id,
            'inscricao_id' => $inscricao->id,
            'quantidade' => 1,
            'liberado_por' => $this->usuarioComPermissoes(['treinamento.cursos.view'])->id,
        ]);

        $segunda = $this->provas->iniciar($inscricao, $cenario['item']);

        $this->assertNotSame($primeira->id, $segunda->id);
        $this->assertSame(2, $segunda->numero);
    }

    public function test_aprovado_nao_abre_nova_tentativa(): void
    {
        $cenario = $this->cursoComProva(questoes: 2, notaMinima: 50, maxTentativas: 3);
        $inscricao = $this->inscrever($cenario['curso']);
        $tentativa = $this->provas->iniciar($inscricao, $cenario['item']);
        $this->responderTudo($inscricao, $cenario, $tentativa, erradas: 0);
        $this->provas->enviar($inscricao, $cenario['item'], $tentativa->id);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Voce ja foi aprovado nesta prova.');

        $this->provas->iniciar($inscricao, $cenario['item']);
    }

    // ─── Cenario ───────────────────────────────────────────────────────────

    /**
     * EAD sem tutoria (sem calendario: as aulas ja comecaram), publicado, com uma pasta
     * cuja prova obrigatoria tem N questoes de 3 alternativas (1 correta).
     *
     * @return array{curso: Treinamento, item: ModuloItem, prova: Prova, leitura: ?ModuloItem, gabarito: array<int, int>, alternativas: array<int, list<int>>}
     */
    private function cursoComProva(int $questoes, float $notaMinima = 70, int $maxTentativas = 3, bool $comLeituraAntes = false): array
    {
        $curso = $this->criarCursoEad([
            'publicado_em' => now(),
            'link_publico_slug' => 'prova-'.Str::lower(Str::random(10)),
        ]);
        $modulo = Modulo::create(['treinamento_id' => $curso->id, 'titulo' => 'Pasta 1', 'ordem' => 1, 'carga_horaria' => 1]);

        $leitura = $comLeituraAntes ? ModuloItem::create([
            'modulo_id' => $modulo->id,
            'tipo' => TipoItem::PDF->value,
            'titulo' => 'Leitura obrigatoria',
            'ordem' => 1,
            'obrigatorio' => true,
            'total_paginas' => 1,
        ]) : null;

        $item = ModuloItem::create([
            'modulo_id' => $modulo->id,
            'tipo' => TipoItem::PROVA->value,
            'titulo' => 'Prova final',
            'ordem' => 2,
            'obrigatorio' => true,
        ]);
        $prova = Prova::create(['modulo_item_id' => $item->id, 'nota_minima' => $notaMinima, 'max_tentativas' => $maxTentativas]);

        $gabarito = [];
        $alternativas = [];
        for ($q = 1; $q <= $questoes; $q++) {
            $questao = ProvaQuestao::create(['prova_id' => $prova->id, 'enunciado' => "Questao {$q}", 'ordem' => $q]);
            for ($a = 1; $a <= 3; $a++) {
                $alternativa = ProvaAlternativa::create([
                    'prova_questao_id' => $questao->id,
                    'texto' => "Alternativa {$a}",
                    'correta' => $a === 1,
                    'ordem' => $a,
                ]);
                $alternativas[$questao->id][] = $alternativa->id;
                if ($a === 1) {
                    $gabarito[$questao->id] = $alternativa->id;
                }
            }
        }

        return ['curso' => $curso->refresh(), 'item' => $item, 'prova' => $prova, 'leitura' => $leitura, 'gabarito' => $gabarito, 'alternativas' => $alternativas];
    }

    private function inscrever(Treinamento $curso): Inscricao
    {
        /** @var User $aluno */
        $aluno = $this->usuarioComPermissoes(['treinamento.cursos.view']);

        return Inscricao::create([
            'treinamento_id' => $curso->id,
            'turma_id' => app(TurmaService::class)->padraoDe($curso)->id,
            'inscrito_type' => $aluno->getMorphClass(),
            'inscrito_id' => $aluno->getKey(),
            'status' => StatusInscricao::APROVADA->value,
            'data_inscricao' => now(),
            'data_aprovacao' => now(),
            'qr_code_token' => (string) Str::uuid(),
        ]);
    }

    /**
     * Responde todas as questoes da tentativa: as $erradas primeiras com uma alternativa errada,
     * o resto com a correta.
     *
     * @param  array{item: ModuloItem, gabarito: array<int, int>}  $cenario
     */
    private function responderTudo(Inscricao $inscricao, array $cenario, ProvaTentativa $tentativa, int $erradas): void
    {
        foreach ($tentativa->ordem as $posicao => $linha) {
            $correta = $cenario['gabarito'][$linha['questao_id']];
            $alternativa = $posicao < $erradas
                ? collect($linha['alternativas'])->first(fn (int $id) => $id !== $correta)
                : $correta;

            $this->provas->responder($inscricao, $cenario['item'], $tentativa->id, $linha['questao_id'], $alternativa);
        }
    }

    private function progressoDoItem(Inscricao $inscricao, ModuloItem $item): ?ProgressoItem
    {
        return ProgressoItem::query()
            ->where('inscricao_id', $inscricao->id)
            ->where('modulo_item_id', $item->id)
            ->first();
    }

    /** @param  class-string<\Throwable>  $classe */
    private function assertLanca(string $classe, callable $acao): void
    {
        try {
            $acao();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($classe, $e);

            return;
        }

        $this->fail("Esperava {$classe}.");
    }
}
