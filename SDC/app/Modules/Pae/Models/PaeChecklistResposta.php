<?php

declare(strict_types=1);

namespace App\Modules\Pae\Models;

use App\Models\User;
use App\Modules\Pae\Enums\RespostaChecklist;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PaeChecklistResposta extends Model
{
    protected $table = 'pae_checklist_respostas';

    protected $fillable = ['protocolo_id', 'item_id', 'resposta', 'observacao', 'updated_by'];

    protected $casts = ['resposta' => RespostaChecklist::class];

    public function protocolo(): BelongsTo
    {
        return $this->belongsTo(PaeProtocolo::class, 'protocolo_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PaeChecklistItem::class, 'item_id');
    }

    public function atualizador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
