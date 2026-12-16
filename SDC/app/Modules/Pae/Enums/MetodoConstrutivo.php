<?php

declare(strict_types=1);

namespace App\Modules\Pae\Enums;

/** Metodo construtivo da barragem. */
enum MetodoConstrutivo: string
{
    case Jusante = 'Jusante';
    case Montante = 'Montante';
    case EtapaUnica = 'Etapa única';
    case LinhaDeCentro = 'Linha de Centro';

    /** @return list<array{value: string, label: string}> */
    public static function opcoes(): array
    {
        return array_map(static fn (self $caso): array => ['value' => $caso->value, 'label' => $caso->value], self::cases());
    }
}
