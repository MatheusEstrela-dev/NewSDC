<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Services;

use App\Modules\Alertas\DTOs\AlertaDTO;
use App\Modules\Alertas\DTOs\AreaDoAlertaDTO;
use App\Modules\Alertas\Enums\StatusAlerta;
use App\Modules\Alertas\Exceptions\ArquivoDaAreaInvalidoException;
use App\Modules\Alertas\Models\Alerta;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Grava o alerta como RASCUNHO: cabecalho, poligonos, municipios e o arquivo
 * original. Nada e enviado a ninguem aqui.
 */
final class RegistrarAlerta
{
    public function __construct(
        private readonly AreaDoAlerta $area,
    ) {}

    public function executar(AlertaDTO $dto): Alerta
    {
        $conteudo = (string) file_get_contents($dto->arquivo->getRealPath());
        $hash = hash('sha256', $conteudo);

        // Fora da transacao: e leitura (talvez no banco geo) e a parte lenta.
        // Segurar a transacao do sdc aberta durante o PostGIS so prenderia
        // conexao do pool.
        $area = $this->calcularArea($dto->arquivo->getRealPath());

        [$caminho, $gravouAgora] = $this->guardarOriginal($conteudo, $hash);

        try {
            return DB::transaction(fn (): Alerta => $this->gravar($dto, $area, $hash, $caminho));
        } catch (Throwable $e) {
            // Arquivo sem alerta e lixo sem dono. So apaga o que esta chamada
            // criou: o mesmo KML pode ja pertencer a outro alerta.
            if ($gravouAgora) {
                Storage::disk($this->disco())->delete($caminho);
            }

            throw $e;
        }
    }

    private function calcularArea(string $caminho): AreaDoAlertaDTO
    {
        try {
            return $this->area->deArquivo($caminho);
        } catch (QueryException $e) {
            // QueryException tambem e RuntimeException, mas e falha de banco,
            // nao de arquivo: nao pode virar "arquivo invalido" para o operador.
            throw $e;
        } catch (RuntimeException $e) {
            throw new ArquivoDaAreaInvalidoException($e->getMessage(), 0, $e);
        }
    }

    private function gravar(AlertaDTO $dto, AreaDoAlertaDTO $area, string $hash, string $caminho): Alerta
    {
        $alerta = Alerta::create([
            'dominio' => $dto->dominio,
            'nivel' => $dto->nivel,
            'canais' => $dto->canaisValores(),
            'severidade_dca' => $dto->severidadeDca,
            'mensagem' => $dto->mensagem,
            'vigencia_inicio' => $dto->vigenciaInicio,
            'vigencia_fim' => $dto->vigenciaFim,
            'status' => StatusAlerta::Rascunho,
            'arquivo_nome' => mb_substr($dto->arquivo->getClientOriginalName(), 0, 255),
            'arquivo_hash' => $hash,
            'arquivo_path' => $caminho,
            'nome_documento' => $area->nomeDocumento !== null ? mb_substr($area->nomeDocumento, 0, 255) : null,
            'area_km2' => $area->areaTotalKm2,
            'total_municipios' => count($area->municipios),
            // Decisao da AreaDoAlerta (sede ou territorio), gravada porque muda
            // o significado da lista.
            'criterio_municipios' => $area->criterioMunicipios,
            'criado_por' => $dto->criadoPor,
        ]);

        $this->gravarFeicoes($alerta->id, $area->feicoes);

        if ($area->municipios !== []) {
            DB::table('alerta_municipios')->insert(array_map(
                static fn (array $m): array => [
                    'alerta_id' => $alerta->id,
                    'municipio_id' => $m['id'],
                    'codigo_ibge' => $m['codigo_ibge'],
                    'nome' => $m['nome'],
                    'percentual' => $m['percentual'] ?? null,
                ],
                $area->municipios,
            ));
        }

        return $alerta;
    }

    /**
     * Um INSERT so, com a geometria montada pelo PostGIS a partir do GeoJSON
     * que a AreaDoAlerta ja validou. ST_MakeValid de novo porque o GeoJSON vem
     * arredondado em 6 casas, e o arredondamento pode colapsar um anel fino.
     *
     * @param  list<array{id: int, nome: ?string, geojson: array<string, mixed>, area_km2: float}>  $feicoes
     */
    private function gravarFeicoes(int $alertaId, array $feicoes): void
    {
        if ($feicoes === []) {
            return;
        }

        $valores = [];
        $bindings = [];

        foreach ($feicoes as $feicao) {
            $valores[] = '(?, ?, ?, ?, ST_MakeValid(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)))';
            array_push(
                $bindings,
                $alertaId,
                (int) $feicao['id'],
                $feicao['nome'] !== null ? mb_substr((string) $feicao['nome'], 0, 255) : null,
                (float) $feicao['area_km2'],
                json_encode($feicao['geojson'], JSON_THROW_ON_ERROR),
            );
        }

        DB::insert(
            'INSERT INTO alerta_feicoes (alerta_id, ordem, nome, area_km2, geom) VALUES '.implode(', ', $valores),
            $bindings,
        );
    }

    /**
     * Nome pelo hash, nunca pelo nome enviado (acento, barra e espaco de
     * terceiro viram travessia de diretorio). Extensao pela assinatura: KMZ e
     * ZIP e comeca com "PK". Particionado por ano/mes para o diretorio
     * continuar navegavel a olho no bind mount.
     *
     * @return array{0: string, 1: bool} caminho e se o arquivo foi criado agora
     */
    private function guardarOriginal(string $conteudo, string $hash): array
    {
        $extensao = str_starts_with($conteudo, 'PK') ? 'kmz' : 'kml';
        $caminho = sprintf('%s/%s.%s', now()->format('Y/m'), $hash, $extensao);
        $disco = Storage::disk($this->disco());

        if ($disco->exists($caminho)) {
            return [$caminho, false];
        }

        $disco->put($caminho, $conteudo);

        return [$caminho, true];
    }

    private function disco(): string
    {
        return (string) config('alertas.disco', 'alertas');
    }
}
