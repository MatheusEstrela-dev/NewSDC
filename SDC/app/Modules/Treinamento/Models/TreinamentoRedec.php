<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Models;

use App\Support\Database\UsaConexaoDeTreinamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** REDEC liberada para a turma no modo REDECS; redec_id e dec_redecs.id do sdc (sem FK). */
class TreinamentoRedec extends Model
{
    use UsaConexaoDeTreinamento;

    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'treinamento.treinamento_redecs';

    protected $fillable = ['treinamento_id', 'redec_id'];

    protected $casts = [
        'treinamento_id' => 'integer',
        'redec_id' => 'integer',
    ];

    public function treinamento(): BelongsTo
    {
        return $this->belongsTo(Treinamento::class, 'treinamento_id');
    }
}
