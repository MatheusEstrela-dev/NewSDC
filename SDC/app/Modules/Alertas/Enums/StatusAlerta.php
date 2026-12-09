<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Enums;

/**
 * Ciclo de vida do alerta. A lista e espelhada no CHECK ck_alertas_status.
 *
 * 'parcial' existe porque SMS e DCA sao provedores independentes: um pode
 * aceitar e o outro recusar. Chamar isso de 'disparado' esconderia a falha;
 * chamar de 'falhou' esconderia que parte da populacao ja foi avisada (e um
 * SMS enviado nao se desfaz).
 */
enum StatusAlerta: string
{
    case Rascunho = 'rascunho';
    case Disparando = 'disparando';
    case Disparado = 'disparado';
    case Parcial = 'parcial';
    case Falhou = 'falhou';
    case Cancelado = 'cancelado';

    public function rotulo(): string
    {
        return match ($this) {
            self::Rascunho => 'Rascunho',
            self::Disparando => 'Disparando',
            self::Disparado => 'Disparado',
            self::Parcial => 'Disparo parcial',
            self::Falhou => 'Falhou',
            self::Cancelado => 'Cancelado',
        };
    }

    /** So rascunho e falha total podem (re)disparar: o resto ja chegou a alguem. */
    public function podeDisparar(): bool
    {
        return in_array($this, [self::Rascunho, self::Falhou], true);
    }
}
