<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Models\User;
use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\CursoCronograma;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Prova;
use App\Modules\Treinamento\Models\ProvaQuestao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Video;
use App\Modules\Treinamento\Services\ConteudoCursoService;
use App\Modules\Treinamento\Services\ProvaConteudoService;
use App\Modules\Treinamento\Services\Versoes\MudancasDaVersao;
use App\Modules\Treinamento\Services\Versoes\NovaVersaoDoCursoService;
use App\Modules\Treinamento\Support\TravaDoConteudo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;

/**
 * Issue #88, regra 14: na versao EAD publicada (ou ja substituida por outra) o conteudo nao
 * muda mais; mudar exige uma nova versao. Cada mutacao de pasta, item, ordem e prova e
 * recusada com 422 e a mensagem da trava; no rascunho da nova versao e no presencial, as
 * mesmas mutacoes passam. A data do item no cronograma segue livre.
 */
class TravaDoConteudoTest extends TreinamentoGestorTestCase
{
    private User $gestor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gestor = $this->logarComo($this->usuarioComCargo('manager'));
    }

    public function test_versao_publicada_recusa_toda_mudanca_de_conteudo(): void
    {
        $cenario = $this->cenario($this->publicar($this->criarCursoEad()));

        $this->assertTodasRecusadas($cenario, TravaDoConteudo::PUBLICADA);
    }

    public function test_versao_substituida_recusa_toda_mudanca_de_conteudo(): void
    {
        $cenario = $this->cenario($this->publicar($this->criarCursoEad()));
        $v2 = app(NovaVersaoDoCursoService::class)->criar($cenario['curso'], $this->gestor)->rascunho;
        $this->publicar($v2);
        $cenario['curso'] = $cenario['curso']->fresh();

        $this->assertTodasRecusadas($cenario, TravaDoConteudo::SUBSTITUIDA);
    }

    public function test_rascunho_da_nova_versao_aceita_toda_mudanca_de_conteudo(): void
    {
        $v1 = $this->cenario($this->publicar($this->criarCursoEad()))['curso'];
        $v2 = app(NovaVersaoDoCursoService::class)->criar($v1, $this->gestor)->rascunho;

        $this->assertNull(TravaDoConteudo::motivo($v2));
        $this->assertTodasAceitas($this->cenarioDaCopia($v2));
    }

    public function test_versao_nunca_publicada_aceita_mudanca_de_conteudo(): void
    {
        $this->assertTodasAceitas($this->cenario($this->criarCursoEad()));
    }

    public function test_recusa_no_fluxo_inertia_volta_com_o_erro_da_trava(): void
    {
        $cenario = $this->cenario($this->publicar($this->criarCursoEad()));
        $origem = route('treinamentos.professor.conteudo', $cenario['curso']->id);

        $this->from($origem)
            ->post(route('treinamentos.professor.pastas.store', $cenario['curso']->id), ['titulo' => 'Nova'])
            ->assertRedirect($origem)
            ->assertSessionHasErrors(['conteudo' => TravaDoConteudo::PUBLICADA]);

        $this->from($origem)
            ->delete(route('treinamentos.professor.itens.destroy', [$cenario['curso']->id, $cenario['projeto']->id]))
            ->assertRedirect($origem)
            ->assertSessionHasErrors('conteudo');
        $this->assertNotSoftDeleted($cenario['projeto']->fresh());
    }

    public function test_excluir_item_recusado_nao_tira_a_data_do_cronograma(): void
    {
        $cenario = $this->cenario($this->criarCursoEad(['data_inicio' => now()->addDays(3)->toDateString(), 'data_fim' => now()->addDays(30)->toDateString()]));
        $this->put(route('treinamentos.professor.itens.agenda', [$cenario['curso']->id, $cenario['projeto']->id]), [
            'agenda_dia' => 1,
            'agenda_hora' => '08:00',
        ])->assertSessionHasNoErrors();
        $this->publicar($cenario['curso']);

        $this->deleteJson(route('treinamentos.professor.itens.destroy', [$cenario['curso']->id, $cenario['projeto']->id]))
            ->assertUnprocessable();

        $this->assertTrue(CursoCronograma::query()->where('modulo_item_id', $cenario['projeto']->id)->exists());
    }

    public function test_data_do_item_no_cronograma_segue_livre_na_versao_publicada(): void
    {
        $inicioDasAulas = now()->addDays(5)->startOfDay();
        $cenario = $this->cenario($this->publicar($this->criarCursoEad([
            'data_inicio' => $inicioDasAulas->toDateString(),
            'data_fim' => $inicioDasAulas->copy()->addDays(20)->toDateString(),
        ])));
        $rota = route('treinamentos.professor.itens.agenda', [$cenario['curso']->id, $cenario['projeto']->id]);

        // Dia 3 as 09:00 = dois dias depois do inicio das aulas da Turma 1.
        $this->put($rota, ['agenda_dia' => 3, 'agenda_hora' => '09:00'])->assertSessionHasNoErrors();

        $entrada = CursoCronograma::query()->where('modulo_item_id', $cenario['projeto']->id)->first();
        $this->assertNotNull($entrada);
        $this->assertSame($inicioDasAulas->copy()->addDays(2)->setTime(9, 0)->format('Y-m-d H:i'), $entrada->inicio->format('Y-m-d H:i'));

        // Dia vazio tira o item do cronograma.
        $this->put($rota, ['agenda_dia' => ''])->assertSessionHasNoErrors();
        $this->assertFalse(CursoCronograma::query()->where('modulo_item_id', $cenario['projeto']->id)->exists());
    }

    public function test_data_do_item_de_outro_curso_pela_url_da_404(): void
    {
        $outro = $this->cenario($this->criarCursoEad());
        $curso = $this->publicar($this->criarCursoEad());

        $this->put(route('treinamentos.professor.itens.agenda', [$curso->id, $outro['projeto']->id]), ['agenda_dia' => ''])
            ->assertNotFound();
    }

    public function test_presencial_nunca_trava_mesmo_publicado(): void
    {
        $curso = $this->publicar($this->criarCurso());
        $conteudo = app(ConteudoCursoService::class);

        $this->assertNull(TravaDoConteudo::motivo($curso));

        // Pelo servico: as rotas do presencial dependem da abertura da area do curso (outra frente).
        $pasta = $conteudo->criarPasta($curso, ['titulo' => 'Aula 1']);
        $item = $conteudo->criarItem($pasta, ['tipo' => 'PROJETO', 'titulo' => 'Atividade', 'obrigatorio' => true, 'carga_horaria_minutos' => 50], null);
        $conteudo->atualizarItem($item, ['titulo' => 'Atividade revista', 'obrigatorio' => true, 'carga_horaria_minutos' => 60], null);
        $conteudo->atualizarPasta($pasta, ['titulo' => 'Aula 1 revista']);
        $conteudo->reordenarPastas($curso, [$pasta->id]);
        $conteudo->reordenarItens($pasta, [$item->id]);
        $conteudo->excluirItem($item);
        $conteudo->excluirPasta($pasta);

        $this->assertSoftDeleted($pasta);
    }

    public function test_presencial_publicado_edita_pasta_e_item_pelas_rotas(): void
    {
        $curso = $this->publicar($this->criarCurso());
        $r = fn (string $nome, array $params = []) => route("treinamentos.professor.{$nome}", [$curso->id, ...$params]);

        $resposta = $this->post($r('pastas.store'), ['titulo' => 'Aula 1']);
        if ($resposta->status() === 404) {
            $this->markTestSkipped('O conteudo do presencial pelas rotas chega com a abertura da area do curso para o presencial (outra frente da issue #88).');
        }
        $resposta->assertSessionHasNoErrors();

        $pasta = Modulo::query()->porTreinamento($curso->id)->firstOrFail();
        // Criado pelo servico: os tipos aceitos no presencial sao da outra frente.
        $item = app(ConteudoCursoService::class)->criarItem($pasta, ['tipo' => 'PROJETO', 'titulo' => 'Atividade', 'obrigatorio' => true, 'carga_horaria_minutos' => 50], null);

        $this->put($r('pastas.update', [$pasta->id]), ['titulo' => 'Aula 1 revista'])->assertSessionHasNoErrors();
        $this->post($r('pastas.ordem'), ['ids' => [$pasta->id]])->assertSessionHasNoErrors();
        $this->post($r('itens.update', [$item->id]), ['titulo' => 'Atividade revista', 'obrigatorio' => true, 'carga_horaria_minutos' => 60])->assertSessionHasNoErrors();
        $this->post($r('itens.ordem', [$pasta->id]), ['ids' => [$item->id]])->assertSessionHasNoErrors();

        $this->assertSame('Aula 1 revista', $pasta->fresh()->titulo);
        $this->assertSame(60, $item->fresh()->carga_horaria_minutos);

        $this->delete($r('itens.destroy', [$item->id]))->assertSessionHasNoErrors();
        $this->delete($r('pastas.destroy', [$pasta->id]))->assertSessionHasNoErrors();
        $this->assertSoftDeleted($pasta->fresh());
    }

    public function test_telas_de_conteudo_e_provas_recebem_a_trava_e_o_atalho_de_nova_versao(): void
    {
        $curso = $this->cenario($this->publicar($this->criarCursoEad()))['curso'];

        foreach (['conteudo', 'provas'] as $tela) {
            $this->get(route("treinamentos.professor.{$tela}", $curso->id))
                ->assertInertia(fn (AssertableInertia $pagina) => $pagina
                    ->where('trava.travada', true)
                    ->where('trava.motivo', TravaDoConteudo::PUBLICADA)
                    ->where('trava.pode_criar_versao', true)
                    ->where('trava.pode_continuar_rascunho', false));
        }

        $rascunho = app(NovaVersaoDoCursoService::class)->criar($curso, $this->gestor)->rascunho;

        $this->get(route('treinamentos.professor.conteudo', $curso->id))
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina
                ->where('trava.pode_criar_versao', false)
                ->where('trava.pode_continuar_rascunho', true)
                ->where('trava.rascunho_id', $rascunho->id));

        $this->get(route('treinamentos.professor.conteudo', $rascunho->id))
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina
                ->where('trava.travada', false)
                ->where('trava.motivo', null));
    }

    public function test_rascunho_sem_mudanca_avisa_ao_publicar_e_qualquer_mudanca_tira_o_aviso(): void
    {
        $v1 = $this->cenario($this->publicar($this->criarCursoEad()))['curso'];
        $v2 = app(NovaVersaoDoCursoService::class)->criar($v1, $this->gestor)->rascunho;
        $copia = $this->cenarioDaCopia($v2);
        $mudancas = app(MudancasDaVersao::class);

        $this->assertTrue($mudancas->semMudanca($v2));
        $this->assertFalse($mudancas->semMudanca($v1), 'Versao publicada nao e rascunho.');
        $this->get(route('treinamentos.professor.conteudo', $v2->id))
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('sem_mudanca', true));

        // Mudar so o tempo do item ja e mudanca de conteudo (a carga horaria muda).
        app(ConteudoCursoService::class)->atualizarItem($copia['projeto'], ['titulo' => 'Projeto', 'obrigatorio' => true, 'carga_horaria_minutos' => 31], null);
        $this->assertFalse($mudancas->semMudanca($v2->fresh()));
    }

    public function test_rascunho_com_questao_nova_ou_pasta_nova_nao_e_sem_mudanca(): void
    {
        $v1 = $this->cenario($this->publicar($this->criarCursoEad()))['curso'];
        $v2 = app(NovaVersaoDoCursoService::class)->criar($v1, $this->gestor)->rascunho;
        $mudancas = app(MudancasDaVersao::class);

        app(ProvaConteudoService::class)->criarQuestao($this->cenarioDaCopia($v2)['prova'], $this->questao('Nova'));
        $this->assertFalse($mudancas->semMudanca($v2));

        $v1b = $this->cenario($this->publicar($this->criarCursoEad()))['curso'];
        $v2b = app(NovaVersaoDoCursoService::class)->criar($v1b, $this->gestor)->rascunho;
        app(ConteudoCursoService::class)->criarPasta($v2b, ['titulo' => 'Pasta extra']);
        $this->assertFalse($mudancas->semMudanca($v2b));
    }

    // ---- Cenario ----------------------------------------------------------

    /**
     * Curso com uma pasta, um projeto, um video e uma prova com duas questoes; tudo montado
     * antes de publicar (pelos servicos, que ja conferem a trava).
     *
     * @return array{curso: Treinamento, pasta: Modulo, projeto: ModuloItem, video: ModuloItem, prova: Prova, questao: ProvaQuestao}
     */
    private function cenario(Treinamento $curso): array
    {
        $publicado = $curso->publicado_em;
        $curso->forceFill(['publicado_em' => null, 'link_publico_slug' => null])->save();

        $conteudo = app(ConteudoCursoService::class);
        $pasta = $conteudo->criarPasta($curso, ['titulo' => 'Pasta 1']);
        $projeto = $conteudo->criarItem($pasta, ['tipo' => 'PROJETO', 'titulo' => 'Projeto', 'obrigatorio' => true, 'carga_horaria_minutos' => 30], null);
        $video = $conteudo->criarItem($pasta, ['tipo' => 'VIDEO', 'titulo' => 'Video', 'obrigatorio' => true, 'carga_horaria_minutos' => 15], null);
        $itemProva = $conteudo->criarItem($pasta, ['tipo' => 'PROVA', 'titulo' => 'Prova', 'obrigatorio' => true, 'carga_horaria_minutos' => 20], null);
        $prova = $itemProva->prova()->firstOrFail();
        $provas = app(ProvaConteudoService::class);
        $questao = $provas->criarQuestao($prova, $this->questao('Primeira'));
        $provas->criarQuestao($prova, $this->questao('Segunda'));

        if ($publicado !== null) {
            $this->publicar($curso);
        }

        return ['curso' => $curso->fresh(), 'pasta' => $pasta, 'projeto' => $projeto, 'video' => $video, 'prova' => $prova, 'questao' => $questao];
    }

    /** O mesmo cenario, achado na copia feita pela nova versao. */
    private function cenarioDaCopia(Treinamento $copia): array
    {
        $pasta = Modulo::query()->porTreinamento($copia->id)->firstOrFail();
        $itens = ModuloItem::query()->where('modulo_id', $pasta->id)->get()->keyBy(fn (ModuloItem $i) => $i->tipo->value);
        $prova = Prova::query()->where('modulo_item_id', $itens[TipoItem::PROVA->value]->id)->firstOrFail();

        return [
            'curso' => $copia,
            'pasta' => $pasta,
            'projeto' => $itens[TipoItem::PROJETO->value],
            'video' => $itens[TipoItem::VIDEO->value],
            'prova' => $prova,
            'questao' => ProvaQuestao::query()->where('prova_id', $prova->id)->orderBy('ordem')->firstOrFail(),
        ];
    }

    private function publicar(Treinamento $curso): Treinamento
    {
        $curso->forceFill([
            'publicado_em' => now(),
            'link_publico_slug' => $curso->link_publico_slug ?? 'curso-'.Str::lower(Str::random(10)),
        ])->save();

        return $curso;
    }

    /** @return array{enunciado: string, alternativas: list<array{texto: string, correta: bool}>} */
    private function questao(string $enunciado): array
    {
        return [
            'enunciado' => $enunciado,
            'alternativas' => [['texto' => 'Certa', 'correta' => true], ['texto' => 'Errada', 'correta' => false]],
        ];
    }

    // ---- Mutacoes ---------------------------------------------------------

    /**
     * Toda mutacao de conteudo pelas rotas da area do professor, em JSON (422 na recusa).
     *
     * @param  array<string, mixed>  $c
     * @return array<string, \Closure(): TestResponse>
     */
    private function mutacoes(array $c): array
    {
        $id = $c['curso']->id;
        $r = fn (string $nome, array $params = []) => route("treinamentos.professor.{$nome}", [$id, ...$params]);
        $video = Video::query()->create(['titulo' => 'Aula gravada', 'user_id' => $this->gestor->id]);
        $item = ['titulo' => 'Projeto revisto', 'obrigatorio' => true, 'carga_horaria_minutos' => 40];

        return [
            'criar pasta' => fn () => $this->postJson($r('pastas.store'), ['titulo' => 'Pasta nova']),
            'editar pasta' => fn () => $this->putJson($r('pastas.update', [$c['pasta']->id]), ['titulo' => 'Pasta revista']),
            'reordenar pastas' => fn () => $this->postJson($r('pastas.ordem'), ['ids' => Modulo::query()->porTreinamento($id)->orderByDesc('ordem')->pluck('id')->all()]),
            'criar item' => fn () => $this->postJson($r('itens.store', [$c['pasta']->id]), ['tipo' => 'PROJETO', 'titulo' => 'Novo', 'obrigatorio' => true, 'carga_horaria_minutos' => 10]),
            'editar item' => fn () => $this->postJson($r('itens.update', [$c['projeto']->id]), $item),
            'reordenar itens' => fn () => $this->postJson($r('itens.ordem', [$c['pasta']->id]), ['ids' => ModuloItem::query()->where('modulo_id', $c['pasta']->id)->orderByDesc('ordem')->pluck('id')->all()]),
            'vincular video' => fn () => $this->putJson($r('itens.video.vincular', [$c['video']->id]), ['video_id' => $video->id]),
            'desvincular video' => fn () => $this->deleteJson($r('itens.video.desvincular', [$c['video']->id])),
            'configurar prova' => fn () => $this->putJson($r('provas.update', [$c['prova']->id]), ['nota_minima' => 80, 'max_tentativas' => 2]),
            'criar questao' => fn () => $this->postJson($r('provas.questoes.store', [$c['prova']->id]), $this->questao('Nova')),
            'editar questao' => fn () => $this->putJson($r('provas.questoes.update', [$c['prova']->id, $c['questao']->id]), $this->questao('Revista')),
            'reordenar questoes' => fn () => $this->postJson($r('provas.questoes.ordem', [$c['prova']->id]), ['ids' => ProvaQuestao::query()->where('prova_id', $c['prova']->id)->orderByDesc('ordem')->pluck('id')->all()]),
            'importar questoes' => fn () => $this->postJson($r('provas.importar', [$c['prova']->id]), ['arquivo' => UploadedFile::fake()->createWithContent('prova.pdf', "%PDF-1.4\n%%EOF\n")]),
            'questoes em lote' => fn () => $this->postJson($r('provas.questoes.lote', [$c['prova']->id]), ['questoes' => [$this->questao('Do lote')]]),
            'excluir questao' => fn () => $this->deleteJson($r('provas.questoes.destroy', [$c['prova']->id, $c['questao']->id])),
            'excluir item' => fn () => $this->deleteJson($r('itens.destroy', [$c['projeto']->id])),
            'excluir pasta' => fn () => $this->deleteJson($r('pastas.destroy', [$c['pasta']->id])),
        ];
    }

    /** @param  array<string, mixed>  $cenario */
    private function assertTodasRecusadas(array $cenario, string $motivo): void
    {
        $antes = $this->retrato($cenario['curso']);

        foreach ($this->mutacoes($cenario) as $nome => $mutacao) {
            $resposta = $mutacao();
            $this->assertSame(422, $resposta->status(), "{$nome}: esperava 422, veio {$resposta->status()}.");
            $this->assertSame($motivo, $resposta->json('errors.conteudo.0'), "{$nome}: mensagem da trava.");
        }

        $this->assertSame($antes, $this->retrato($cenario['curso']), 'Nada do conteudo pode ter mudado.');
    }

    /** @param  array<string, mixed>  $cenario */
    private function assertTodasAceitas(array $cenario): void
    {
        foreach ($this->mutacoes($cenario) as $nome => $mutacao) {
            $resposta = $mutacao();
            $this->assertLessThan(400, $resposta->status(), "{$nome}: falhou com {$resposta->status()} ({$resposta->getContent()}).");
            $resposta->assertSessionHasNoErrors();
        }

        $this->assertSoftDeleted($cenario['pasta']->fresh());
    }

    /**
     * Tudo o que as mutacoes poderiam mudar, para provar que a recusa nao gravou nada.
     *
     * @return array<string, mixed>
     */
    private function retrato(Treinamento $curso): array
    {
        $pastas = Modulo::withTrashed()->where('treinamento_id', $curso->id)->orderBy('id')->get();
        $itens = ModuloItem::withTrashed()->whereIn('modulo_id', $pastas->pluck('id'))->orderBy('id')->get();
        $provas = Prova::query()->whereIn('modulo_item_id', $itens->pluck('id'))->orderBy('id')->get();
        $questoes = ProvaQuestao::withTrashed()->whereIn('prova_id', $provas->pluck('id'))->orderBy('id')->get();

        return [
            'pastas' => $pastas->map->only(['id', 'titulo', 'ordem', 'deleted_at'])->all(),
            'itens' => $itens->map->only(['id', 'titulo', 'ordem', 'video_id', 'carga_horaria_minutos', 'deleted_at'])->all(),
            'provas' => $provas->map->only(['id', 'nota_minima', 'max_tentativas'])->all(),
            'questoes' => $questoes->map->only(['id', 'enunciado', 'ordem', 'deleted_at'])->all(),
        ];
    }
}
