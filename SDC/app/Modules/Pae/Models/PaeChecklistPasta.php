<?php

declare(strict_types=1);

namespace App\Modules\Pae\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pasta do checklist GMG 83 na lista do protocolo (um anexo da Resolucao por pasta). */
final class PaeChecklistPasta extends Model
{
    /** Reune os itens marcados "Nao" em todas as pastas. */
    public const SLUG_CONSOLIDADA = 'consistencia-resultado';

    protected $table = 'pae_checklist_pastas';

    protected $fillable = ['slug', 'nome', 'titulo', 'ordem'];

    protected $casts = ['ordem' => 'integer'];

    public function itens(): HasMany
    {
        return $this->hasMany(PaeChecklistItem::class, 'pasta_id');
    }

    public function consolidaPendencias(): bool
    {
        return $this->slug === self::SLUG_CONSOLIDADA;
    }
}
