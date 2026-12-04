<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Models\User;
use App\Modules\Treinamento\Exceptions\PublicacaoBloqueada;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\ConteudoCursoService;
use App\Modules\Treinamento\Services\Versoes\NovaVersaoDoCursoService;
use App\Modules\Treinamento\Services\VerificacaoPublicacaoService;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

/**
 * Issue #88, regra 12: todo item tem tempo, em minutos, obrigatorio no cadastro e na
 * edicao. A carga da pasta e a soma dos itens (sem campo manual), a nova versao copia o
 * tempo, e item sem tempo vira pendencia so numa publicacao nova: curso ja publicado com
 * item antigo segue como esta.
 */
class CargaHorariaDoItemTest extends TreinamentoGestorTestCase
{
    private User $gestor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gestor = $this->logarComo($this->usuarioComCargo('manager'));
    }

    public function test_tempo_do_item_e_obrigatorio_ao_criar_e_ao_editar(): void
    {
        $curso = $this->criarCursoEad();
        $pasta = app(ConteudoCursoService::class)->criarPasta($curso, ['titulo' => 'Pasta']);
        $criar = route('treinamentos.professor.itens.store', [$curso->id, $pasta->id]);
        $base = ['tipo' => 'PROJETO', 'titulo' => 'Projeto', 'obrigatorio' => true];

        $this->postJson($criar, $base)->assertUnprocessable()->assertJsonValidationErrors('carga_horaria_minutos');
        $this->postJson($criar, $base + ['carga_horaria_minutos' => 0])->assertJsonValidationErrors('carga_horaria_minutos');
        $this->postJson($criar, $base + ['carga_horaria_minutos' => 'meia hora'])->assertJsonValidationErrors('carga_horaria_minutos');
        $this->assertSame(0, ModuloItem::query()->where('modulo_id', $pasta->id)->count());

        $this->post($criar, $base + ['carga_horaria_minutos' => 45])->assertSessionHasNoErrors();
        $item = ModuloItem::query()->where('modulo_id', $pasta->id)->firstOrFail();
        $this->assertSame(45, $item->carga_horaria_minutos);

        $editar = route('treinamentos.professor.itens.update', [$curso->id, $item->id]);
        $this->postJson($editar, ['titulo' => 'Projeto', 'obrigatorio' => true])->assertJsonValidationErrors('carga_horaria_minutos');
        $this->post($editar, ['titulo' => 'Projeto', 'obrigatorio' => true, 'carga_horaria_minutos' => 50])->assertSessionHasNoErrors();
        $this->assertSame(50, $item->fresh()->carga_horaria_minutos);
    }

    public function test_carga_da_pasta_e_a_soma_dos_itens_em_horas_arredondadas_para_cima(): void
    {
        $curso = $this->criarCursoEad();
        $conteudo = app(ConteudoCursoService::class);
        $pasta = $conteudo->criarPasta($curso, ['titulo' => 'Pasta']);
        $this->assertSame(0, $pasta->fresh()->carga_horaria);

        $a = $conteudo->criarItem($pasta, $this->item('A', 30), null);
        $this->assertSame(1, $pasta->fresh()->carga_horaria);

        $conteudo->criarItem($pasta, $this->item('B', 45), null);
        $this->assertSame(2, $pasta->fresh()->carga_horaria, '75 min viram 2 h.');

        $conteudo->atualizarItem($a, $this->item('A', 15), null);
        $this->assertSame(1, $pasta->fresh()->carga_horaria, '60 min sao 1 h.');

        $conteudo->excluirItem($a->fresh());
        $this->assertSame(1, $pasta->fresh()->carga_horaria);
    }

    public function test_pasta_nao_tem_mais_carga_digitada(): void
    {
        $curso = $this->criarCursoEad();

        $this->post(route('treinamentos.professor.pastas.store', $curso->id), ['titulo' => 'Pasta', 'carga_horaria' => 9])
            ->assertSessionHasNoErrors();

        $pasta = Modulo::query()->porTreinamento($curso->id)->firstOrFail();
        $this->assertSame(0, $pasta->carga_horaria, 'Sem itens, sem carga: o numero enviado e ignorado.');

        app(ConteudoCursoService::class)->criarItem($pasta, $this->item('A', 120), null);
        $this->put(route('treinamentos.professor.pastas.update', [$curso->id, $pasta->id]), ['titulo' => 'Pasta', 'carga_horaria' => 9])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $pasta->fresh()->carga_horaria);
    }

    public function test_tela_do_conteudo_recebe_o_tempo_de_cada_item_e_a_carga_do_curso(): void
    {
        $curso = $this->criarCursoEad(['carga_horaria' => 3]);
        $conteudo = app(ConteudoCursoService::class);
        $pasta = $conteudo->criarPasta($curso, ['titulo' => 'Pasta']);
        $conteudo->criarItem($pasta, $this->item('A', 25), null);

        $this->get(route('treinamentos.professor.conteudo', $curso->id))
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina
                ->where('curso.carga_horaria', 3)
                ->where('pastas.0.itens.0.carga_horaria_minutos', 25)
                ->where('pastas.0.carga_horaria', 1));
    }

    public function test_nova_versao_copia_o_tempo_e_mudar_o_tempo_nao_marca_a_copia_como_alterada(): void
    {
        $v1 = $this->criarCursoEad();
        $conteudo = app(ConteudoCursoService::class);
        $pasta = $conteudo->criarPasta($v1, ['titulo' => 'Pasta']);
        $conteudo->criarItem($pasta, $this->item('A', 35), null);
        $this->publicar($v1);

        $v2 = app(NovaVersaoDoCursoService::class)->criar($v1, $this->gestor)->rascunho;
        $copia = ModuloItem::query()
            ->whereIn('modulo_id', Modulo::query()->porTreinamento($v2->id)->select('id'))
            ->firstOrFail();

        $this->assertSame(35, $copia->carga_horaria_minutos);
        $this->assertSame(1, Modulo::query()->porTreinamento($v2->id)->value('carga_horaria'));

        // O aluno da v1 aproveita o item na v2: so o tempo mudou, nao o que ele cursou.
        $conteudo->atualizarItem($copia, $this->item('A', 40), null);
        $this->assertFalse($copia->fresh()->alterado_desde_copia);
    }

    public function test_item_sem_tempo_e_pendencia_na_primeira_publicacao(): void
    {
        $curso = $this->criarCursoEad();
        $pasta = app(ConteudoCursoService::class)->criarPasta($curso, ['titulo' => 'Modulo 1']);
        $this->itemAntigo($pasta, 'Leitura antiga');

        try {
            app(ConteudoCursoService::class)->publicar($curso);
            $this->fail('Publicou com item sem tempo.');
        } catch (PublicacaoBloqueada $e) {
            $this->assertContains('Pasta "Modulo 1", item "Leitura antiga": informe o tempo do item, em minutos.', $e->pendencias);
        }

        $this->assertNull($curso->fresh()->publicado_em);
    }

    public function test_publicacao_pela_rota_lista_o_item_sem_tempo_nas_pendencias(): void
    {
        $curso = $this->criarCursoEad();
        $pasta = app(ConteudoCursoService::class)->criarPasta($curso, ['titulo' => 'Modulo 1']);
        $this->itemAntigo($pasta, 'Leitura antiga');
        $origem = route('treinamentos.professor.conteudo', $curso->id);

        $this->from($origem)->post(route('treinamentos.professor.publicar', $curso->id))
            ->assertRedirect($origem)
            ->assertSessionHasErrors(['pendencias.0' => 'Pasta "Modulo 1", item "Leitura antiga": informe o tempo do item, em minutos.']);
    }

    public function test_curso_ja_publicado_com_item_antigo_sem_tempo_nao_quebra(): void
    {
        $curso = $this->criarCursoEad();
        $pasta = app(ConteudoCursoService::class)->criarPasta($curso, ['titulo' => 'Modulo 1']);
        $this->itemAntigo($pasta, 'Leitura antiga');
        $this->publicar($curso);

        $this->assertSame([], app(VerificacaoPublicacaoService::class)->problemas($curso->fresh()));
        $this->get(route('treinamentos.professor.conteudo', $curso->id))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('pastas.0.itens.0.carga_horaria_minutos', null));
    }

    public function test_item_antigo_sem_tempo_vira_pendencia_na_nova_versao(): void
    {
        $v1 = $this->criarCursoEad();
        $pasta = app(ConteudoCursoService::class)->criarPasta($v1, ['titulo' => 'Modulo 1']);
        $this->itemAntigo($pasta, 'Leitura antiga');
        $this->publicar($v1);

        $v2 = app(NovaVersaoDoCursoService::class)->criar($v1, $this->gestor)->rascunho;

        $this->assertSame(
            ['Pasta "Modulo 1", item "Leitura antiga": informe o tempo do item, em minutos.'],
            app(VerificacaoPublicacaoService::class)->problemas($v2),
        );
    }

    /** @return array<string, mixed> */
    private function item(string $titulo, int $minutos): array
    {
        return ['tipo' => 'PROJETO', 'titulo' => $titulo, 'obrigatorio' => true, 'carga_horaria_minutos' => $minutos];
    }

    /** Item de antes da regra 12: gravado direto, sem tempo. */
    private function itemAntigo(Modulo $pasta, string $titulo): ModuloItem
    {
        return ModuloItem::query()->create([
            'modulo_id' => $pasta->id,
            'tipo' => 'PROJETO',
            'titulo' => $titulo,
            'obrigatorio' => true,
            'ordem' => 1,
        ]);
    }

    private function publicar(Treinamento $curso): void
    {
        $curso->forceFill([
            'publicado_em' => now(),
            'link_publico_slug' => 'curso-'.Str::lower(Str::random(10)),
        ])->save();
    }
}
