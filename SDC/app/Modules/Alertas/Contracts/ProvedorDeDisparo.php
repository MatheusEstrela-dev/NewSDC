<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Contracts;

use App\Modules\Alertas\DTOs\ResultadoDisparoDTO;
use App\Modules\Alertas\Models\Alerta;

/**
 * Costura do disparo: UM provedor por canal (SMS 40199, DCA).
 *
 * Quem resolve qual implementacao atende cada canal e o
 * Services\ProvedoresDeDisparo, a partir de config('alertas.disparo'). Enquanto
 * o contrato das APIs nao chega, todo canal cai no ProvedorNaoConfigurado, que
 * recusa com mensagem clara em vez de fingir que enviou.
 *
 * Quando a doc chegar, a implementacao real:
 *  - recebe o Alerta com feicoes e municipios ja gravados (o DCA precisa do
 *    poligono; o SMS 40199, dos municipios/CEPs);
 *  - nao escreve em alerta_envios: quem chama (o futuro job de disparo) abre a
 *    linha, chama o provedor e grava o ResultadoDisparoDTO, para a trilha ser
 *    a mesma qualquer que seja o fornecedor;
 *  - lanca excecao em falha de transporte (timeout, 5xx) para o job poder
 *    tentar de novo, e devolve aceito=false em recusa de negocio (texto
 *    invalido, area fora da cobertura), que nao adianta repetir.
 */
interface ProvedorDeDisparo
{
    /**
     * false quando o canal nao tem integracao: a tela trava o botao e diz o
     * motivo sem precisar provocar uma excecao.
     */
    public function disponivel(): bool;

    public function disparar(Alerta $alerta): ResultadoDisparoDTO;

    /** Cancela um envio aceito, pelo protocolo que o proprio provedor devolveu. */
    public function cancelar(Alerta $alerta, string $protocoloExterno): ResultadoDisparoDTO;
}
