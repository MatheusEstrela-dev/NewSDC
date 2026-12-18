<?php

declare(strict_types=1);

namespace App\Modules\Pae\Enums;

/**
 * Situacao do prazo de analise do protocolo (Art. 9), lida pela listagem.
 */
enum SituacaoPrazo: string
{
    case OK = 'ok';
    case PROXIMO = 'proximo';
    case VENCIDO = 'vencido';
    case PAUSADO = 'pausado';
    case SEM_DATA = 'sem_data';

    /** Texto da situacao na emissao do protocolo (impressao e e-mail da notificacao). */
    public function rotulo(): string
    {
        return match ($this) {
            self::OK => 'Em dia',
            self::PROXIMO => 'Próximo do vencimento',
            self::VENCIDO => 'Vencido',
            self::PAUSADO => 'Pausado por diligência',
            self::SEM_DATA => 'Sem data da FEAM',
        };
    }
}
