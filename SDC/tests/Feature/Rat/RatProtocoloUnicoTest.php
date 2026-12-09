<?php

declare(strict_types=1);

namespace Tests\Feature\Rat;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Role;
use App\Models\User;
use App\Modules\Rat\Models\RatOcorrencia;
use App\Modules\Rat\Services\RatWriteService;
use App\Services\Auth\SessionVersionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * O protocolo do RAT (numero_bos) e de um RAT so e e gerado pelo servidor
 * (RatProtocoloService). Antes, POST /rat/bo e POST /rat/v1/ocorrencias faziam
 * updateOrCreate pelo numero mandado pelo cliente: N usuarios com o mesmo numero
 * caiam no MESMO RAT (o ultimo virava o autor), e sem numero o RAT nascia sem
 * protocolo. O relacionado (-002, -003...) ignorava os excluidos e repetia o
 * sufixo de um deles, estourando o UNIQUE.
 */
class RatProtocoloUnicoTest extends TestCase
{
    use DatabaseTransactions;

    private const FORMATO = '/^\d{4}-\d{9}-\d{3}$/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    private function usuario(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::where('slug', 'super-admin')->firstOrFail());

        return $user->fresh();
    }

    /** Mudar o cargo incrementa session_version; sem o carimbo do login real, o CheckUserActive derruba a sessao. */
    private function como(User $user): static
    {
        return $this->actingAs($user)->withSession([
            SessionVersionService::SESSION_KEY => $user->session_version,
        ]);
    }

    private function sequencial(string $numero): int
    {
        return (int) explode('-', $numero)[1];
    }

    public function test_dois_usuarios_com_o_mesmo_numero_no_bo_ganham_rats_e_protocolos_distintos(): void
    {
        $ana = $this->usuario();
        $bia = $this->usuario();

        $this->como($ana)->postJson('/rat/bo', ['numero_bos' => '2026-000000777-001'])->assertCreated();
        $this->como($bia)->postJson('/rat/bo', ['numero_bos' => '2026-000000777-001'])->assertCreated();

        $daAna = RatOcorrencia::where('created_by', (string) $ana->id)->get();
        $daBia = RatOcorrencia::where('created_by', (string) $bia->id)->get();

        $this->assertCount(1, $daAna, 'O RAT da Ana nao pode passar para a Bia.');
        $this->assertCount(1, $daBia);
        $this->assertNotSame($daAna->first()->id, $daBia->first()->id);
        $this->assertNotSame($daAna->first()->numero_bos, $daBia->first()->numero_bos);
        $this->assertMatchesRegularExpression(self::FORMATO, $daAna->first()->numero_bos);
        $this->assertMatchesRegularExpression(self::FORMATO, $daBia->first()->numero_bos);
    }

    public function test_mobile_com_o_numero_de_outro_usuario_nao_sobrescreve_o_rat_dele(): void
    {
        $ana = $this->usuario();
        $bia = $this->usuario();

        $this->como($ana);
        $doAna = app(RatWriteService::class)->create();

        $this->como($bia)->postJson('/rat/v1/ocorrencias', [
            'numero_bos' => $doAna->numero_bos,
            'status'     => 1,
        ])->assertCreated();

        $doAna->refresh();
        $this->assertSame((string) $ana->id, (string) $doAna->created_by);
        $this->assertSame(0, $doAna->status, 'O RAT da Ana nao pode ser finalizado por outro usuario.');

        $daBia = RatOcorrencia::where('created_by', (string) $bia->id)->sole();
        $this->assertNotSame($doAna->numero_bos, $daBia->numero_bos);
        $this->assertMatchesRegularExpression(self::FORMATO, $daBia->numero_bos);
    }

    public function test_mobile_sem_numero_recebe_protocolo_gerado_no_servidor(): void
    {
        $ana = $this->usuario();

        $this->como($ana)->postJson('/rat/v1/ocorrencias', [])->assertCreated();

        $rat = RatOcorrencia::where('created_by', (string) $ana->id)->sole();
        $this->assertMatchesRegularExpression(self::FORMATO, (string) $rat->numero_bos);
    }

    public function test_usuarios_diferentes_em_sequencia_recebem_sequenciais_seguidos(): void
    {
        $ana = $this->usuario();
        $bia = $this->usuario();

        $this->como($ana);
        $primeiro = app(RatWriteService::class)->create();
        $this->como($bia);
        $segundo = app(RatWriteService::class)->create();

        $this->assertSame($this->sequencial($primeiro->numero_bos) + 1, $this->sequencial($segundo->numero_bos));
    }

    public function test_relacionado_depois_de_um_relacionado_excluido_ganha_o_proximo_sufixo(): void
    {
        $this->como($this->usuario());
        $service = app(RatWriteService::class);

        $origem = $service->create();
        $origem->update(['status' => 1]);
        $base = substr($origem->numero_bos, 0, -4);

        $segundo = $service->createRelacionado((string) $origem->id);
        $this->assertSame($base.'-002', $segundo->numero_bos);

        // Excluido continua dono do numero (UNIQUE vale para a linha apagada).
        $segundo->delete();

        $terceiro = $service->createRelacionado((string) $origem->id);
        $this->assertSame($base.'-003', $terceiro->numero_bos);
    }
}
