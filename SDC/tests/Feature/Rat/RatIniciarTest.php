<?php

declare(strict_types=1);

namespace Tests\Feature\Rat;

use App\Core\Outbox\OutboxEvent;
use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Role;
use App\Models\User;
use App\Modules\Rat\Models\RatOcorrencia;
use App\Modules\Rat\Models\RatOcorrenciaRelato;
use App\Services\Auth\SessionVersionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Botao "Novo RAT" (POST rat/iniciar): o numero sai no clique, a tela de
 * criacao abre no RAT ja numerado e os salvamentos sao rascunhos dele.
 */
class RatIniciarTest extends TestCase
{
    use DatabaseTransactions;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    private function como(?User $user = null): static
    {
        if ($user === null) {
            $user = User::factory()->create();
            $user->assignRole(Role::where('slug', 'super-admin')->firstOrFail());
            $user = $user->fresh();
        }
        $this->usuario = $user;

        return $this->actingAs($user)->withSession([
            SessionVersionService::SESSION_KEY => $user->session_version,
        ]);
    }

    /** Clica em "Novo RAT"; devolve o RAT criado e a URL da tela. */
    private function iniciar(): array
    {
        $resposta = $this->post('/rat/iniciar')->assertRedirect();
        $destino = (string) $resposta->headers->get('Location');

        parse_str((string) parse_url($destino, PHP_URL_QUERY), $query);
        $rat = RatOcorrencia::findOrFail($query['rat'] ?? null);

        return [$rat, $destino];
    }

    private function registrosCompletos(string $ratId): int
    {
        return OutboxEvent::where('aggregate_id', $ratId)
            ->where('event_name', 'rat.ocorrencia.registrada')
            ->count();
    }

    public function test_clique_gera_o_numero_e_a_tela_abre_com_ele(): void
    {
        $this->como();
        [$rat, $destino] = $this->iniciar();

        $this->assertStringContainsString('/rat/create?rat='.$rat->id, $destino);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{9}-001$/', (string) $rat->numero_bos);
        $this->assertSame($this->usuario->id, (int) $rat->created_by);
        $this->assertFalse($rat->isFinalizada());
        $this->assertFalse(RatOcorrenciaRelato::where('ocorrencia_id', $rat->id)->exists());

        $this->get($destino)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component('Rat/RatCreate')
                ->where('rat.id', $rat->id)
                ->where('rat.numero_bos', $rat->numero_bos)
                ->where('rastro', fn ($v) => Str::isUlid((string) $v))
        );
    }

    public function test_recarregar_a_tela_nao_gera_outro_numero(): void
    {
        $this->como();
        [$rat, $destino] = $this->iniciar();

        $this->get($destino)->assertOk();
        $this->get($destino)->assertOk();

        $this->assertSame(1, RatOcorrencia::where('created_by', $this->usuario->id)->count());
        $this->assertSame($rat->numero_bos, $rat->fresh()->numero_bos);
    }

    public function test_tela_sem_rat_abre_vazia_para_gerar_o_numero_no_navegador(): void
    {
        $this->como()->get('/rat/create')->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component('Rat/RatCreate')
                ->where('rat', null)
                ->where('rastro', fn ($v) => Str::isUlid((string) $v))
        );

        // O GET nao gera numero: so o POST rat/iniciar que a tela dispara.
        $this->assertSame(0, RatOcorrencia::where('created_by', $this->usuario->id)->count());
    }

    public function test_salvar_dados_gerais_grava_no_rat_numerado_sem_criar_outro(): void
    {
        $this->como();
        [$rat] = $this->iniciar();

        $this->patchJson("/rat/{$rat->id}/draft", [
            'dadosGerais' => ['nat_nome_operacao' => 'Deslizamento'],
            'recursos'    => [],
            'envolvidos'  => [],
        ])->assertOk()->assertJsonPath('numero_bos', $rat->numero_bos);

        $this->assertSame(1, RatOcorrencia::where('created_by', $this->usuario->id)->count());
        $this->assertTrue(RatOcorrenciaRelato::where('ocorrencia_id', $rat->id)->exists());
    }

    public function test_registro_completo_sai_uma_vez_no_primeiro_salvamento_com_conteudo(): void
    {
        $this->como();
        [$rat] = $this->iniciar();
        $this->assertSame(0, $this->registrosCompletos($rat->id), 'RAT vazio nao e entrega');

        // Salvamento sem conteudo (listas vazias) ainda nao e entrega.
        $this->patchJson("/rat/{$rat->id}/draft", ['recursos' => []])->assertOk();
        $this->assertSame(0, $this->registrosCompletos($rat->id));

        $this->patchJson("/rat/{$rat->id}/draft", ['dadosGerais' => ['nat_nome_operacao' => 'Enchente']])->assertOk();
        $this->assertSame(1, $this->registrosCompletos($rat->id));

        // Proximas abas nao repetem o evento.
        $this->patchJson("/rat/{$rat->id}/draft", ['dadosGerais' => ['nat_nome_operacao' => 'Enchente'], 'recursos' => []])->assertOk();
        $this->assertSame(1, $this->registrosCompletos($rat->id));
    }

    public function test_tela_de_rat_que_ja_tem_conteudo_vai_para_a_edicao(): void
    {
        $this->como();
        [$rat, $destino] = $this->iniciar();
        $this->patchJson("/rat/{$rat->id}/draft", ['dadosGerais' => ['nat_nome_operacao' => 'Enchente']])->assertOk();

        // A tela em branco sobrescreveria os dados gerais ja salvos.
        $this->get($destino)->assertRedirect(route('rat.edit', $rat->id));
    }

    public function test_tela_de_rat_de_outro_usuario_vai_para_a_edicao(): void
    {
        $this->como();
        [$rat, $destino] = $this->iniciar();

        $this->como()->get($destino)->assertRedirect(route('rat.edit', $rat->id));
    }

    public function test_tela_de_rat_inexistente_volta_para_a_lista(): void
    {
        $this->como();

        $this->get('/rat/create?rat='.Str::uuid())->assertRedirect(route('rat.index'));
        $this->get('/rat/create?rat=nao-e-uuid')->assertRedirect(route('rat.index'));
    }

    public function test_cliques_seguidos_geram_numeros_diferentes(): void
    {
        $this->como();
        [$a] = $this->iniciar();
        [$b] = $this->iniciar();

        $this->assertNotSame($a->id, $b->id);
        $this->assertNotSame($a->numero_bos, $b->numero_bos);
    }
}
