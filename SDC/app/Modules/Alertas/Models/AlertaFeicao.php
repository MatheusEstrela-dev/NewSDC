<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Poligono do alerta. A coluna geom so e escrita por SQL cru
 * (RegistrarAlerta) e lida pelo scope comGeojson: o Eloquent nao conhece
 * geometria e devolveria o WKB binario.
 */
class AlertaFeicao extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'alerta_feicoes';

    protected $guarded = ['id', 'geom'];

    protected function casts(): array
    {
        return [
            'ordem' => 'integer',
            'area_km2' => 'float',
        ];
    }

    public function alerta(): BelongsTo
    {
        return $this->belongsTo(Alerta::class);
    }

    /** Colunas comuns + geom como texto GeoJSON (6 casas, ~10 cm). */
    public function scopeComGeojson(Builder $query): Builder
    {
        return $query->select(['id', 'alerta_id', 'ordem', 'nome', 'area_km2'])
            ->selectRaw('ST_AsGeoJSON(geom, 6) AS geojson');
    }
}
