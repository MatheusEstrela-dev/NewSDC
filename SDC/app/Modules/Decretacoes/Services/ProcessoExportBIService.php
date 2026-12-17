<?php

declare(strict_types=1);

namespace App\Modules\Decretacoes\Services;

use App\Modules\Decretacoes\Constants\DesastreConstants;
use App\Modules\Decretacoes\Models\Processo;
use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Service responsible for processing and exporting Processo data to Power BI.
 */
class ProcessoExportBIService
{
    private const TIPOS_DECRETO_VALIDOS = ['SE', 'ECP'];

    /** Conexao de leitura (null = default). Ver naConexao(). */
    private ?string $conexao = null;

    public function __construct(
        private readonly ProcessoQueryService $queryService,
        private readonly DanosAmbientaisService $danosAmbientais = new DanosAmbientaisService()
    ) {
    }

    /**
     * Get normalized data for Power BI export.
     *
     * PERFORMANCE: Carrega todos os processos com eager load (municipios/desastres)
     * e calcula totais em 2 queries batch para todos os IDs — sem N+1.
     */
    public function getNormalizedDataForPowerBI(Request $request): array
    {
        $query = $this->queryService->applyFilters($request);

        if ($request->input('include_deleted', false)) {
            $query->withTrashed();
        }

        return $this->normalizarLote($query->with(['municipios', 'desastres'])->get());
    }

    /**
     * Copia do service que le da conexao informada (a materializacao le do
     * membro de BI, nunca do lider). O endpoint ao vivo segue na default.
     */
    public function naConexao(string $conexao): static
    {
        $copia = clone $this;
        $copia->conexao = $conexao;

        return $copia;
    }

    /**
     * Keyset por (updated_at, id) ascendente, incluindo soft-deleted (a
     * linha traz `deletado`). Nao filtra por perfil: uso interno da F2.
     */
    public function consultaIncremental(?Carbon $desde, ?int $aposId, int $lote): Builder
    {
        $modelo = new Processo();
        if ($this->conexao !== null) {
            $modelo->setConnection($this->conexao);
        }
        $query = $modelo->newQuery()->withTrashed()->with(['municipios', 'desastres']);

        if ($desde !== null) {
            $query->where(function (Builder $q) use ($desde, $aposId): void {
                $q->where('updated_at', '>', $desde);
                if ($aposId !== null) {
                    $q->orWhere(fn (Builder $e) => $e->where('updated_at', $desde)->where('id', '>', $aposId));
                }
            });
        }

        return $query->orderBy('updated_at')->orderBy('id')->limit($lote);
    }

    /**
     * Normaliza um lote de processos (uma linha por municipio) calculando
     * os totais em queries batch para todos os ids do lote.
     *
     * Com $comChave, cada linha traz tambem `municipio_id` (0 = sem municipio),
     * necessario a PK da tabela materializada; o export ao vivo nao o pede.
     *
     * @param  Collection<int, Processo>  $processos
     */
    public function normalizarLote(Collection $processos, bool $comChave = false): array
    {
        if ($processos->isEmpty()) {
            return [];
        }

        $processos->loadMissing(['municipios', 'desastres']);

        $allIds = $processos->pluck('id');

        $desastreTotalsBatch = $this->calculateDesastreTotalsBatch($allIds);
        $danosHumanosBatch   = $this->calculateDanosHumanosBatch($allIds);
        $ambientaisBatch     = $this->danosAmbientais->porProcessoMunicipio($allIds, $this->conexao);

        $normalizedData = [];

        foreach ($processos as $entrada) {
            $pid = $entrada->id;

            if ($entrada->municipios->isEmpty()) {
                $normalizedData[] = $this->buildExportRow($entrada, null, [], [], [], $comChave);
                continue;
            }

            foreach ($entrada->municipios as $municipio) {
                $municipioTotals  = $desastreTotalsBatch[$pid][$municipio->id] ?? [];
                $danosHumanos     = $danosHumanosBatch[$pid][$municipio->id] ?? [];
                $danosAmbientais  = $ambientaisBatch[$pid][$municipio->id] ?? [];
                $normalizedData[] = $this->buildExportRow($entrada, $municipio, $municipioTotals, $danosHumanos, $danosAmbientais, $comChave);
            }
        }

        return $normalizedData;
    }

    private function db(): ConnectionInterface
    {
        return DB::connection($this->conexao);
    }

