<?php

declare(strict_types=1);

namespace App\Modules\Decretacoes\Services;

use App\Modules\Decretacoes\Filters\ProcessoFilter;
use Illuminate\Support\Facades\DB;

/**
 * Municipio do processo sempre pelo cadastro atual (`municipios`).
 *
 * O sistema antigo gravava em `municipio_id` o id de `cedec_municipio`; este grava o
 * de `municipios`. Para quem compara os numeros, o mesmo municipio virava dois:
 * salvar a edicao removia o vinculo antigo junto com os danos dele.
 *
 * Um id e antigo quando nao existe em `municipios`, ou quando existe nos dois
 * cadastros e o protocolo FIDE traz o IBGE do municipio da CEDEC. Sem prova, o id
 * fica como esta.
 */
class MunicipiosDoProcessoService
{
    /**
     * Ids antigos de um processo, ou de todos, e o id atual de cada um. So leitura.
     *
     * @return list<array{processo_id: int, antigo: int, atual: int}>
     */
    public function antigos(?int $processoId = null): array
    {
        return $this->consultar($processoId, '(mesmo.id IS NULL OR v.ibge = novo.codigo_ibge)');
    }

    /**
     * Ids que existem nos dois cadastros sem protocolo que diga de qual vieram.
     *
     * @return list<array{processo_id: int, antigo: int, atual: int}>
     */
    public function semProva(): array
    {
        return $this->consultar(null, 'mesmo.id IS NOT NULL AND v.ibge IS NULL');
    }

    /** @return array<int, int> id gravado => id atual, so dos que mudam */
    public function idsAtuais(int $processoId): array
    {
        return array_column($this->antigos($processoId), 'atual', 'antigo');
    }

    /**
     * Municipios vinculados ao processo, com o id do cadastro atual.
     *
     * @return list<array{id: int, nome: string, codigo_ibge: string}>
     */
    public function doProcesso(int $processoId): array
    {
        $atuais = $this->idsAtuais($processoId);

        $ids = DB::table('dec_decreto_municipios')
            ->where('entrada_processos_id', $processoId)
            ->whereNull('deleted_at')
            ->pluck('municipio_id')
            ->map(fn ($id): int => $atuais[(int) $id] ?? (int) $id);

        return DB::table('municipios')
            ->whereIn('id', $ids)
            ->orderBy('nome')
            ->get(['id', 'nome', 'codigo_ibge'])
            ->map(fn (object $m): array => ['id' => (int) $m->id, 'nome' => $m->nome, 'codigo_ibge' => $m->codigo_ibge])
            ->all();
    }

    /**
     * Troca os ids antigos pelos atuais nos vinculos, nos blocos e nos valores de
     * dano, inclusive os da lixeira. Repetir nao muda nada.
     *
     * Um UPDATE por tabela, e nao um por municipio: o id atual de um pode ser o id
     * antigo de outro, e a troca seguinte pegaria o que a anterior acabou de gravar.
     *
     * @return array{vinculos: int, blocos: int, valores: int}
     */
    public function converter(?int $processoId = null): array
    {
        return DB::transaction(function () use ($processoId): array {
            $antigos = $this->antigos($processoId);

            if ($antigos === []) {
                return ['vinculos' => 0, 'blocos' => 0, 'valores' => 0];
            }

            $mapa = json_encode($antigos, JSON_THROW_ON_ERROR);

            $feito = [
                'vinculos' => $this->trocar('dec_decreto_municipios', 'entrada_processos_id', $mapa),
                'blocos'   => $this->trocar('dec_entrada_categoria_desastres', 'entrada_processo_id', $mapa),
                'valores'  => $this->trocar('dec_entrada_desastres', 'entrada_processo_id', $mapa),
            ];

            DB::afterCommit(function (): void {
                ProcessoFilter::clearCache();
                app(ProcessoStatsService::class)->clearCache();
            });

            return $feito;
        });
    }

    private function trocar(string $tabela, string $colunaDoProcesso, string $mapa): int
    {
        return DB::update(
            "UPDATE {$tabela} t SET municipio_id = m.atual
               FROM json_to_recordset(?::json) AS m(processo_id bigint, antigo bigint, atual bigint)
              WHERE t.{$colunaDoProcesso} = m.processo_id AND t.municipio_id = m.antigo",
            [$mapa],
        );
    }

    /**
     * O protocolo do proprio processo so serve de prova quando ele tem um municipio so:
     * com varios, nao da para saber de qual deles e o IBGE.
     *
     * @return list<array{processo_id: int, antigo: int, atual: int}>
     */
    private function consultar(?int $processoId, string $condicao): array
    {
        $do = fn (string $coluna): string => $processoId === null ? 'TRUE' : "{$coluna} = {$processoId}";

        $linhas = DB::select(<<<SQL
            WITH pares AS (
                SELECT entrada_processos_id AS processo_id, municipio_id FROM dec_decreto_municipios WHERE {$do('entrada_processos_id')}
                UNION
                SELECT entrada_processo_id, municipio_id FROM dec_entrada_categoria_desastres WHERE {$do('entrada_processo_id')}
                UNION
                SELECT entrada_processo_id, municipio_id FROM dec_entrada_desastres WHERE {$do('entrada_processo_id')}
            ), provas AS (
                SELECT p.processo_id, p.municipio_id, COALESCE(
                    (SELECT MAX(split_part(dm.n_protocolo_fide, '-', 3)) FROM dec_decreto_municipios dm
                      WHERE dm.entrada_processos_id = p.processo_id AND dm.municipio_id = p.municipio_id
                        AND length(split_part(dm.n_protocolo_fide, '-', 3)) = 7),
                    CASE WHEN COUNT(*) OVER (PARTITION BY p.processo_id) = 1
                          AND length(split_part(e.n_protocolo_fide, '-', 3)) = 7
                         THEN split_part(e.n_protocolo_fide, '-', 3) END
                ) AS ibge
                FROM pares p
                LEFT JOIN dec_entrada_processos e ON e.id = p.processo_id
            )
            SELECT v.processo_id, v.municipio_id AS antigo, novo.id AS atual
              FROM provas v
              JOIN cedec_municipio c ON c.id = v.municipio_id
              JOIN municipios novo ON novo.codigo_ibge = LEFT(c."Codmundv", 7)
              LEFT JOIN municipios mesmo ON mesmo.id = v.municipio_id
             WHERE novo.id <> v.municipio_id AND ({$condicao})
             ORDER BY 1, 2
            SQL);

        return array_map(fn (object $l): array => [
            'processo_id' => (int) $l->processo_id,
            'antigo'      => (int) $l->antigo,
            'atual'       => (int) $l->atual,
        ], $linhas);
    }
}
