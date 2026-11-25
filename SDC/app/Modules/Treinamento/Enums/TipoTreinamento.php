<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

/** O que a capacitacao e. A modalidade (presencial, EAD...) fica em ModalidadeTreinamento. */
enum TipoTreinamento: string
{
    case TREINAMENTO = 'TREINAMENTO';
    case SEMINARIO = 'SEMINARIO';
    case CURSO = 'CURSO';
    case SIMULADO = 'SIMULADO';
    case WORKSHOP = 'WORKSHOP';
    case WEBINARIO = 'WEBINARIO';

    public function getLabel(): string
    {
        return match ($this) {
            self::TREINAMENTO => 'Treinamento',
            self::SEMINARIO => 'Seminário',
            self::CURSO => 'Curso',
            self::SIMULADO => 'Simulado',
            self::WORKSHOP => 'Workshop',
            self::WEBINARIO => 'Webinário',
        };
    }

    /** Evento: controla presenca em qualquer modalidade e muda o texto do certificado. */
    public function ehEvento(): bool
    {
        return match ($this) {
            self::SEMINARIO, self::SIMULADO, self::WORKSHOP, self::WEBINARIO => true,
            self::TREINAMENTO, self::CURSO => false,
        };
    }

    /** @return list<array{value: string, label: string, evento: bool}> */
    public static function toSelectArray(): array
    {
        return array_map(
            fn (self $tipo) => [
                'value' => $tipo->value,
                'label' => $tipo->getLabel(),
                'evento' => $tipo->ehEvento(),
            ],
            self::cases()
        );
    }
}
