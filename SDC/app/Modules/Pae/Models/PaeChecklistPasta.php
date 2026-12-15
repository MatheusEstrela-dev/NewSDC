<?php

declare(strict_types=1);

namespace App\Modules\Pae\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pasta do checklist GMG 83 na lista do protocolo (um anexo da Resolucao por pasta). */
final class PaeChecklistPasta extends Model
{
    /** Reune as pendencias de todas as pastas. */
    public const SLUG_CONSOLIDADA = 'consistencia-resultado';

    /** Pre-requisitos do protocolo (Anexo J): a pasta preenchida na entrada. */
    public const SLUG_TRIAGEM = 'anexo-j';

    protected $table = 'pae_checklist_pastas';

    protected $fillable = ['slug', 'nome', 'titulo', 'ordem'];

    protected $casts = ['ordem' => 'integer'];

    public function itens(): HasMany
    {
        return $this->hasMany(PaeChecklistItem::class, 'pasta_id');
    }

    public function ehTriagem(): bool
    {
        return $this->slug === self::SLUG_TRIAGEM;
    }

    public function consolidaPendencias(): bool
    {
        return $this->slug === self::SLUG_CONSOLIDADA;
    }
}
