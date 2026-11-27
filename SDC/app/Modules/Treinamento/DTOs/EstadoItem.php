<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\DTOs;

use App\Modules\Treinamento\Enums\StatusEntrega;
use App\Modules\Treinamento\Enums\StatusProgresso;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Support\CalendarioDaTurma;
use App\Support\Html\TextoRico;
use Carbon\CarbonImmutable;

final readonly class EstadoItem
{
    public function __construct(
        public ModuloItem $item,
        public bool $liberado,
        public ?StatusProgresso $status,
        public int $posicao,
        public ?StatusEntrega $entrega,
        public ?string $parecer,
        public ?array $video = null,
        public ?array $prova = null,
        public ?CarbonImmutable $abreEm = null,
        public ?string $dataRotulo = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->item->id,
            'tipo' => $this->item->tipo->value,
            'titulo' => $this->item->titulo,
            // HTML limpo (a sala exibe com v-html); descricao antiga em texto vira paragrafos.
            'descricao' => TextoRico::limpar($this->item->descricao),
            'obrigatorio' => $this->item->obrigatorio,
            'total_paginas' => $this->item->total_paginas,
            'exige_tempo_leitura' => $this->item->exige_tempo_leitura,
            'tem_arquivo' => $this->item->temArquivo(),
            // PDF ou PPTX: a sala abre o material no leitor do formato.
            'formato' => $this->item->formatoDoMaterial(),
            'liberado' => $this->liberado,
            'status' => $this->status?->value,
            'posicao' => $this->posicao,
            'entrega' => $this->entrega?->value,
            'entrega_label' => $this->entrega?->getLabel(),
            'parecer' => $this->parecer,
            'video' => $this->video,
            'prova' => $this->prova,
            'abre_em' => $this->abreEm?->toIso8601String(),
            'data_rotulo' => $this->dataRotulo,
            // Data que ainda trava a prova: a sala a destaca ("abre 22/12").
            'data_e_abertura' => $this->abreEm !== null,
            'abre_em_rotulo' => $this->abreEm === null ? null : CalendarioDaTurma::rotuloDaAbertura($this->abreEm),
        ];
    }
}
