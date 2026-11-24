<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

/** Quem esta por tras de um CPF da lista VIP: servidor vence cidadao; sem nenhum dos dois, SEM_CONTA. */
enum TipoPessoaListaVip: string
{
    case SERVIDOR = 'SERVIDOR';
    case CIDADAO = 'CIDADAO';
    case SEM_CONTA = 'SEM_CONTA';

    public function getLabel(): string
    {
        return match ($this) {
            self::SERVIDOR => 'Servidor',
            self::CIDADAO => 'Cidadão',
            self::SEM_CONTA => 'Sem conta',
        };
    }
}
