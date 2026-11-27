<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Models;

use App\Support\Database\UsaConexaoDeTreinamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** COMPDEC (municipio) liberada para a turma no modo COMPDECS; municipio_id e municipios.id do sdc (sem FK). */
class TreinamentoCompdec extends Model
{
    use UsaConexaoDeTreinamento;

    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'treinamento.treinamento_compdecs';

    protected $fillable = ['treinamento_id', 'municipio_id'];

    protected $casts = [
        'treinamento_id' => 'integer',
        'municipio_id' => 'integer',
    ];

    public function treinamento(): BelongsTo
    {
        return $this->belongsTo(Treinamento::class, 'treinamento_id');
    }
}
