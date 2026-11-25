<?php

declare(strict_types=1);

namespace App\Modules\Pae\Enums;

/**
 * Forma de preencher um item do checklist GMG 83: pergunta com resposta,
 * marcacao (opcao da conclusao preliminar) ou texto livre (so observacao).
 */
enum TipoItemChecklist: string
{
    case Resposta = 'resposta';
    case Marcacao = 'marcacao';
    case Texto = 'texto';

    public function aceita(?RespostaChecklist $resposta): bool
    {
        return $resposta === null || match ($this) {
            self::Resposta => true,
            self::Marcacao => $resposta === RespostaChecklist::Sim,
            self::Texto => false,
        };
    }
}
