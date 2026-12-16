<?php

declare(strict_types=1);

namespace App\Modules\Pae\Domain\Events;

use App\Core\Events\DomainEvent;

/**
 * Ficha PAE finalizada. NAO E MAIS EMITIDO: o formulario saiu do modulo em
 * 12/2026. A classe fica para reidratar eventos antigos do outbox e para o
 * ranking seguir reconhecendo os pontos ja creditados.
 *
 *  - actor_user_id     quem operou a finalizacao;
 *  - credited_user_id  o autor da ficha, que recebeu o ponto;
 *  - validador_user_id o analista do protocolo, que nunca herda o premio.
 */
final readonly class FormularioValidadoV1 extends DomainEvent
{
    public function eventName(): string
    {
        return 'pae.formulario.validado';
    }

    public function eventVersion(): int
    {
        return 1;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'formulario_id'     => $this->metadata['formulario_id']     ?? null,
            'protocolo_id'      => $this->metadata['protocolo_id']      ?? null,
            'ciclo'             => $this->metadata['ciclo']             ?? null,
            'actor_user_id'     => $this->metadata['actor_user_id']     ?? null,
            'credited_user_id'  => $this->metadata['credited_user_id']  ?? null,
            'validador_user_id' => $this->metadata['validador_user_id'] ?? null,
            'prazo_em'          => $this->metadata['prazo_em']          ?? null,
            'entregue_em'       => $this->metadata['entregue_em']       ?? null,
        ];
    }
}
