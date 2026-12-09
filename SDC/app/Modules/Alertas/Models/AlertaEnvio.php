<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Models;

use App\Models\User;
use App\Modules\Alertas\Enums\CanalAlerta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trilha de um canal: uma linha por (alerta, canal, operacao). Escrita pelo
 * disparo quando ele existir; hoje so e lida pela tela de detalhe.
 */
class AlertaEnvio extends Model
{
    protected $table = 'alerta_envios';

    protected $fillable = [
        'alerta_id',
        'canal',
        'operacao',
        'status',
        'provedor',
        'protocolo_externo',
        'requisicao',
        'resposta',
        'erro',
        'tentativas',
        'solicitado_por',
        'enviado_em',
        'concluido_em',
    ];

    protected function casts(): array
    {
        return [
            'canal' => CanalAlerta::class,
            'requisicao' => 'array',
            'resposta' => 'array',
            'tentativas' => 'integer',
            'enviado_em' => 'immutable_datetime',
            'concluido_em' => 'immutable_datetime',
        ];
    }

    public function alerta(): BelongsTo
    {
        return $this->belongsTo(Alerta::class);
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitado_por');
    }
}
