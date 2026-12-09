<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Models;

use App\Modules\Treinamento\Enums\TipoItem;
use App\Support\Database\UsaConexaoDeTreinamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ModuloItem extends Model
{
    use SoftDeletes, UsaConexaoDeTreinamento;

    protected $table = 'treinamento.modulo_itens';

    protected $fillable = [
        'modulo_id',
        'tipo',
        'titulo',
        'descricao',
        'ordem',
        'obrigatorio',
        'arquivo_path',
        'arquivo_nome',
        'arquivo_mime',
        'arquivo_tamanho',
        'total_paginas',
        'exige_tempo_leitura',
        'carga_horaria_minutos',
        'video_id',
        'origem_item_id',
        'alterado_desde_copia',
        // Data no cronograma relativa ao inicio de cada turma (AgendaRelativa).
        'agenda_dia',
        'agenda_hora',
        'agenda_dia_fim',
        'agenda_hora_fim',
    ];

    protected $casts = [
        'tipo' => TipoItem::class,
        'ordem' => 'integer',
        'obrigatorio' => 'boolean',
        'arquivo_tamanho' => 'integer',
        'total_paginas' => 'integer',
        'exige_tempo_leitura' => 'boolean',
        'carga_horaria_minutos' => 'integer',
        'video_id' => 'integer',
        'origem_item_id' => 'integer',
        'alterado_desde_copia' => 'boolean',
        'agenda_dia' => 'integer',
        'agenda_dia_fim' => 'integer',
    ];

    public function modulo(): BelongsTo
    {
        return $this->belongsTo(Modulo::class);
    }

    /** Item de onde este foi copiado numa nova versao do curso (NULL se nao e copia). */
    public function origem(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origem_item_id');
    }

    /**
     * Registra que o conteudo da copia divergiu do item de origem. So itens
     * copiados (origem_item_id preenchido) carregam a marca.
     */
    public function marcarAlterado(): void
    {
        if ($this->origem_item_id !== null && ! $this->alterado_desde_copia) {
            $this->update(['alterado_desde_copia' => true]);
        }
    }

    /** Configuracao da prova; existe so em itens PROVA. */
    public function prova(): HasOne
    {
        return $this->hasOne(Prova::class);
    }

    /**
     * O PDF de leitura so e exibido dentro da sala, onde o tempo minimo de leitura
     * conta: para quem cursa ele nunca sai como download nem abre fora dela. Os
     * demais arquivos (anexo do projeto) podem ser baixados.
     */
    public function soExibidoNaSala(): bool
    {
        return $this->tipo === TipoItem::PDF;
    }

    public function temArquivo(): bool
    {
        return $this->arquivo_path !== null && $this->arquivo_path !== '';
    }

    /**
     * Formato do material de leitura, pela extensao do arquivo enviado: PPTX (apresentacao) ou
     * PDF. A sala escolhe o leitor por ele; null quando o item nao e material ou nao tem arquivo.
     */
    public function formatoDoMaterial(): ?string
    {
        if ($this->tipo !== TipoItem::PDF || ! $this->temArquivo()) {
            return null;
        }

        return str_ends_with(strtolower((string) $this->arquivo_nome), '.pptx') ? 'PPTX' : 'PDF';
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Video::class);
    }

    public function temVideoPublicado(): bool
    {
        return $this->tipo === TipoItem::VIDEO && $this->video?->temVersaoPublicada() === true;
    }

    /**
     * Teto da posicao de progresso: paginas no PDF, segundos no video com versao publicada;
     * null quando o item nao registra progresso por posicao.
     */
    public function totalProgresso(): ?int
    {
        return match ($this->tipo) {
            TipoItem::PDF => max(1, (int) $this->total_paginas),
            TipoItem::VIDEO => $this->temVideoPublicado() ? $this->video->duracao_segundos : null,
            default => null,
        };
    }
}
