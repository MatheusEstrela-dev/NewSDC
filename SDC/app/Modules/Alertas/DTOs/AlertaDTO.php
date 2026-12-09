<?php

declare(strict_types=1);

namespace App\Modules\Alertas\DTOs;

use App\Modules\Alertas\Enums\CanalAlerta;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/**
 * Alerta como o operador montou na tela, ja validado (SalvarAlertaRequest).
 *
 * A area NAO vem do navegador: o RegistrarAlerta recalcula a partir do arquivo.
 * Confiar na previa que a tela mostrou deixaria um cliente adulterado gravar
 * poligono e municipios que o KML nao tem.
 */
final readonly class AlertaDTO
{
    /**
     * @param  list<CanalAlerta>  $canais
     */
    public function __construct(
        public UploadedFile $arquivo,
        public string $dominio,
        public string $nivel,
        public array $canais,
        public ?string $severidadeDca,
        public string $mensagem,
        public CarbonImmutable $vigenciaInicio,
        public CarbonImmutable $vigenciaFim,
        public int $criadoPor,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromRequest(array $data, int $criadoPor): self
    {
        $canais = array_values(array_map(
            static fn (string $canal): CanalAlerta => CanalAlerta::from($canal),
            (array) $data['canais'],
        ));

        return new self(
            arquivo: $data['arquivo'],
            dominio: (string) $data['dominio'],
            nivel: (string) $data['nivel'],
            canais: $canais,
            // Severidade so faz sentido com DCA marcado: o select some da tela,
            // mas o valor antigo continuaria no formulario.
            severidadeDca: in_array(CanalAlerta::Dca, $canais, true) ? ($data['severidade_dca'] ?? null) : null,
            mensagem: (string) $data['mensagem'],
            // datetime-local chega sem fuso: e hora local de quem opera,
            // a mesma do APP_TIMEZONE (America/Sao_Paulo).
            vigenciaInicio: CarbonImmutable::parse((string) $data['vigencia_inicio']),
            vigenciaFim: CarbonImmutable::parse((string) $data['vigencia_fim']),
            criadoPor: $criadoPor,
        );
    }

    /** @return list<string> */
    public function canaisValores(): array
    {
        return array_map(static fn (CanalAlerta $canal): string => $canal->value, $this->canais);
    }
}
