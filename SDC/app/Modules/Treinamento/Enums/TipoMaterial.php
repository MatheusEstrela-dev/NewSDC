<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

/**
 * Tipo do material da Biblioteca (Integracao de Saberes). O CHECK da coluna
 * biblioteca_materiais.tipo espelha estes valores.
 */
enum TipoMaterial: string
{
    case CARTILHA = 'CARTILHA';
    case FOLDER = 'FOLDER';
    case BANNER = 'BANNER';
    case MANUAL = 'MANUAL';
    case APRESENTACAO = 'APRESENTACAO';
    case LOGOMARCA = 'LOGOMARCA';
    case MAPA = 'MAPA';
    case MODELO = 'MODELO';
    case VIDEO = 'VIDEO';
    case OUTRO = 'OUTRO';

    public function label(): string
    {
        return match ($this) {
            self::CARTILHA => 'Cartilha',
            self::FOLDER => 'Folder/Panfleto',
            self::BANNER => 'Banner',
            self::MANUAL => 'Manual/Guia',
            self::APRESENTACAO => 'Apresentação',
            self::LOGOMARCA => 'Logomarca',
            self::MAPA => 'Mapa',
            self::MODELO => 'Modelo',
            self::VIDEO => 'Vídeo',
            self::OUTRO => 'Outro',
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function toSelectArray(): array
    {
        return array_map(
            fn (self $tipo) => ['value' => $tipo->value, 'label' => $tipo->label()],
            self::cases()
        );
    }
}
