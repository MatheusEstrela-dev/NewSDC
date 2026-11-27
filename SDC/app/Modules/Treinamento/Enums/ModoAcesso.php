<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

/**
 * Modo de acesso da turma, exclusivo (um por vez).
 *
 * ABERTO     regra de publico de sempre.
 * REDECS     so as REDECs escolhidas (treinamento_redecs), respeitando o publico.
 * COMPDECS   so as COMPDECs (municipios) escolhidas (treinamento_compdecs), respeitando o publico.
 * LISTA_VIP  privativo: so os CPFs da lista; o publico deixa de importar.
 */
enum ModoAcesso: string
{
    case ABERTO = 'ABERTO';
    case REDECS = 'REDECS';
    case COMPDECS = 'COMPDECS';
    case LISTA_VIP = 'LISTA_VIP';

    public function getLabel(): string
    {
        return match ($this) {
            self::ABERTO => 'Aberto ao público do curso',
            self::REDECS => 'Só algumas REDECs',
            self::COMPDECS => 'Só algumas COMPDECs',
            self::LISTA_VIP => 'Privativo (lista VIP)',
        };
    }

    public static function toSelectArray(): array
    {
        return array_map(
            fn (self $modo) => [
                'value' => $modo->value,
                'label' => $modo->getLabel(),
            ],
            self::cases()
        );
    }
}
