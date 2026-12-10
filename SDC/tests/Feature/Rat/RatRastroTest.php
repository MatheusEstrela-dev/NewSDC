<?php

declare(strict_types=1);

namespace Tests\Feature\Rat;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Role;
use App\Models\User;
use App\Modules\Rat\Support\RastroDoRat;
use App\Services\Auth\SessionVersionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * Rastro do RAT (RastroDoRat): o clique em "Novo RAT" cria o rastro junto com o
 * numero, a tela o recebe e o devolve nos salvamentos; cada etapa vai para o log
 * "rat" com o mesmo rastro, a replica e a espera na trava da numeracao.
 */
class RatRastroTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<array{mensagem: string, contexto: array}> */
    private array $registros = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);

        Event::listen(MessageLogged::class, function (MessageLogged $e) {
            if (str_starts_with($e->message, 'rat.')) {
                $this->registros[] = ['mensagem' => $e->message, 'contexto' => $e->context];
            }
        });
    }

    private function como(): static
    {
        $user = User::factory()->create();
        $user->assignRole(Role::where('slug', 'super-admin')->firstOrFail());
        $user = $user->fresh();

        return $this->actingAs($user)->withSession([
            SessionVersionService::SESSION_KEY => $user->session_version,
        ]);
    }

    /** @return list<array> contextos da etapa */
    private function etapa(string $mensagem): array
    {
        return array_values(array_map(
            fn ($r) => $r['contexto'],
            array_filter($this->registros, fn ($r) => $r['mensagem'] === $mensagem),
        ));
    }

    public function test_botao_novo_rat_leva_o_mesmo_rastro_do_numero_ate_a_tela(): void
    {
        $como = $this->como();
        $destino = (string) $como->post('/rat/iniciar')->assertRedirect()->headers->get('Location');

        $iniciado = $this->etapa('rat.iniciado');
        $this->assertCount(1, $iniciado);
        $rastro = $iniciado[0]['rastro'];
        $this->assertTrue(Str::isUlid((string) $rastro));
        $this->assertArrayHasKey('replica', $iniciado[0]);
        $this->assertArrayHasKey('pid', $iniciado[0]);

        // O numero nasce no clique, na trava da numeracao, com o rastro do clique.
        $protocolo = $this->etapa('rat.protocolo.gerado');
        $this->assertCount(1, $protocolo);
        $this->assertSame($rastro, $protocolo[0]['rastro']);
        $this->assertSame($iniciado[0]['numero'], $protocolo[0]['numero']);

        // A tela recebe o mesmo rastro (flash) e o devolve nos salvamentos.
        $como->get($destino)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->component('Rat/RatCreate')->where('rastro', $rastro)
        );
        $tela = $this->etapa('rat.tela.aberta');
        $this->assertCount(1, $tela);
        $this->assertSame($rastro, $tela[0]['rastro']);
        $this->assertSame($iniciado[0]['rat_id'], $tela[0]['rat_id']);
    }

    public function test_tela_aberta_pelo_menu_manda_seu_rastro_para_o_iniciar(): void
    {
        $como = $this->como();
        $rastro = null;

        $como->get('/rat/create')->assertOk()->assertInertia(
            function (AssertableInertia $page) use (&$rastro) {
                $page->component('Rat/RatCreate')->where('rastro', function ($valor) use (&$rastro) {
                    $rastro = $valor;

                    return Str::isUlid((string) $valor);
                });
            }
        );

        $como->withHeaders([RastroDoRat::HEADER => $rastro])->post('/rat/iniciar')->assertRedirect();

        $this->assertSame($rastro, $this->etapa('rat.iniciado')[0]['rastro']);
        $this->assertSame($rastro, $this->etapa('rat.protocolo.gerado')[0]['rastro']);
    }

    public function test_salvamentos_levam_o_mesmo_rastro_ate_o_rascunho(): void
    {
        $rastro = RastroDoRat::novo();
        $como = $this->como();

        $criado = $como->withHeaders([RastroDoRat::HEADER => $rastro])
            ->postJson('/rat', [])
            ->assertCreated();

        $como->withHeaders([RastroDoRat::HEADER => $rastro])
            ->patchJson('/rat/'.$criado->json('id').'/draft', ['recursos' => []])
            ->assertOk();

        $protocolo = $this->etapa('rat.protocolo.gerado');
        $this->assertCount(1, $protocolo);
        $this->assertSame($rastro, $protocolo[0]['rastro']);
        $this->assertSame($criado->json('numero_bos'), $protocolo[0]['numero']);
        $this->assertIsFloat($protocolo[0]['espera_trava_ms']);

        $this->assertSame($rastro, $this->etapa('rat.criado')[0]['rastro']);
        $this->assertSame($criado->json('id'), $this->etapa('rat.criado')[0]['rat_id']);

        $rascunho = $this->etapa('rat.rascunho.salvo');
        $this->assertSame($rastro, $rascunho[0]['rastro']);
        $this->assertSame(['recursos'], $rascunho[0]['abas']);
    }

    public function test_rastro_que_nao_e_ulid_nao_entra_no_log(): void
    {
        $this->como()->withHeaders([RastroDoRat::HEADER => "x\n<script>"])
            ->postJson('/rat', [])
            ->assertCreated();

        $this->assertNull($this->etapa('rat.criado')[0]['rastro']);
    }
}
