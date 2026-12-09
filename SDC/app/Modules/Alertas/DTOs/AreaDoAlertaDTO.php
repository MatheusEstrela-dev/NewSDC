<?php

declare(strict_types=1);

namespace App\Modules\Alertas\DTOs;

/**
 * Area-alvo de um alerta, calculada a partir do KML/KMZ.
 *
 * E a previa: nada aqui foi gravado. O mesmo arquivo gera sempre a mesma area.
 */
final readonly class AreaDoAlertaDTO
{
    /** Municipios pelo territorio (malha do IBGE): a area toca o municipio. */
    public const CRITERIO_TERRITORIO = 'territorio';

    /** Municipios pela sede: sem malha carregada, a lista e piso. */
    public const CRITERIO_SEDE = 'sede';

    /**
     * percentual: parte do territorio coberta pela area (0-100); null quando o
     * municipio entrou pela sede, por nao ter malha.
     *
     * @param list<array{id: int, nome: ?string, geojson: array<string, mixed>, area_km2: float}>  $feicoes
     * @param list<array{id: int, codigo_ibge: string, nome: string, percentual: ?float}>          $municipios
     * @param array{min_lat: float, max_lat: float, min_lon: float, max_lon: float}|null           $bbox
     */
    public function __construct(
        public ?string $nomeDocumento,
        public array $feicoes,
        public array $municipios,
        public float $areaTotalKm2,
        public ?array $bbox,
        public string $criterioMunicipios = self::CRITERIO_SEDE,
    ) {
    }

    /** @return array<string, mixed> */
    public function paraArray(): array
    {
        return [
            'nome_documento' => $this->nomeDocumento,
            'feicoes' => $this->feicoes,
            'municipios' => $this->municipios,
            'total_municipios' => count($this->municipios),
            'area_total_km2' => $this->areaTotalKm2,
            'bbox' => $this->bbox,
            // Com 'sede' a tela avisa que a lista e piso: municipio cortado
            // pela area com a sede fora nao aparece.
            'criterio_municipios' => $this->criterioMunicipios,
        ];
    }
}
