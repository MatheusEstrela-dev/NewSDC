<?php

declare(strict_types=1);

namespace Tests\Feature\Inmet;

use App\Modules\Inmet\Support\TerritorioDoMapa;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Nome e REDEC por IBGE para o mapa de chuva por municipio (#89). Le o
 * catalogo de municipios e a ponte do legado (cedec_municipio) da base de teste.
 */
class TerritorioDoMapaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(TerritorioDoMapa::CACHE);
    }

    protected function tearDown(): void
    {
        Cache::forget(TerritorioDoMapa::CACHE);
        parent::tearDown();
    }

    public function test_cobre_os_853_municipios_de_mg_com_chave_ibge_em_texto(): void
    {
        $territorio = TerritorioDoMapa::municipiosMg();

        $this->assertCount(853, $territorio);

        foreach (array_keys($territorio) as $ibge) {
            // Chave de 7 digitos como texto, igual ao codarea da malha do front.
            $this->assertMatchesRegularExpression('/^31\d{5}$/', (string) $ibge);
        }
    }

    public function test_municipio_traz_nome_e_redec(): void
    {
        $territorio = TerritorioDoMapa::municipiosMg();

        $this->assertSame('Abadia dos Dourados', $territorio['3100104']['nome']);
        $this->assertIsInt($territorio['3100104']['redec']);

        // As 19 REDECs aparecem: e o que permite desenhar o contorno regional.
        $redecs = array_unique(array_filter(array_column($territorio, 'redec')));
        $this->assertCount(19, $redecs);
    }
}
