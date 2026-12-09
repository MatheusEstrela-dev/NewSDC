<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Services;

use App\Modules\Alertas\DTOs\AreaDoAlertaDTO;
use App\Modules\Geoespacial\DTOs\FeicaoKmlDTO;
use App\Modules\Geoespacial\Services\KmlExtrator;
use App\Modules\Medalhao\Support\TabelasGeo;
use App\Support\Database\ConexaoGeo;

/**
 * Transforma o KML/KMZ do alerta em area-alvo: contorno para o mapa, area e
 * municipios atingidos.
 *
 * Nao grava nada. O parse do XML e do KmlExtrator do Geoespacial (mesmas
 * guardas de XXE e zip bomb); geometria, area e cruzamento sao do PostGIS,
 * numa CTE montada a partir dos fragmentos, sem tabela temporaria.
 *
 * Municipios por TERRITORIO (malha do IBGE em referencia.municipios.territorio)
 * quando a malha esta carregada; senao pela SEDE, que subconta: municipio
 * cortado pela area com a sede fora fica de fora.
 */
final class AreaDoAlerta
{
    /**
     * Tolerancias de simplificacao SO para desenhar (graus; 0,001 ~ 110 m).
     * Area, bbox e cruzamento usam sempre a geometria original.
     *
     * Area do alerta: 0,001 fica abaixo de 1 pixel ate o zoom 10 e nao
     * deforma o contorno oficial; os KMLs do boletim ja vem enxutos, entao o
     * ganho e pequeno (5% a 15% dos vertices) e o risco tambem.
     *
     * Municipios: camada de contexto por baixo da area, ate ~300 contornos.
     * 0,005 (~550 m) e meio pixel no zoom 7, onde uma area estadual aparece, e
     * corta ~50% dos vertices da malha intermediaria do IBGE.
     */
    private const TOLERANCIA_AREA = 0.001;

    private const TOLERANCIA_MUNICIPIOS = 0.005;

    /** Casas decimais do GeoJSON de exibicao: 5 ~ 1 m, sobra para o mapa. */
    private const PRECISAO_EXIBICAO = 5;

    public function __construct(
        private readonly KmlExtrator $extrator,
    ) {
    }

    /**
     * Area completa, com a geometria original de cada feicao. E o que se grava
     * ou se reusa no disparo; para a tela use previaDeArquivo().
     */
    public function deArquivo(string $caminho): AreaDoAlertaDTO
    {
        $conteudo = $this->extrator->conteudoDeArquivo($caminho);
        [$cte, $bindings] = $this->cte($this->extrator->feicoes($conteudo));
        $leitura = ConexaoGeo::leitura();

        $linhas = $leitura->select(
            "{$cte}
             SELECT ord, nome,
                    ST_AsGeoJSON(geom, 6)                   AS geojson,
                    ST_Area(geom::geography) / 1000000.0    AS area_km2
               FROM feicoes
           ORDER BY ord",
            $bindings
        );

        $resumo = $leitura->selectOne(
            "{$cte}
             SELECT ST_Area(u.geom::geography) / 1000000.0 AS area_km2,
                    ST_YMin(u.geom) AS min_lat, ST_YMax(u.geom) AS max_lat,
                    ST_XMin(u.geom) AS min_lon, ST_XMax(u.geom) AS max_lon,
                    ml.carregada
               FROM uniao u, malha ml",
            $bindings
        );

        $municipios = $leitura->select(
            "{$cte}
             SELECT id, codigo_ibge, nome, percentual FROM atingidos ORDER BY nome",
            $bindings
        );

        return new AreaDoAlertaDTO(
            nomeDocumento: $this->extrator->nomeDoDocumento($conteudo),
            feicoes: array_map(static fn (object $l): array => [
                'id' => (int) $l->ord,
                'nome' => $l->nome,
                'geojson' => json_decode((string) $l->geojson, true, 512, JSON_THROW_ON_ERROR),
                'area_km2' => round((float) $l->area_km2, 2),
            ], $linhas),
            municipios: array_map(static fn (object $m): array => [
                'id' => (int) $m->id,
                'codigo_ibge' => (string) $m->codigo_ibge,
                'nome' => (string) $m->nome,
                'percentual' => $m->percentual !== null ? (float) $m->percentual : null,
            ], $municipios),
            areaTotalKm2: round((float) ($resumo->area_km2 ?? 0), 2),
            bbox: $resumo?->min_lat !== null ? [
                'min_lat' => (float) $resumo->min_lat,
                'max_lat' => (float) $resumo->max_lat,
                'min_lon' => (float) $resumo->min_lon,
                'max_lon' => (float) $resumo->max_lon,
            ] : null,
            criterioMunicipios: ($resumo->carregada ?? false)
                ? AreaDoAlertaDTO::CRITERIO_TERRITORIO
                : AreaDoAlertaDTO::CRITERIO_SEDE,
        );
    }

