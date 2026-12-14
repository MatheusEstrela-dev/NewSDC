<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Models\Municipio;
use App\Models\User;
use App\Modules\Compdec\Models\Orgao;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\Acesso\AcessoDoCursoService;
use App\Modules\Treinamento\Support\VisibilidadeDoCurso;
use Illuminate\Support\Facades\DB;

/**
 * Publico-alvo por regional e por municipio (issue #88, regra 3).
 *
 * `REDECS`: so os municipios da regional liberada para o curso.
 * `COMPDECS`: so as COMPDECs (municipios) liberadas, incluindo servidor de outra area
 * da prefeitura, desde que lotado no orgao COMPDEC do municipio.
 * A CEDEC central ve os dois modos; gestor e professor designado levantam a restricao.
 * O curso `ABERTO` nao depende de regional nem de municipio.
 *
 * A pessoa e o orgao de lotacao sao reais (compdec_orgaos + users.orgao_principal_id);
 * a ponte municipio -> REDEC e cedec_municipio.Codmundv = municipios.codigo_ibge.
 */
class AcessoPorRedecCompdecTest extends TreinamentoGestorTestCase
{
    private const REDEC_A = 1;

    private const REDEC_B = 2;

    private Municipio $municipioA;

    private Municipio $municipioB;

    protected function setUp(): void
    {
        parent::setUp();

        // A e B em regionais diferentes.
        $this->municipioA = $this->municipioDaRedec(self::REDEC_A);
        $this->municipioB = $this->municipioDaRedec(self::REDEC_B);
    }

    // ---------------------------------------------------------------- REDECS

