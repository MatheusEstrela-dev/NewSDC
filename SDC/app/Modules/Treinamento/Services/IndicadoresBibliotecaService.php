<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services;

use App\Models\Municipio;
use App\Modules\Treinamento\Enums\AcaoAcessoBiblioteca;
use App\Modules\Treinamento\Enums\TipoMaterial;
use App\Modules\Treinamento\Models\AcessoBiblioteca;
use App\Modules\Treinamento\Models\MaterialBiblioteca;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Collection;

/**
 * Indicadores da Biblioteca: visualizacoes e downloads por material, municipio
 * e tipo. Os acessos guardam o municipio do cadastro de quem acessou (NULL =
 * sem vinculo); o nome sai do catalogo do banco principal, resolvido em PHP
 * (nao ha join entre bancos). Materiais retirados entram no historico.
 *
 * Servico sem estado: e singleton no Octane.
 */
class IndicadoresBibliotecaService
{
    public const SEM_MUNICIPIO = 'Sem município';

    private const LIMITE_RANKING = 20;

    /**
     * @param  array{de?: ?string, ate?: ?string, tipo?: ?string, material_id?: int|string|null}  $filtros
     * @return array{totais: array<string, int>, ranking: list<array<string, mixed>>, por_municipio: list<array<string, mixed>>, por_tipo: list<array<string, mixed>>}
     */
    public function resumo(array $filtros): array
    {
        return [
            'totais' => $this->totais($filtros),
            'ranking' => $this->ranking($filtros),
            'por_municipio' => $this->porMunicipio($filtros),
            'por_tipo' => $this->porTipo($filtros),
        ];
    }

    /**
     * Periodo (de/ate, inclusivos) de um ano do painel principal: 01/01 a 31/12.
     * Sem ano (todos os anos) nao ha limite de periodo.
     *
     * @return array{de?: string, ate?: string}
     */
    public function periodoDoAno(?int $ano): array
    {
        return $ano === null ? [] : ['de' => sprintf('%04d-01-01', $ano), 'ate' => sprintf('%04d-12-31', $ano)];
    }

