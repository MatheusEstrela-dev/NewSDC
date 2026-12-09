<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Models;

use App\Models\Municipio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Retrato do municipio atingido no momento em que o alerta foi salvo. */
class AlertaMunicipio extends Model
{
    public $timestamps = false;

    protected $table = 'alerta_municipios';

    protected $fillable = ['alerta_id', 'municipio_id', 'codigo_ibge', 'nome', 'percentual'];

    protected function casts(): array
    {
        return ['percentual' => 'float'];
    }

    public function alerta(): BelongsTo
    {
        return $this->belongsTo(Alerta::class);
    }

    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class);
    }
}
