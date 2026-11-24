<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

use App\Models\User;
use App\Modules\Treinamento\Models\Cidadao;
use Illuminate\Database\Eloquent\Model;

enum PublicoAlvo: string
{
    case SERVIDORES = 'SERVIDORES';
    case CIDADAOS = 'CIDADAOS';

    public function getLabel(): string
    {
        return match ($this) {
            self::SERVIDORES => 'Só servidores',
            self::CIDADAOS => 'Só cidadãos',
        };
    }

    /** Publico da pessoa: User sem o cargo citizen e servidor; Cidadao e User com o cargo citizen sao cidadaos. */
    public static function de(Model $pessoa): self
    {
        if ($pessoa instanceof User && ! $pessoa->hasRole('citizen')) {
            return self::SERVIDORES;
        }

        return self::CIDADAOS;
    }

    public function aceita(Model $inscrito): bool
    {
        return ($inscrito instanceof User || $inscrito instanceof Cidadao) && self::de($inscrito) === $this;
    }

    public static function toSelectArray(): array
    {
        return array_map(
            fn (self $publico) => [
                'value' => $publico->value,
                'label' => $publico->getLabel(),
            ],
            self::cases()
        );
    }
}
