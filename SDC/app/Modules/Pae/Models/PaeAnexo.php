<?php

declare(strict_types=1);

namespace App\Modules\Pae\Models;

use App\Models\User;
use App\Modules\Notificacoes\Enums\AcaoTrilha;
use App\Modules\Notificacoes\Support\TrilhaNoProtocoloPai;
use App\Modules\Pae\Enums\CategoriaAnexo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Arquivo do protocolo PAE. Removido some do disco, mas a linha fica no historico. */
final class PaeAnexo extends Model
{
    use SoftDeletes, TrilhaNoProtocoloPai;

    protected $table = 'pae_anexos';

    protected $fillable = [
        'protocolo_id',
        'categoria',
        'nome_original',
        'nome_arquivo',
        'mime_type',
        'tamanho_bytes',
        'path',
        'disk',
        'descricao',
        'uploaded_by',
        'removido_por',
    ];

    protected $casts = [
        'tamanho_bytes' => 'integer',
        'categoria' => CategoriaAnexo::class,
    ];

    public function protocolo(): BelongsTo
    {
        return $this->belongsTo(PaeProtocolo::class, 'protocolo_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function removedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removido_por');
    }

    public function getTamanhoFormatadoAttribute(): string
    {
        $bytes = $this->tamanho_bytes;

        if ($bytes >= 1_048_576) {
            return number_format($bytes / 1_048_576, 2) . ' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }

        return $bytes . ' bytes';
    }

    // ─── Trilha de acoes no protocolo pai ───────────────────────────────────

    public function protocoloDaTrilhaClasse(): string
    {
        return PaeProtocolo::class;
    }

    public function protocoloDaTrilhaChave(): int|string|null
    {
        return $this->protocolo_id;
    }

    public function acaoNaTrilhaDoProtocolo(): AcaoTrilha
    {
        return AcaoTrilha::Relacionado;
    }

    public function rotuloNaTrilhaDoProtocolo(): ?string
    {
        return 'um novo anexo';
    }
}
