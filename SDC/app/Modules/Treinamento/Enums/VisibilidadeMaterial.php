<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

/**
 * Quem enxerga o material da Biblioteca. PUBLICO: servidor e cidadao logado.
 * RESTRITO: so servidor (o cidadao recebe 404, nem por URL direta).
 */
enum VisibilidadeMaterial: string
{
    case PUBLICO = 'PUBLICO';
    case RESTRITO = 'RESTRITO';

    public function label(): string
    {
        return match ($this) {
            self::PUBLICO => 'Público',
            self::RESTRITO => 'Restrito a servidores',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function toSelectArray(): array
    {
        return array_map(
            fn (self $visibilidade) => ['value' => $visibilidade->value, 'label' => $visibilidade->label()],
            self::cases()
        );
    }
}