    public function test_redecs_servidor_da_redec_liberada_ve_o_curso(): void
    {
        $curso = $this->cursoRedecs([self::REDEC_A]);

        $this->assertTrue(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaRedec('01')));
    }

    public function test_redecs_servidor_de_outra_redec_nao_ve_o_curso(): void
    {
        $curso = $this->cursoRedecs([self::REDEC_A]);

        $this->assertFalse(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaRedec('02')));
    }

    public function test_redecs_servidor_de_compdec_entra_pela_regional_do_municipio(): void
    {
        $curso = $this->cursoRedecs([self::REDEC_A]);

        $this->assertTrue(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaCompdec($this->municipioA)));
        $this->assertFalse(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaCompdec($this->municipioB)));
    }

    public function test_redecs_servidor_sem_lotacao_nao_ve_o_curso(): void
    {
        $curso = $this->cursoRedecs([self::REDEC_A]);

        $this->assertFalse(VisibilidadeDoCurso::podeVer($curso, User::factory()->create()->fresh()));
    }

    public function test_redecs_curso_de_cidadaos_nao_abre_para_servidor_da_regional(): void
    {
        $curso = $this->cursoRedecs([self::REDEC_A], ['publico_alvo' => PublicoAlvo::CIDADAOS->value]);

        $this->assertFalse(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaRedec('01')));
    }

    public function test_redecs_cedec_central_ve_o_curso_de_qualquer_regional(): void
    {
        $curso = $this->cursoRedecs([self::REDEC_B]);

        $this->assertTrue(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaCedec()));
    }

    // -------------------------------------------------------------- COMPDECS

    public function test_compdecs_servidor_da_compdec_liberada_ve_o_curso(): void
    {
        $curso = $this->cursoCompdecs([$this->municipioA->id]);

        $this->assertTrue(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaCompdec($this->municipioA)));
    }

    public function test_compdecs_servidor_de_outro_municipio_nao_ve_o_curso(): void
    {
        $curso = $this->cursoCompdecs([$this->municipioA->id]);

        $this->assertFalse(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaCompdec($this->municipioB)));
    }

    public function test_compdecs_mesma_regional_nao_basta(): void
    {
        // Outro municipio da mesma regional A: COMPDEC e por municipio, nao por regional.
        $vizinho = $this->municipioDaRedec(self::REDEC_A);
        $curso = $this->cursoCompdecs([$this->municipioA->id]);

        $this->assertFalse(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaCompdec($vizinho)));
    }

    public function test_compdecs_servidor_de_redec_nao_tem_compdec(): void
    {
        $curso = $this->cursoCompdecs([$this->municipioA->id]);

        $this->assertFalse(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaRedec('01')));
    }

    public function test_compdecs_varios_municipios_liberados(): void
    {
        $curso = $this->cursoCompdecs([$this->municipioA->id, $this->municipioB->id]);

        $this->assertTrue(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaCompdec($this->municipioA)));
        $this->assertTrue(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaCompdec($this->municipioB)));
    }

    public function test_compdecs_cedec_central_ve_o_curso(): void
    {
        $curso = $this->cursoCompdecs([$this->municipioB->id]);

        $this->assertTrue(VisibilidadeDoCurso::podeVer($curso, $this->servidorDaCedec()));
    }

    // ---------------------------------------------------------- Excecoes e lista

    public function test_gestor_ve_curso_restrito_sem_ser_da_regional_nem_do_municipio(): void
    {
        $redecs = $this->cursoRedecs([self::REDEC_A]);
        $compdecs = $this->cursoCompdecs([$this->municipioA->id]);
        $gestor = $this->usuarioComCargo('manager');

        $this->assertTrue(VisibilidadeDoCurso::podeVer($redecs, $gestor));
        $this->assertTrue(VisibilidadeDoCurso::podeVer($compdecs, $gestor));
    }

    public function test_professor_designado_ve_curso_restrito(): void
    {
        $curso = $this->cursoCompdecs([$this->municipioA->id]);
        $professor = $this->servidorDaCompdec($this->municipioB);
        $this->designarProfessor($curso, $professor);

        $this->assertTrue(VisibilidadeDoCurso::podeVer($curso, $professor->fresh()));
    }

    public function test_curso_aberto_nao_depende_de_regional_nem_de_municipio(): void
    {
        $curso = $this->criarCurso();

        $this->assertTrue(VisibilidadeDoCurso::podeVer($curso, User::factory()->create()->fresh()));
    }

    public function test_listagem_so_traz_os_cursos_que_a_pessoa_pode_ver(): void
    {
        $daRegionalA = $this->cursoRedecs([self::REDEC_A]);
        $daRegionalB = $this->cursoRedecs([self::REDEC_B]);
        $daCompdecA = $this->cursoCompdecs([$this->municipioA->id]);
        $daCompdecB = $this->cursoCompdecs([$this->municipioB->id]);

        $servidor = $this->servidorDaCompdec($this->municipioA);

        $visiveis = VisibilidadeDoCurso::restringir(Treinamento::query(), $servidor)
            ->whereIn('id', [$daRegionalA->id, $daRegionalB->id, $daCompdecA->id, $daCompdecB->id])
            ->pluck('id')
            ->all();

        $this->assertEqualsCanonicalizing([$daRegionalA->id, $daCompdecA->id], $visiveis);
    }

    public function test_curso_restrito_responde_404_para_quem_esta_fora_da_regra(): void
    {
        $curso = $this->cursoRedecs([self::REDEC_A]);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        VisibilidadeDoCurso::exigir($curso, $this->servidorDaRedec('02'));
    }

    // ------------------------------------------------------------------ Cenario

    /** @param list<int> $redecIds */
    private function cursoRedecs(array $redecIds, array $overrides = []): Treinamento
    {
        $curso = $this->criarCurso($overrides);

        // Mesmo caminho do formulario: modo_acesso nao e atribuivel em massa.
        app(AcessoDoCursoService::class)->definir($curso, ModoAcesso::REDECS, $redecIds, null, null);

        return $curso->refresh();
    }

    /** @param list<int> $municipioIds */
    private function cursoCompdecs(array $municipioIds, array $overrides = []): Treinamento
    {
        $curso = $this->criarCurso($overrides);

        app(AcessoDoCursoService::class)->definir($curso, ModoAcesso::COMPDECS, [], null, null, $municipioIds);

        return $curso->refresh();
    }

    /** Municipio de MG ligado a regional pela ponte cedec_municipio.Codmundv. */
    private function municipioDaRedec(int $redecId): Municipio
    {
        $municipio = $this->municipioMg();

        DB::table('cedec_municipio')->insert([
            'redec_id' => $redecId,
            'nome' => $municipio->nome,
            'Codmundv' => $municipio->codigo_ibge,
        ]);

        return $municipio;
    }

    /** Servidor lotado em orgao REDEC; o numero do codigo e o da regional. */
    private function servidorDaRedec(string $numero): User
    {
        $orgao = Orgao::factory()->redec()->create(['codigo' => 'REDEC-MG-'.$numero]);

        return $this->servidorLotadoEm($orgao);
    }

    private function servidorDaCompdec(Municipio $municipio): User
    {
        $orgao = Orgao::factory()->compdec()->create(['municipio_id' => $municipio->id]);

        return $this->servidorLotadoEm($orgao);
    }

    private function servidorDaCedec(): User
    {
        return $this->servidorLotadoEm(Orgao::factory()->cedec()->create());
    }

    private function servidorLotadoEm(Orgao $orgao): User
    {
        return User::factory()->create(['orgao_principal_id' => $orgao->id])->fresh();
    }
}
