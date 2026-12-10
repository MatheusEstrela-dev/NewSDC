<?php

declare(strict_types=1);

namespace App\Modules\Inmet\Support;

/**
 * Contrato unico de estacao da tela de Meteorologia, para as duas redes.
 *
 * Fora do controller para o formato poder ser testado sem as matviews do gold:
 * a tela cruza estes campos com a malha municipal (issue #89), e um campo que
 * some aqui apaga o municipio no mapa sem erro nenhum no console.
 *
 * So os campos que a tela usa. As matviews carregam umidade, pressao e vento,
 * que nenhuma coluna nem popup le: com 890 estacoes, manda-los seria payload
 * morto.
 */
final class EstacaoDoMapa
{
    /** @return array<string, mixed> */
    public static function deInmet(object $e): array
    {
        return [
            // Prefixo obrigatorio: os ids vem de bigserial independentes em cada
            // matview e colidem entre as redes, o que quebraria o :key do v-for
            // e a identidade dos marcadores no mapa.
            'id' => "inmet-{$e->id}",
            'rede' => 'INMET',
            'codigo_estacao' => $e->codigo_estacao,
            'nome_estacao' => $e->nome_estacao,
            'municipio' => $e->municipio,
            // O INMET so publica o NOME do municipio, e casar por nome falha com
            // acento ("CAETE" x "CAETÉ"). A tela resolve o municipio por ponto no
            // poligono da malha; o ST_Contains no gold e a fase 2 da #89.
            'codigo_ibge' => null,
            'tipo' => 'Automática',
            'latitude' => $e->latitude,
            'longitude' => $e->longitude,
            'medido_em' => $e->medido_em,
            'precipitacao' => $e->precipitacao,
            'classe_precipitacao' => $e->classe_precipitacao,
            'temperatura' => $e->temperatura,
            // Cota vinda do inventario do INMET: 61 de 61 preenchidas.
            'altitude' => $e->altitude,
        ];
    }

    /** @return array<string, mixed> */
    public static function deCemaden(object $e): array
    {
        return [
            'id' => "cemaden-{$e->id}",
            'rede' => 'CEMADEN',
            'codigo_estacao' => $e->codigo_estacao,
            'nome_estacao' => $e->nome_estacao,
            'municipio' => $e->municipio,
            // O feed do CEMADEN traz o IBGE de 7 digitos; vai como string porque
            // e assim que a malha (codarea) o guarda, e a tela compara por chave.
            'codigo_ibge' => isset($e->codigo_ibge) && $e->codigo_ibge !== '' ? (string) $e->codigo_ibge : null,
            'tipo' => $e->tipo,
            'latitude' => $e->latitude,
            'longitude' => $e->longitude,
            'medido_em' => $e->medido_em,
            // Ambos sao acumulado de 24h: a tela usa um nome so.
            'precipitacao' => $e->acumulado_24h,
            'classe_precipitacao' => $e->classe_precipitacao,
            // O feed do CEMADEN nao traz temperatura: e rede pluviometrica.
            'temperatura' => null,
            // Nem cota. As 830 ficam sem altimetria ate o MDE entrar por
            // raster -- ai a cota vem de ST_Value(rast, geom), igual para as
            // duas redes, e deixa de depender do que a fonte publica.
            'altitude' => null,
        ];
    }
}