    /**
     * Calcula totais de danos materiais e prejuizos para todos os processos em uma unica query batch.
     *
     * Retorna: [processo_id][municipio_id][categoria_titulo][campo_titulo] = valor
     */
    private function calculateDesastreTotalsBatch(Collection $processoIds): array
    {
        $rows = $this->db()->table('dec_entrada_categoria_desastres as ecd')
            ->join('dec_entrada_desastres as ed', 'ecd.id', '=', 'ed.entrada_categoria_desastre_id')
            ->join('dec_desastre_item_campos as dic', 'ed.item_campo_id', '=', 'dic.id')
            ->join('dec_desastre_categorias as dc', 'ecd.categoria_id', '=', 'dc.id')
            ->whereIn('ecd.entrada_processo_id', $processoIds)
            ->whereIn('dic.tipo', ['number', 'currency'])
            // Cada gravacao manda o valor anterior para a lixeira: sem isto, salvar tres
            // vezes o mesmo dano triplicava o total.
            ->whereNull('ecd.deleted_at')
            ->whereNull('ed.deleted_at')
            ->select(
                'ecd.entrada_processo_id as processo_id',
                'ed.municipio_id',
                'dc.titulo as categoria_titulo',
                'dic.titulo as desastre_campo_titulo',
                'dic.tipo',
                DB::raw("SUM(CAST(COALESCE(NULLIF(TRIM(ed.valor), ''), '0') AS NUMERIC)) as total_valor")
            )
            ->groupBy('ecd.entrada_processo_id', 'ed.municipio_id', 'dc.titulo', 'dic.titulo', 'dic.tipo')
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $pid   = $row->processo_id;
            $mid   = $row->municipio_id;
            $cat   = $row->categoria_titulo;
            $campo = $row->desastre_campo_titulo;
            $valor = $row->tipo === 'currency' ? (float) $row->total_valor : (int) $row->total_valor;

            $result[$pid][$mid][$cat][$campo] = $valor;
        }

