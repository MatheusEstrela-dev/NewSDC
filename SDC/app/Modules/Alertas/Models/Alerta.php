<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Models;

use App\Models\User;
use App\Modules\Alertas\Enums\StatusAlerta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Alerta a populacao. Nasce rascunho; o disparo (ProvedorDeDisparo) muda o
 * status e escreve a trilha em alerta_envios.
 */
class Alerta extends Model
{
    protected $table = 'alertas';

    protected $fillable = [
        'dominio',
        'nivel',
        'canais',
        'severidade_dca',
        'mensagem',
        'vigencia_inicio',
        'vigencia_fim',
        'status',
        'arquivo_nome',
        'arquivo_hash',
        'arquivo_path',
        'nome_documento',
        'area_km2',
        'total_municipios',
        'criterio_municipios',
        'criado_por',
    ];

    protected function casts(): array
    {
        return [
            'canais' => 'array',
            'status' => StatusAlerta::class,
            'vigencia_inicio' => 'immutable_datetime',
            'vigencia_fim' => 'immutable_datetime',
            'disparado_em' => 'immutable_datetime',
            'cancelado_em' => 'immutable_datetime',
            'area_km2' => 'float',
            'total_municipios' => 'integer',
        ];
    }

    public function feicoes(): HasMany
    {
        return $this->hasMany(AlertaFeicao::class)->orderBy('ordem');
    }

    public function municipios(): HasMany
    {
        return $this->hasMany(AlertaMunicipio::class)->orderBy('nome');
    }

    public function envios(): HasMany
    {
        return $this->hasMany(AlertaEnvio::class);
    }

    // withTrashed: usuario desligado continua sendo quem criou ou disparou. Sem
    // isso a autoria some da trilha no dia em que o cadastro e excluido.
    public function criador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criado_por')->withTrashed();
    }

    public function disparador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disparado_por')->withTrashed();
    }
}
