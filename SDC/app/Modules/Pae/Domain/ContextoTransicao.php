<?php

declare(strict_types=1);

namespace App\Modules\Pae\Domain;

/**
 * Origem de uma transicao de status, passada como argumento a cada chamada.
 *
 * Objeto de valor e nao servico com estado: os services do PAE sao singleton
 * no Octane, e um "contexto ativo" guardado no container vazaria entre requests.
 */
final class ContextoTransicao
{
    private const MANUAL = 'manual';

    private const EMISSAO_CCPAE = 'emissao_ccpae';

    private const DECISAO_ADMISSIBILIDADE = 'decisao_admissibilidade';

    private const NOTIFICACAO_EMITIDA = 'notificacao_emitida';

    private const FIM_DA_ESPERA = 'fim_da_espera';

    private const REABERTURA = 'reabertura';

    private function __construct(private readonly string $origem) {}

    public static function manual(): self
    {
        return new self(self::MANUAL);
    }

    /** So o PaeCcpaeService::emitir cria este contexto. */
    public static function emissaoCcpae(): self
    {
        return new self(self::EMISSAO_CCPAE);
    }

    public function ehEmissaoCcpae(): bool
    {
        return $this->origem === self::EMISSAO_CCPAE;
    }

    public static function decisaoAdmissibilidade(): self
    {
        return new self(self::DECISAO_ADMISSIBILIDADE);
    }

    public function ehDecisaoAdmissibilidade(): bool
    {
        return $this->origem === self::DECISAO_ADMISSIBILIDADE;
    }

    /** So o PaeNotificacaoService::emitir cria este contexto. */
    public static function notificacaoEmitida(): self
    {
        return new self(self::NOTIFICACAO_EMITIDA);
    }

    public function ehNotificacaoEmitida(): bool
    {
        return $this->origem === self::NOTIFICACAO_EMITIDA;
    }

    /** Devolutiva registrada, ou espera encerrada pela CEDEC com os ciclos esgotados. */
    public static function fimDaEspera(): self
    {
        return new self(self::FIM_DA_ESPERA);
    }

    public function ehFimDaEspera(): bool
    {
        return $this->origem === self::FIM_DA_ESPERA;
    }

    /** Analise aprovada reaberta pela CEDEC para corrigir o checklist. */
    public static function reabertura(): self
    {
        return new self(self::REABERTURA);
    }

    public function ehReabertura(): bool
    {
        return $this->origem === self::REABERTURA;
    }
}