    /**
     * Uma linha por material x municipio (incluindo "Sem municipio"):
     * [material, tipo, municipio, downloads, visualizacoes].
     *
     * @param  array<string, mixed>  $filtros
     * @return Generator<int, array{0: string, 1: string, 2: string, 3: int, 4: int}>
     */
    public function linhasCsv(array $filtros): Generator
    {
        $linhas = $this->base($filtros)
            ->selectRaw('a.material_id, m.titulo, m.tipo, m.deleted_at, a.municipio_id')
            ->selectRaw($this->somas())
            ->groupBy('a.material_id', 'm.titulo', 'm.tipo', 'm.deleted_at', 'a.municipio_id')
            ->orderBy('m.titulo')->orderBy('a.material_id')->orderBy('a.municipio_id')
            ->get();

        $nomes = $this->nomesDosMunicipios($linhas->pluck('municipio_id'));

        foreach ($linhas as $l) {
            yield [
                (string) $l->titulo.($l->deleted_at !== null ? ' (retirado)' : ''),
                $this->rotuloDoTipo((string) $l->tipo),
                $this->nomeDoMunicipio($l->municipio_id, $nomes),
                (int) $l->downloads,
                (int) $l->visualizacoes,
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, int>
     */
    private function totais(array $filtros): array
    {
        $linha = $this->base($filtros)
            ->selectRaw($this->somas())
            ->selectRaw('COUNT(DISTINCT a.material_id) AS materiais, COUNT(DISTINCT a.municipio_id) AS municipios')
            ->first();

        return [
            'downloads' => (int) $linha->downloads,
            'visualizacoes' => (int) $linha->visualizacoes,
            'materiais' => (int) $linha->materiais,
            'municipios' => (int) $linha->municipios,
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function ranking(array $filtros): array
    {
        return $this->base($filtros)
            ->selectRaw('a.material_id, m.titulo, m.tipo, m.deleted_at')
            ->selectRaw($this->somas())
            ->groupBy('a.material_id', 'm.titulo', 'm.tipo', 'm.deleted_at')
            ->orderByDesc('downloads')->orderByDesc('visualizacoes')->orderBy('a.material_id')
            ->limit(self::LIMITE_RANKING)
            ->get()
            ->map(fn ($l) => [
                'material_id' => (int) $l->material_id,
                'titulo' => (string) $l->titulo,
                'tipo_label' => $this->rotuloDoTipo((string) $l->tipo),
                'retirado' => $l->deleted_at !== null,
                'downloads' => (int) $l->downloads,
                'visualizacoes' => (int) $l->visualizacoes,
            ])
            ->values()->all();
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function porMunicipio(array $filtros): array
    {
        $linhas = $this->base($filtros)
            ->selectRaw('a.municipio_id')
            ->selectRaw($this->somas())
            ->groupBy('a.municipio_id')
            ->orderByDesc('downloads')->orderByDesc('visualizacoes')
            ->get();

        $nomes = $this->nomesDosMunicipios($linhas->pluck('municipio_id'));

        return $linhas->map(fn ($l) => [
            'municipio_id' => $l->municipio_id !== null ? (int) $l->municipio_id : null,
            'municipio' => $this->nomeDoMunicipio($l->municipio_id, $nomes),
            'downloads' => (int) $l->downloads,
            'visualizacoes' => (int) $l->visualizacoes,
        ])->values()->all();
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return list<array<string, mixed>>
     */
    private function porTipo(array $filtros): array
    {
        return $this->base($filtros)
            ->selectRaw('m.tipo')
            ->selectRaw($this->somas())
            ->groupBy('m.tipo')
            ->orderByDesc('downloads')->orderBy('m.tipo')
            ->get()
            ->map(fn ($l) => [
                'tipo' => (string) $l->tipo,
                'tipo_label' => $this->rotuloDoTipo((string) $l->tipo),
                'downloads' => (int) $l->downloads,
            ])
            ->values()->all();
    }

    /**
     * Acessos (a) ligados ao material (m) COM os retirados, ja com os filtros.
     *
     * @param  array<string, mixed>  $filtros
     */
    private function base(array $filtros): \Illuminate\Database\Query\Builder
    {
        $acessos = (new AcessoBiblioteca)->getTable();
        $materiais = (new MaterialBiblioteca)->getTable();

        $consulta = AcessoBiblioteca::query()->getQuery()->from($acessos.' as a')
            ->join($materiais.' as m', 'm.id', '=', 'a.material_id');

        if (! empty($filtros['de'])) {
            $consulta->where('a.created_at', '>=', CarbonImmutable::parse($filtros['de'])->startOfDay());
        }
        if (! empty($filtros['ate'])) {
            $consulta->where('a.created_at', '<=', CarbonImmutable::parse($filtros['ate'])->endOfDay());
        }
        if (! empty($filtros['tipo'])) {
            $consulta->where('m.tipo', $filtros['tipo']);
        }
        if (! empty($filtros['material_id'])) {
            $consulta->where('a.material_id', (int) $filtros['material_id']);
        }

        return $consulta;
    }

    /** Contagens por acao: o mesmo trecho para todos os agrupamentos. */
    private function somas(): string
    {
        return sprintf(
            "COALESCE(SUM(CASE WHEN a.acao = '%s' THEN 1 ELSE 0 END), 0) AS downloads, COALESCE(SUM(CASE WHEN a.acao = '%s' THEN 1 ELSE 0 END), 0) AS visualizacoes",
            AcaoAcessoBiblioteca::DOWNLOAD->value,
            AcaoAcessoBiblioteca::VISUALIZACAO->value,
        );
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return array<int, string>
     */
    private function nomesDosMunicipios(Collection $ids): array
    {
        $ids = $ids->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return Municipio::query()->whereIn('id', $ids->all())->pluck('nome', 'id')
            ->map(fn ($nome) => (string) $nome)->all();
    }

    /** @param  array<int, string>  $nomes */
    private function nomeDoMunicipio(mixed $id, array $nomes): string
    {
        return $id === null ? self::SEM_MUNICIPIO : ($nomes[(int) $id] ?? self::SEM_MUNICIPIO);
    }

    private function rotuloDoTipo(string $tipo): string
    {
        return TipoMaterial::tryFrom($tipo)?->label() ?? $tipo;
    }
}
