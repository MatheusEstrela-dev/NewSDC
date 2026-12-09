<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Services;

use App\Modules\Alertas\Enums\StatusAlerta;
use App\Modules\Alertas\Models\Alerta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Leituras das telas de alerta: listagem paginada e detalhe com mapa. */
final class ConsultaDeAlertas
{
    /**
     * @param  list<StatusAlerta>  $status  Vazio = todos. Lista, e nao um so,
     *                                      porque um card da tela junta mais de
     *                                      um status (falhou + parcial).
     */
    public function listar(array $status = [], int $porPagina = 20): LengthAwarePaginator
    {
        return Alerta::query()
            ->with('criador:id,name')
            ->when($status !== [], static fn ($q) => $q->whereIn(
                'status',
                array_map(static fn (StatusAlerta $s): string => $s->value, $status),
            ))
            ->latest('created_at')
            ->latest('id')
            ->paginate($porPagina)
            ->withQueryString();
    }

    /**
     * Contagem dos cards da listagem numa consulta so (GROUP BY), em vez de um
     * COUNT por card. Status sem alerta volta 0: o card existe mesmo vazio.
     *
     * @return array<string, int> 'total' mais uma chave por StatusAlerta.
     */
    public function contarPorStatus(): array
    {
        // toBase: o cast do enum nao serve para chave de array.
        $porStatus = Alerta::query()
            ->toBase()
            ->selectRaw('status, COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $contagem = ['total' => (int) $porStatus->sum()];

        foreach (StatusAlerta::cases() as $caso) {
            $contagem[$caso->value] = (int) ($porStatus[$caso->value] ?? 0);
        }

        return $contagem;
    }

    public function detalhar(Alerta $alerta): Alerta
    {
        return $alerta->load([
            'criador:id,name',
            'disparador:id,name',
            'feicoes' => static fn ($q) => $q->comGeojson(),
            'municipios',
            'envios',
        ]);
    }

    /**
     * Enquadramento do mapa: caixa dos poligonos gravados, no mesmo formato
     * da previa (min/max lat/lon), que o MapaLeaflet ja sabe usar.
     *
     * @return array{min_lat: float, max_lat: float, min_lon: float, max_lon: float}|null
     */
    public function caixaDoAlerta(Alerta $alerta): ?array
    {
        $caixa = DB::selectOne(
            'SELECT ST_YMin(e) AS min_lat, ST_YMax(e) AS max_lat, ST_XMin(e) AS min_lon, ST_XMax(e) AS max_lon
               FROM (SELECT ST_Extent(geom)::geometry AS e FROM alerta_feicoes WHERE alerta_id = ?) t',
            [$alerta->id],
        );

        if ($caixa?->min_lat === null) {
            return null;
        }

        return [
            'min_lat' => (float) $caixa->min_lat,
            'max_lat' => (float) $caixa->max_lat,
            'min_lon' => (float) $caixa->min_lon,
            'max_lon' => (float) $caixa->max_lon,
        ];
    }
}
