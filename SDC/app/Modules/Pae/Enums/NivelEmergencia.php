<?php

declare(strict_types=1);

namespace App\Modules\Pae\Enums;

/** Nivel de emergencia da barragem. O numero e o codigo gravado, nao o nivel: 2 e "Nível 1". */
enum NivelEmergencia: int
{
    case SemEmergencia = 0;
    case Alerta = 1;
    case Nivel1 = 2;
    case Nivel2 = 3;
    case Nivel3 = 4;

    public function rotulo(): string
    {
        return match ($this) {
            self::SemEmergencia => 'Sem emergência',
            self::Alerta => 'Alerta',
            self::Nivel1 => 'Nível 1',
            self::Nivel2 => 'Nível 2',
            self::Nivel3 => 'Nível 3',
        };
    }

    /** @return list<array{value: int, label: string}> */
    public static function opcoes(): array
    {
        return array_map(static fn (self $caso): array => ['value' => $caso->value, 'label' => $caso->rotulo()], self::cases());
    }
}
