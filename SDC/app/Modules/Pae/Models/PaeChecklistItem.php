<?php

declare(strict_types=1);

namespace App\Modules\Pae\Models;

use App\Modules\Pae\Enums\TipoItemChecklist;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PaeChecklistItem extends Model
{
    protected $table = 'pae_checklist_itens';

    protected $fillable = [
        'pasta_id', 'codigo', 'grupo', 'texto', 'base_legal', 'gravidade', 'artigos', 'tipo', 'resposta_desfavoravel', 'ordem', 'ativo',
    ];

    protected $casts = [
        'tipo' => TipoItemChecklist::class,
        'ordem' => 'integer',
        'ativo' => 'boolean',
    ];

    public function pasta(): BelongsTo
    {
        return $this->belongsTo(PaeChecklistPasta::class, 'pasta_id');
    }

    public function respostas(): HasMany
    {
        return $this->hasMany(PaeChecklistResposta::class, 'item_id');
    }

    /** Item desativado continua visivel no protocolo que ja o respondeu. */
    public function scopeVisiveisNo(Builder $query, PaeProtocolo $protocolo): void
    {
        $query->where(static fn (Builder $q) => $q
            ->where('ativo', true)
            ->orWhereHas('respostas', static fn (Builder $r) => $r->where('protocolo_id', $protocolo->id)));
    }

    /** So perguntas contam no progresso; marcacao e texto livre ficam fora. */
    public function scopeAvaliaveis(Builder $query): void
    {
        $query->where('tipo', TipoItemChecklist::Resposta);
    }
}
