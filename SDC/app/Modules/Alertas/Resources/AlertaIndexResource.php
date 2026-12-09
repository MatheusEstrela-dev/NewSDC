<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Resources;

use App\Modules\Alertas\Enums\CanalAlerta;
use App\Modules\Alertas\Models\Alerta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Linha da listagem. Rotulos resolvidos aqui (config do geoespacial e do
 * modulo) para a tela nao precisar receber os dicionarios inteiros.
 *
 * @mixin Alerta
 */
class AlertaIndexResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'status_rotulo' => $this->status->rotulo(),
            'dominio' => $this->dominio,
            'dominio_rotulo' => (string) config("geoespacial.dominios.{$this->dominio}.rotulo", $this->dominio),
            'nivel' => $this->nivel,
            'nivel_rotulo' => (string) config("alertas.niveis_rotulo.{$this->nivel}", $this->nivel),
            'canais' => array_map(static fn (string $valor): array => [
                'chave' => $valor,
                'rotulo' => CanalAlerta::tryFrom($valor)?->rotulo() ?? $valor,
            ], (array) $this->canais),
            'total_municipios' => $this->total_municipios,
            'vigencia_inicio' => $this->vigencia_inicio?->toIso8601String(),
            'vigencia_fim' => $this->vigencia_fim?->toIso8601String(),
            'criado_por' => $this->criador?->name,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
