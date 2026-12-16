<?php

declare(strict_types=1);

namespace App\Modules\Pae\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PaeAdmissibilidadeDecisao extends Model
{
    public const ROTULOS = [
        'admitido' => 'Admitido',
        'correcao_solicitada' => 'Correção solicitada',
        'reprovado_sumariamente' => 'Reprovado sumariamente',
    ];

    protected $table = 'pae_admissibilidade_decisoes';

    protected $fillable = [
        'protocolo_id', 'tipo', 'chave_idempotencia', 'fundamentacao', 'fundamentos',
        'checklist_snapshot', 'triagem_versao', 'submetido_em', 'transitorio_confirmado',
        'notificado_em', 'prazo_correcao_em', 'num_sei',
        'decidido_por', 'decidido_em',
    ];

    protected $casts = [
        'fundamentos' => 'array',
        'checklist_snapshot' => 'array',
        'triagem_versao' => 'integer',
        'submetido_em' => 'date',
        'transitorio_confirmado' => 'boolean',
        'notificado_em' => 'date',
        'prazo_correcao_em' => 'date',
        'decidido_em' => 'datetime',
    ];

    public function protocolo(): BelongsTo
    {
        return $this->belongsTo(PaeProtocolo::class, 'protocolo_id');
    }

    public function decisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decidido_por');
    }
}