    /**
     * Previa para a tela, ja serializada pelo Postgres: o PHP nao decodifica
     * nem reencoda geometria, so repassa o texto. Mesmas chaves de
     * AreaDoAlertaDTO::paraArray(), exceto que `feicoes` vai sem geometria e o
     * desenho vem em `feicoes_geojson` (e `municipios_geojson`, so com
     * criterio territorio), simplificados.
     */
    public function previaDeArquivo(string $caminho): string
    {
        $conteudo = $this->extrator->conteudoDeArquivo($caminho);
        [$cte, $bindings] = $this->cte($this->extrator->feicoes($conteudo));

        $tolArea = self::TOLERANCIA_AREA;
        $tolMun = self::TOLERANCIA_MUNICIPIOS;
        $precisao = self::PRECISAO_EXIBICAO;
        $territorio = AreaDoAlertaDTO::CRITERIO_TERRITORIO;
        $sede = AreaDoAlertaDTO::CRITERIO_SEDE;

        return (string) ConexaoGeo::leitura()->scalar(
            "{$cte}
             SELECT json_build_object(
                'nome_documento', ?::text,
                'feicoes', (
                    SELECT coalesce(json_agg(json_build_object(
                               'id', f.ord, 'nome', f.nome, 'area_km2', f.area_km2) ORDER BY f.ord), '[]')
                      FROM feicoes_area f),
                'feicoes_geojson', json_build_object('type', 'FeatureCollection', 'features', (
                    SELECT coalesce(json_agg(json_build_object(
                               'type', 'Feature',
                               'geometry', ST_AsGeoJSON(ST_SimplifyPreserveTopology(f.geom, {$tolArea}), {$precisao})::json,
                               'properties', json_build_object('id', f.ord, 'nome', f.nome, 'area_km2', f.area_km2)
                           ) ORDER BY f.ord), '[]')
                      FROM feicoes_area f)),
                'municipios', (
                    SELECT coalesce(json_agg(json_build_object(
                               'id', a.id, 'codigo_ibge', a.codigo_ibge, 'nome', a.nome, 'percentual', a.percentual
                           ) ORDER BY a.nome), '[]')
                      FROM atingidos a),
                'municipios_geojson', CASE WHEN ml.carregada THEN json_build_object('type', 'FeatureCollection', 'features', (
                    SELECT coalesce(json_agg(json_build_object(
                               'type', 'Feature',
                               'geometry', ST_AsGeoJSON(ST_SimplifyPreserveTopology(a.territorio, {$tolMun}), {$precisao})::json,
                               'properties', json_build_object('id', a.id, 'codigo_ibge', a.codigo_ibge, 'nome', a.nome, 'percentual', a.percentual)
                           ) ORDER BY a.nome), '[]')
                      FROM atingidos a
                     WHERE a.territorio IS NOT NULL)) END,
                'total_municipios', (SELECT count(*) FROM atingidos),
                'area_total_km2', round((ST_Area(u.geom::geography) / 1000000.0)::numeric, 2),
                'bbox', json_build_object(
                    'min_lat', ST_YMin(u.geom), 'max_lat', ST_YMax(u.geom),
                    'min_lon', ST_XMin(u.geom), 'max_lon', ST_XMax(u.geom)),
                'criterio_municipios', CASE WHEN ml.carregada THEN '{$territorio}' ELSE '{$sede}' END
             )::text
               FROM uniao u, malha ml",
            [...$bindings, $this->extrator->nomeDoDocumento($conteudo)]
        );
    }

    /**
     * CTE comum as consultas: feicoes(ord, nome, geom), uniao(geom),
     * malha(carregada) e atingidos(id, codigo_ibge, nome, territorio,
     * percentual). CTE nao referenciada nao executa, entao quem so le as
     * feicoes nao paga o cruzamento.
     *
     * ST_Force2D porque KML sempre traz altitude; ST_MakeValid porque export
     * do ArcGIS chega com anel auto-intersectado e o ST_Union recusaria.
     *
     * Uniao antes do cruzamento: dois poligonos que se sobrepoem nao contam o
     * mesmo municipio duas vezes, e a area total nao soma a sobreposicao.
     *
     * Cruzamento: territorio quando o municipio tem malha, senao a sede
     * (referencia.municipios.geom e o ponto da sede). Municipio que so encosta
     * na borda entra com percentual perto de zero; a tela mostra o percentual
     * para o operador decidir, em vez de um corte fixo aqui. ST_CoveredBy
     * evita a intersecao (cara) no municipio inteiro dentro da area.
     *
     * Percentual em area planar (graus), e nao geography: e razao dentro de
     * um mesmo municipio, onde a escala quase nao varia (diferenca medida
     * abaixo de 0,01 ponto percentual), e sai ~30% mais rapido.
     *
     * @param list<FeicaoKmlDTO> $feicoes
     * @return array{0: string, 1: list<int|string|null>}
     */
    private function cte(array $feicoes): array
    {
        $valores = [];
        $bindings = [];

        foreach (array_values($feicoes) as $indice => $feicao) {
            $valores[] = '(?::int, ?::text, ?::text)';
            array_push($bindings, $indice + 1, $feicao->nome, $feicao->kmlGeometria);
        }

        $municipios = TabelasGeo::municipios();

        $cte = 'WITH feicoes AS (
                  SELECT ord, nome, ST_MakeValid(ST_Force2D(ST_GeomFromKML(kml))) AS geom
                    FROM (VALUES '.implode(', ', $valores).") AS t(ord, nome, kml)
                ),
                feicoes_area AS (
                  SELECT ord, nome, geom, round((ST_Area(geom::geography) / 1000000.0)::numeric, 2) AS area_km2
                    FROM feicoes
                ),
                uniao AS (SELECT ST_Union(geom) AS geom FROM feicoes),
                malha AS (
                  SELECT EXISTS (SELECT 1 FROM {$municipios} WHERE territorio IS NOT NULL) AS carregada
                ),
                atingidos AS (
                  SELECT m.id, m.codigo_ibge, m.nome, m.territorio,
                         CASE
                           WHEN m.territorio IS NULL THEN NULL
                           WHEN ST_CoveredBy(m.territorio, u.geom) THEN 100.0
                           ELSE round((100.0 * ST_Area(ST_Intersection(u.geom, m.territorio))
                                      / NULLIF(ST_Area(m.territorio), 0))::numeric, 2)
                         END AS percentual
                    FROM {$municipios} m, uniao u
                   WHERE ST_Intersects(u.geom, COALESCE(m.territorio, m.geom))
                )";

        return [$cte, $bindings];
    }
}
