<?php

declare(strict_types=1);

namespace Tests\Unit\Inmet;

use App\Modules\Inmet\Support\EstacaoDoMapa;
use PHPUnit\Framework\TestCase;

/**
 * Contrato da estacao na tela de Meteorologia. O mapa por municipio (#89) cruza
 * o codigo_ibge com a malha: se o campo some, o municipio vira "sem estacao".
 */
class EstacaoDoMapaTest extends TestCase
{
    private function linhaCemaden(array $sobrepor = []): object
    {
        return (object) array_merge([
            'id' => 7,
            'codigo_estacao' => '310010401A',
            'nome_estacao' => 'Centro',
            'municipio' => 'ABADIA DOS DOURADOS',
            'codigo_ibge' => 3100104,
            'uf' => 'MG',
            'tipo' => 'Pluviométrica',
            'medido_em' => '2026-12-10 10:00:00+00',
            'latitude' => -18.48,
            'longitude' => -47.40,
            'acumulado_24h' => 12.4,
            'classe_precipitacao' => 'fraca',
        ], $sobrepor);
    }

    private function linhaInmet(): object
    {
        return (object) [
            'id' => 7,
            'codigo_estacao' => 'A505',
            'nome_estacao' => 'ARAXA',
            'municipio' => 'Araxá',
            'latitude' => -19.6,
            'longitude' => -46.9,
            'medido_em' => '2026-12-10 10:00:00+00',
            'precipitacao' => 0.2,
            'classe_precipitacao' => 'muito_fraca',
            'temperatura' => 24.1,
            'altitude' => 1018,
        ];
    }

    public function test_cemaden_leva_o_codigo_ibge_como_texto(): void
    {
        $estacao = EstacaoDoMapa::deCemaden($this->linhaCemaden());

        // Texto, como o codarea da malha: o front compara por chave de Map.
        $this->assertSame('3100104', $estacao['codigo_ibge']);
        $this->assertSame('cemaden-7', $estacao['id']);
        $this->assertSame('CEMADEN', $estacao['rede']);
        $this->assertSame(12.4, $estacao['precipitacao']);
    }

    public function test_cemaden_sem_codigo_ibge_vai_nulo(): void
    {
        $this->assertNull(EstacaoDoMapa::deCemaden($this->linhaCemaden(['codigo_ibge' => null]))['codigo_ibge']);
        $this->assertNull(EstacaoDoMapa::deCemaden($this->linhaCemaden(['codigo_ibge' => '']))['codigo_ibge']);
    }

    public function test_inmet_vai_sem_codigo_ibge_para_o_front_resolver_pelo_poligono(): void
    {
        $estacao = EstacaoDoMapa::deInmet($this->linhaInmet());

        $this->assertArrayHasKey('codigo_ibge', $estacao);
        $this->assertNull($estacao['codigo_ibge']);
        $this->assertSame('inmet-7', $estacao['id']);
    }

    public function test_as_duas_redes_tem_o_mesmo_contrato(): void
    {
        $this->assertSame(
            array_keys(EstacaoDoMapa::deInmet($this->linhaInmet())),
            array_keys(EstacaoDoMapa::deCemaden($this->linhaCemaden())),
        );
    }
}