        return $result;
    }

    /**
     * Calcula danos humanos para todos os processos em uma unica query batch.
     *
     * Retorna: [processo_id][municipio_id] = ['obitos' => int, 'feridos' => int, ...]
     */
    private function calculateDanosHumanosBatch(Collection $processoIds): array
    {
        $rows = $this->db()->table('dec_entrada_desastres as ed')
            ->join('dec_entrada_categoria_desastres as ecd', 'ed.entrada_categoria_desastre_id', '=', 'ecd.id')
            ->join('dec_desastre_item_campos as dic', 'ed.item_campo_id', '=', 'dic.id')
            ->join('dec_desastre_items as di', 'dic.desastre_item_id', '=', 'di.id')
            ->join('dec_desastre_categorias as dc', 'di.categoria_id', '=', 'dc.id')
            ->whereIn('ecd.entrada_processo_id', $processoIds)
            ->where('dc.id', DesastreConstants::CATEGORIA_DANOS_HUMANOS_ID)
            ->whereNull('ed.deleted_at')
            ->select(
                'ecd.entrada_processo_id as processo_id',
                'ed.municipio_id',
                'di.id as item_id',
                DB::raw("COALESCE(NULLIF(TRIM(ed.valor), ''), '0')::bigint as valor_numerico")
            )
            ->get();

        $emptyDanos = array_fill_keys(array_unique(array_values(DesastreConstants::DANOS_HUMANOS_MAP)), 0);
        $result = [];

        foreach ($rows as $item) {
            $pid = $item->processo_id;
            $mid = $item->municipio_id;
            $key = DesastreConstants::DANOS_HUMANOS_MAP[(int) $item->item_id] ?? null;

            if (!$key) {
                continue;
            }

            if (!isset($result[$pid][$mid])) {
                $result[$pid][$mid] = $emptyDanos;
            }

            $result[$pid][$mid][$key] += (int) $item->valor_numerico;
        }

        return $result;
    }

    /**
     * Build a row for Power BI export.
     */
    private function buildExportRow(
        Processo $entrada,
        ?object $municipio,
        array $municipioTotals,
        array $danosHumanos,
        array $danosAmbientais = [],
        bool $comChave = false
    ): array {
        $row = $this->buildBaseExportRow($entrada, $municipio);
        if ($comChave) {
            $row['municipio_id'] = $municipio?->id ?? 0;
        }
        $row = array_merge($row, $this->buildDanosHumanosRow($danosHumanos));
        $row['danos_humanos_quantidade'] = $this->sumDanosHumanos($row);
        $row = array_merge($row, $this->buildDanosMateriaisRow($municipioTotals));
        // Colunas novas no fim: acrescentar no meio deslocaria as colunas ja
        // mapeadas nos relatorios do Power BI.
        $row = array_merge($row, $this->danosAmbientais->colunasExport($danosAmbientais));

        return $row;
    }

    private function buildBaseExportRow(Processo $entrada, ?object $municipio): array
    {
        $lat = $municipio?->latitude;
        $lng = $municipio?->longitude;

        return [
            'id'                    => $entrada->id,
            'uf'                    => 'MG',
            'municipio'             => $municipio?->nome,
            'codigo_ibge'           => $municipio?->codigo_ibge,
            'macroregiao'           => $municipio?->mesorregiao ?? $municipio?->regiao,
            'latitude'              => $lat !== null ? (string) intval($lat) . '.' : null,
            'longitude'             => $lng !== null ? (string) intval($lng) . '.' : null,
            'latitude_dec'          => $lat !== null ? (float) $lat : null,
            'longitude_dec'         => $lng !== null ? (float) $lng : null,
            'data_registro'         => $entrada->data_entrada,
            'data_criacao'          => $entrada->created_at,
            'deletado'              => $entrada->trashed(),
            'data_delecao'          => $entrada->deleted_at,
            'redec_id'              => $entrada->redec_id,
            'redec'                 => RedecService::labelFor($entrada->redec_id),
            'protocolo'             => $entrada->n_protocolo_fide,
            'cobrade'               => $entrada->tipo_desastre_cobrade,
            'tipo_desastre'         => $entrada->tipo_desastre_nome,
            // Status efetivo: `reconhecimento` (legado) ou `status` (formulario atual)
            'status'                => $entrada->reconhecimento ?: $entrada->status,
            'data_fato'             => $entrada->data_ocorrencia_desastre,
            'data_decreto_municipal'=> $entrada->data_decreto_municipal,
            'data_publicacao_mg'    => $entrada->data_publicacao_mg,
            'prazo_vigencia_dias'   => $entrada->prazo_vigencia,
            'data_vencimento'       => $entrada->data_vencimento,
            'dias_restantes'        => $entrada->dias_restantes,
            'tipo_decreto'          => $this->mapearTipoDecreto($entrada->situacao_anormalidade),
            'processo'              => $entrada->processo,
            'analista'              => $entrada->analista,
        ];
    }

    private function buildDanosHumanosRow(array $danosHumanos): array
    {
        return [
            'obitos'          => $danosHumanos['obitos'] ?? 0,
            'feridos'         => $danosHumanos['feridos'] ?? 0,
            'desalojados'     => $danosHumanos['desalojados'] ?? 0,
            'desabrigados'    => $danosHumanos['desabrigados'] ?? 0,
            'desaparecidos'   => $danosHumanos['desaparecidos'] ?? 0,
            'outros_afetados' => $danosHumanos['outros_afetados'] ?? 0,
        ];
    }

    private function sumDanosHumanos(array $row): int
    {
        return $row['obitos'] + $row['feridos'] + $row['desalojados']
             + $row['desabrigados'] + $row['desaparecidos'] + $row['outros_afetados'];
    }

    private function buildDanosMateriaisRow(array $municipioTotals): array
    {
        $dm  = $municipioTotals[DesastreConstants::CAT_DANOS_MATERIAIS] ?? [];
        $pp  = $municipioTotals[DesastreConstants::CAT_PREJUIZOS_PUBLICOS] ?? [];
        $ppv = $municipioTotals[DesastreConstants::CAT_PREJUIZOS_PRIVADOS] ?? [];

        return [
            'danos_materiais_danificadas' => $dm['Quantidades danificadas'] ?? 0,
            'danos_materiais_destruidas'  => $dm['Quantidades destruídas'] ?? $dm['Quantidades destruidas'] ?? 0,
            'danos_materiais_valor'       => $dm['Valor (R$)'] ?? 0,
            'prejuizos_publicos_valor'    => $pp['Valor do prejuízo (R$)'] ?? $pp['Valor do prejuizo (R$)'] ?? 0,
            'prejuizos_privados_valor'    => $ppv['Valor do prejuízo (R$)'] ?? $ppv['Valor do prejuizo (R$)'] ?? 0,
        ];
    }

    /**
     * Map situacao anormalidade to tipo decreto.
     */
    private function mapearTipoDecreto(?string $situacaoAnormalidade): ?string
    {
        return in_array($situacaoAnormalidade, self::TIPOS_DECRETO_VALIDOS, true) ? $situacaoAnormalidade : null;
    }
}
