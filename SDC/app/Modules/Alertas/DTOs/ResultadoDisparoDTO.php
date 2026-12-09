<?php

declare(strict_types=1);

namespace App\Modules\Alertas\DTOs;

/**
 * O que um provedor devolve, em forma neutra: vira uma linha de alerta_envios
 * (protocolo_externo, requisicao, resposta, erro) sem o chamador conhecer o
 * formato de cada fornecedor.
 */
final readonly class ResultadoDisparoDTO
{
    /**
     * @param  array<string, mixed>|null  $requisicao  o que foi enviado, sem credencial
     * @param  array<string, mixed>|null  $resposta  corpo devolvido pelo provedor
     */
    public function __construct(
        public bool $aceito,
        public ?string $protocoloExterno = null,
        public ?array $requisicao = null,
        public ?array $resposta = null,
        public ?string $erro = null,
    ) {}
}
