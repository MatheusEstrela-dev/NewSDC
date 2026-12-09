<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\Municipio;
use App\Models\User;
use App\Modules\Compdec\Models\Orgao;
use App\Modules\Pmda\Support\PerfilPmda;
use App\Support\Perfil\MunicipioVinculado;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Municipio vinculado do usuario (users.municipio_id): onde a pessoa atua. Em COMPDEC e sempre
 * o do orgao; em REDEC/CEDEC e escolhido na edicao do usuario. Cada troca entra no historico
 * do usuario, e e nele que o servidor de REDEC abre PMDA, sem ficar com a leitura presa a ele.
 */
class MunicipioVinculadoDoUsuarioTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(VerifyCsrfToken::class);

        // Ator ja gravado no banco: a auditoria escreve pela conexao de log, em outra transacao,
        // e a chave de audit_logs.user_id nao enxergaria um usuario criado dentro deste teste.
        $this->admin = User::query()
            ->whereHas('roles', fn ($consulta) => $consulta->where('slug', 'super-admin'))
            ->orderBy('id')
            ->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_redec_recebe_o_municipio_escolhido_e_a_troca_vai_para_o_historico(): void
    {
        $redec = $this->orgao('redec');
        $bh = Municipio::factory()->create(['nome' => 'Belo Horizonte Teste']);
        $pessoa = User::factory()->create(['orgao_principal_id' => $redec->id]);

        $this->put(route('admin.permissions.users.update', $pessoa->id), $this->dados($pessoa, ['municipio_id' => $bh->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($bh->id, (int) $pessoa->fresh()->municipio_id);

        $this->get(route('admin.permissions.users.show', $pessoa->id))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('user.municipio.nome', 'Belo Horizonte Teste')
                ->where('history', fn ($historico) => collect($historico)->contains(fn ($linha) => $linha['kind'] === 'municipio_vinculado_changed'
                    && $linha['summary'] === 'Município vinculado: nenhum -> Belo Horizonte Teste')));
    }

    public function test_compdec_fica_com_o_municipio_do_orgao_mesmo_pedindo_outro(): void
    {
        $municipio = Municipio::factory()->create();
        $compdec = $this->orgao('compdec', $municipio->id);
        $outro = Municipio::factory()->create();
        $pessoa = User::factory()->create(['orgao_principal_id' => $compdec->id]);
        $this->assertSame($municipio->id, (int) $pessoa->fresh()->municipio_id, 'Criado em COMPDEC ja nasce com o municipio do orgao.');

        $this->put(route('admin.permissions.users.update', $pessoa->id), $this->dados($pessoa, ['municipio_id' => $outro->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($municipio->id, (int) $pessoa->fresh()->municipio_id);
    }

    public function test_ir_para_uma_compdec_por_qualquer_caminho_traz_o_municipio_dela(): void
    {
        $municipio = Municipio::factory()->create();
        $compdec = $this->orgao('compdec', $municipio->id);
        $pessoa = User::factory()->create(['orgao_principal_id' => $this->orgao('redec')->id]);

        // Fora da tela (importacao, servico): o observador do usuario impoe o municipio do orgao.
        $pessoa->update(['orgao_principal_id' => $compdec->id]);

        $this->assertSame($municipio->id, (int) $pessoa->fresh()->municipio_id);
        $this->assertSame($municipio->id, MunicipioVinculado::id($pessoa->fresh()));
    }

    public function test_redec_com_municipio_vinculado_abre_pmda_nele_e_continua_vendo_o_estado(): void
    {
        $bh = Municipio::factory()->create();
        $pessoa = User::factory()->create(['orgao_principal_id' => $this->orgao('redec')->id, 'municipio_id' => $bh->id]);
        $pessoa->givePermissionTo('pmda.planos.create');

        $perfil = PerfilPmda::deUsuario($pessoa->fresh());
        $this->assertSame($bh->id, $perfil->municipioParaGravar());
        $this->assertTrue($perfil->podeCriarPmda());
        $this->assertNull($perfil->municipioDoEscopo(), 'O municipio vinculado nao recorta a leitura da REDEC.');
        $this->assertTrue($pessoa->fresh()->can('create', \App\Modules\Pmda\Models\PmdaPlano::class));
    }

    public function test_redec_sem_municipio_vinculado_continua_sem_abrir_pmda(): void
    {
        // Cenario gravado sem o observador: mudar a lotacao do proprio usuario logado derruba a
        // sessao (versao de sessao), o que e regra de seguranca, nao o que se testa aqui.
        $this->admin->forceFill(['orgao_principal_id' => $this->orgao('redec')->id, 'municipio_id' => null])->saveQuietly();

        $this->get(route('pmda.planos.create'))
            ->assertRedirect(route('pmda.planos.index'))
            ->assertSessionHas('error', 'Seu usuário não tem município vinculado. Peça para vincular um município no cadastro do usuário (Permissionamento).');

        $this->admin->forceFill(['municipio_id' => Municipio::factory()->create()->id])->saveQuietly();

        $this->get(route('pmda.planos.create'))->assertOk();
    }

    private function orgao(string $tipo, ?int $municipioId = null): Orgao
    {
        return Orgao::factory()->create(['tipo' => $tipo, 'municipio_id' => $municipioId]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function dados(User $pessoa, array $extra): array
    {
        return array_merge([
            'name' => $pessoa->name,
            'email' => $pessoa->email,
            'cpf' => $pessoa->cpf,
            'orgao_principal_id' => $pessoa->orgao_principal_id,
        ], $extra);
    }
}
