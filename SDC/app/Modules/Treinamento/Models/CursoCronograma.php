<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Models;

use App\Modules\Treinamento\Enums\TipoEventoCronograma;
use App\Support\Database\UsaConexaoDeTreinamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Item datado do curso (aula, prova, entrega, encontro). E o que alimenta o
 * calendario do gestor. A entrada ligada a um item do Conteudo nasce do dia relativo
 * do item (CronogramaRelativoService); "ajustada" = data mudada so nesta turma.
 */
class CursoCronograma extends Model
{
    use SoftDeletes;
    use UsaConexaoDeTreinamento;

    protected $table = 'treinamento.curso_cronogramas';

    protected $fillable = [
        'treinamento_id',
        'turma_id',
        'modulo_item_id',
        'titulo',
        'descricao',
        'tipo',
        'inicio',
        'fim',
        'local',
        'ajustada',
    ];

    protected $casts = [
        'treinamento_id' => 'integer',
        'turma_id' => 'integer',
        'modulo_item_id' => 'integer',
        'tipo' => TipoEventoCronograma::class,
        'inicio' => 'datetime',
        'fim' => 'datetime',
        'ajustada' => 'boolean',
    ];

    public function treinamento(): BelongsTo
    {
        return $this->belongsTo(Treinamento::class);
    }

    public function turma(): BelongsTo
    {
        return $this->belongsTo(Turma::class);
    }

    /** Prova da versao a que este item (tipo PROVA) marca a data; so a data de prova tem. */
    public function moduloItem(): BelongsTo
    {
        return $this->belongsTo(ModuloItem::class)->withTrashed();
    }

    /** Cronograma da turma; na padrao entra tambem item antigo sem turma_id. */
    public function scopeDaTurma($query, Turma $turma)
    {
        return $query->where(function ($grupo) use ($turma) {
            $grupo->where('turma_id', $turma->getKey());

            if ($turma->padrao) {
                $grupo->orWhere(fn ($semTurma) => $semTurma->whereNull('turma_id')->where('treinamento_id', $turma->treinamento_id));
            }
        });
    }

    /**
     * Datas de prova (item PROVA ligado a uma prova da versao) das turmas.
     *
     * @param  list<int>  $turmaIds
     */
    public function scopeDatasDeProva($query, array $turmaIds)
    {
        return $query
            ->where('tipo', TipoEventoCronograma::PROVA->value)
            ->whereNotNull('modulo_item_id')
            ->whereIn('turma_id', $turmaIds);
    }

    public function scopePorTreinamento($query, int $treinamentoId)
    {
        return $query->where('treinamento_id', $treinamentoId);
    }

    /** Itens que comecam dentro da janela do calendario. */
    public function scopeNoIntervalo($query, $de, $ate)
    {
        return $query->whereBetween('inicio', [$de, $ate]);
    }
}
