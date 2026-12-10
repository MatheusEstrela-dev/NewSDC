<?php

declare(strict_types=1);

namespace App\Modules\Inmet\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Nome e REDEC de cada municipio de MG, pelo codigo IBGE.
 *
 * A malha municipal do front (public/geo/mg-municipios.geojson) so traz o
 * codigo (`codarea`). Sem isto, o popup do municipio sem estacao nao teria
 * nome, e o contorno das REDECs (issue #89) nao teria como juntar municipios.
 *
 * A ponte municipio -> REDEC e a do legado: cedec_municipio.Codmundv =
 * municipios.codigo_ibge. Cache de 24h: municipio e REDEC mudam raramente, e a
 * tela de Meteorologia e das mais abertas do plantao.
 */
final class TerritorioDoMapa
{
    public const CACHE = 'meteorologia:territorio-mg';

    /** @return array<string, array{nome: string, redec: ?int}> ibge -> dados */
    public static function municipiosMg(): array
    {
        return Cache::remember(self::CACHE, 86400, static function (): array {
            $linhas = DB::table('municipios')
                ->leftJoin('cedec_municipio', 'cedec_municipio.Codmundv', '=', 'municipios.codigo_ibge')
                ->where('municipios.uf', 'MG')
                ->whereNotNull('municipios.codigo_ibge')
                ->get(['municipios.codigo_ibge', 'municipios.nome', 'cedec_municipio.redec_id']);

            $territorio = [];

            foreach ($linhas as $linha) {
                $territorio[(string) $linha->codigo_ibge] = [
                    'nome' => (string) $linha->nome,
                    'redec' => $linha->redec_id !== null ? (int) $linha->redec_id : null,
                ];
            }

            return $territorio;
        });
    }
}
