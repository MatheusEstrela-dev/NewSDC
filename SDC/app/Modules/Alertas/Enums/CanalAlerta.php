<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Enums;

enum CanalAlerta: string
{
    case Sms = 'sms';
    case Dca = 'dca';

    public function rotulo(): string
    {
        return (string) config("alertas.canais.{$this->value}.rotulo", $this->value);
    }

    /** @return array<string, mixed> Configuracao do canal, com a chave junto. */
    public function paraTela(): array
    {
        return ['chave' => $this->value] + (array) config("alertas.canais.{$this->value}", []);
    }

    /** @return list<array<string, mixed>> */
    public static function todosParaTela(): array
    {
        return array_map(static fn (self $canal): array => $canal->paraTela(), self::cases());
    }
}
