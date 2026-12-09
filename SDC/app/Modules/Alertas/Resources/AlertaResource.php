<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Resources;

use App\Modules\Alertas\Models\Alerta;
use App\Modules\Alertas\Models\AlertaEnvio;
use App\Modules\Alertas\Models\AlertaFeicao;
use App\Modules\Alertas\Models\AlertaMunicipio;
use Illuminate\Http\Request;

/**
 * Detalhe do alerta. Espera feicoes carregadas com o scope comGeojson.
 *
 * @mixin Alerta
 */
class AlertaResource extends AlertaIndexResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'mensagem' => $this->mensagem,
            'severidade_dca' => $this->severidade_dca,
            'severidade_dca_rotulo' => $this->severidade_dca !== null
                ? (string) config("alertas.canais.dca.severidades.{$this->severidade_dca}", $this->severidade_dca)
                : null,
            'arquivo_nome' => $this->arquivo_nome,
            'arquivo_hash' => $this->arquivo_hash,
            'nome_documento' => $this->nome_documento,
            'area_km2' => $this->area_km2,
            'criterio_municipios' => $this->criterio_municipios,
            'disparado_por' => $this->disparador?->name,
            'disparado_em' => $this->disparado_em?->toIso8601String(),
            'cancelado_em' => $this->cancelado_em?->toIso8601String(),
            'motivo_cancelamento' => $this->motivo_cancelamento,
            // Decodificado aqui: o L.geoJSON ignora string em silencio e o
            // poligono some do mapa sem erro nenhum (ver MapaLeaflet).
            'feicoes' => $this->feicoes->map(static fn (AlertaFeicao $f): array => [
                'id' => $f->id,
                'ordem' => $f->ordem,
                'nome' => $f->nome,
                'area_km2' => $f->area_km2,
                'geojson' => json_decode((string) $f->getAttribute('geojson'), true),
            ])->all(),
            'municipios' => $this->municipios->map(static fn (AlertaMunicipio $m): array => [
                'id' => $m->id,
                'codigo_ibge' => $m->codigo_ibge,
                'nome' => $m->nome,
                'percentual' => $m->percentual,
            ])->all(),
            'envios' => $this->envios->map(static fn (AlertaEnvio $e): array => [
                'id' => $e->id,
                'canal' => $e->canal->value,
                'canal_rotulo' => $e->canal->rotulo(),
                'operacao' => $e->operacao,
                'status' => $e->status,
                'protocolo_externo' => $e->protocolo_externo,
                'erro' => $e->erro,
                'tentativas' => $e->tentativas,
                'enviado_em' => $e->enviado_em?->toIso8601String(),
                'concluido_em' => $e->concluido_em?->toIso8601String(),
            ])->all(),
        ];
    }
}
