<?php

declare(strict_types=1);

namespace Tests\Feature\Rat;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Role;
use App\Models\User;
use App\Modules\Rat\DTOs\RatEnvolvidoDTO;
use App\Modules\Rat\DTOs\RatRecursoDTO;
use App\Modules\Rat\Models\RatOcorrencia;
use App\Modules\Rat\Models\Relatos\RatRelatoEnvolvidos;
use App\Modules\Rat\Models\Relatos\RatRelatoRecurso;
use App\Services\Auth\SessionVersionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * As abas Recursos e Envolvidos dao ao item novo um id provisorio (Date.now()).
 * O id no banco e UUID: o recurso quebrava com TypeError (id ?string) e o
 * envolvido, com "invalid input syntax for type uuid" no find(); o salvamento
 * automatico do rascunho dava 500 a cada tentativa.
 */
class RatRascunhoRecursoNovoTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);
    }

    public function test_id_provisorio_vira_recurso_novo_e_uuid_continua_id(): void
    {
        $this->assertNull(RatRecursoDTO::fromArray(['id' => 1796841390135])->id);
        $this->assertNull(RatRecursoDTO::fromArray(['id' => '1796841390135'])->id);
        $this->assertSame(2, RatRecursoDTO::fromArray(['seq' => '2'])->seq);

        $uuid = '01a25b3a-5634-7223-80a6-295b1216241e';
        $this->assertSame($uuid, RatRecursoDTO::fromArray(['id' => $uuid])->id);
    }

    public function test_envolvido_com_id_provisorio_vira_envolvido_novo(): void
    {
        $this->assertNull(RatEnvolvidoDTO::fromArray(['id' => 1796846133842])->id);
        $this->assertNull(RatEnvolvidoDTO::fromArray(['id' => '1796846133842'])->id);

        $uuid = '01a25c5f-b591-71de-a075-aa8f9f1b879c';
        $this->assertSame($uuid, RatEnvolvidoDTO::fromArray(['id' => $uuid])->id);
    }

    public function test_rascunho_com_envolvido_de_id_provisorio_salva_sem_duplicar(): void
    {
        [$como, $id] = $this->ratNovo();

        $envolvido = ['id' => '1796846133842', 'nome' => 'Expedita Incididunt'];

        $como()->patchJson("/rat/{$id}/draft", ['envolvidos' => [$envolvido]])->assertOk();
        $como()->patchJson("/rat/{$id}/draft", ['envolvidos' => [$envolvido]])->assertOk();

        $this->assertSame(1, RatRelatoEnvolvidos::where('ocorrencia_id', $id)->count());
        $this->assertSame('Expedita Incididunt', RatRelatoEnvolvidos::where('ocorrencia_id', $id)->value('p_nome_completo'));
    }

    /** @return array{0: \Closure, 1: string} */
    private function ratNovo(): array
    {
        $user = User::factory()->create();
        $user->assignRole(Role::where('slug', 'super-admin')->firstOrFail());
        $user = $user->fresh();

        $como = fn () => $this->actingAs($user)->withSession([
            SessionVersionService::SESSION_KEY => $user->session_version,
        ]);

        $id = $como()->postJson('/rat/bo', [])->assertCreated()->json('data.id')
            ?? RatOcorrencia::where('created_by', (string) $user->id)->value('id');
        $this->assertNotNull($id);

        return [$como, (string) $id];
    }

    public function test_rascunho_com_recurso_de_id_provisorio_salva_sem_duplicar(): void
    {
        [$como, $id] = $this->ratNovo();

        $recurso = [
            'id'            => 1796841390135,
            'recurso_tipo'  => 'viatura',
            'viatura_placa' => 'ABC1D23',
        ];

        // Duas rodadas do salvamento automatico com a mesma lista.
        $como()->patchJson("/rat/{$id}/draft", ['recursos' => [$recurso]])->assertOk();
        $como()->patchJson("/rat/{$id}/draft", ['recursos' => [$recurso]])->assertOk();

        $this->assertSame(1, RatRelatoRecurso::where('ocorrencia_id', $id)->count());
        $this->assertSame('ABC1D23', RatRelatoRecurso::where('ocorrencia_id', $id)->value('viatura_placa'));
    }
}
