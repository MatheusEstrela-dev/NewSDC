<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Medalhao\Support\TabelasGeo;
use App\Support\Database\ConexaoGeo;
use Illuminate\Console\Command;
use JsonException;

/**
 * Carrega o territorio de cada municipio (malha do IBGE) em
 * referencia.municipios.territorio, casando pelo codigo IBGE de 7 digitos.
 *
 * Idempotente: rodar de novo so regrava a mesma geometria. Municipio que nao
 * casar fica com territorio nulo, e o cruzamento dos alertas cai para a sede
 * so nele.
 */
class ImportarMalhaMunicipalCommand extends Command
{
    protected $signature = 'municipios:importar-malha {arquivo? : GeoJSON da malha (padrao: database/data/malha_municipios_mg.geojson)}';

    protected $description = 'Carrega a malha municipal do IBGE (GeoJSON) em referencia.municipios.territorio';

    /** Feicoes por UPDATE: 2 parametros cada, longe do limite de 65535 do Postgres. */
    private const LOTE = 100;

    public function handle(): int
    {
        $arquivo = (string) ($this->argument('arquivo') ?? database_path('data/malha_municipios_mg.geojson'));

        if (! is_file($arquivo)) {
            $this->error("Arquivo nao encontrado: {$arquivo}");

            return self::FAILURE;
        }

        try {
            $malha = $this->territoriosDoGeoJson((string) file_get_contents($arquivo));
        } catch (JsonException $e) {
            $this->error('GeoJSON invalido: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($malha === []) {
            $this->error('Nenhuma feicao com propriedade codarea no arquivo.');

            return self::FAILURE;
        }

        $casados = $this->gravar($malha);
        $this->relatar($malha, $casados);

        return self::SUCCESS;
    }

    /**
     * codarea => geometria (texto GeoJSON). A API de malhas do IBGE identifica
     * o municipio em properties.codarea.
     *
     * @return array<string, string>
     *
     * @throws JsonException
     */
    private function territoriosDoGeoJson(string $conteudo): array
    {
        $dados = json_decode($conteudo, true, 512, JSON_THROW_ON_ERROR);
        $malha = [];

        foreach ($dados['features'] ?? [] as $feicao) {
            $codigo = (string) ($feicao['properties']['codarea'] ?? '');

            if ($codigo !== '' && isset($feicao['geometry'])) {
                $malha[$codigo] = json_encode($feicao['geometry'], JSON_THROW_ON_ERROR);
            }
        }

        return $malha;
    }

    /**
     * Grava em lotes numa transacao: falha no meio nao deixa malha pela metade.
     *
     * ST_MakeValid porque divisa digitalizada as vezes fecha anel torto; o
     * CollectionExtract(3) descarta a linha solta que o MakeValid pode gerar,
     * e o ST_Multi encaixa Polygon na coluna MultiPolygon. A malha vem em
     * SIRGAS 2000, que difere do WGS 84 em menos de 1 m: SRID 4326 direto.
     *
     * @param array<string, string> $malha
     * @return list<string> codigos IBGE que casaram
     */
    private function gravar(array $malha): array
    {
        $db = ConexaoGeo::conexao();
        $tabela = TabelasGeo::municipios();

        return $db->transaction(function () use ($db, $tabela, $malha): array {
            $casados = [];

            foreach (array_chunk($malha, self::LOTE, true) as $lote) {
                $valores = implode(', ', array_fill(0, count($lote), '(?::varchar, ?::text)'));
                $bindings = [];

                foreach ($lote as $codigo => $geometria) {
                    array_push($bindings, (string) $codigo, $geometria);
                }

                $linhas = $db->select(
                    "UPDATE {$tabela} m
                        SET territorio = ST_Multi(ST_CollectionExtract(ST_MakeValid(
                                ST_SetSRID(ST_GeomFromGeoJSON(v.geojson), 4326)), 3))
                       FROM (VALUES {$valores}) AS v(codigo, geojson)
                      WHERE m.codigo_ibge = v.codigo
                  RETURNING m.codigo_ibge",
                    $bindings
                );

                array_push($casados, ...array_map(static fn (object $l): string => (string) $l->codigo_ibge, $linhas));
            }

            return $casados;
        });
    }

    /**
     * @param array<string, string> $malha
     * @param list<string>          $casados
     */
    private function relatar(array $malha, array $casados): void
    {
        $semMunicipio = array_values(array_diff(array_map('strval', array_keys($malha)), $casados));

        $semTerritorio = ConexaoGeo::conexao()->table(TabelasGeo::municipios())
            ->whereNull('territorio')
            ->orderBy('nome')
            ->get(['codigo_ibge', 'nome']);

        $total = ConexaoGeo::conexao()->table(TabelasGeo::municipios())->count();

        $this->info(sprintf('%d de %d municipio(s) com territorio carregado.', count($casados), $total));

        if ($semMunicipio !== []) {
            $this->warn('Codigos da malha sem municipio cadastrado: '.implode(', ', $semMunicipio));
        }

        if ($semTerritorio->isNotEmpty()) {
            $this->warn('Municipios sem territorio (o alerta usa a sede neles):');
            $this->table(['codigo_ibge', 'nome'], $semTerritorio->map(static fn (object $m): array => (array) $m)->all());
        }
    }
}
