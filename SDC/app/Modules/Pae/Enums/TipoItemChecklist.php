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

    /** Teto geral, para a validacao da requisicao. */
    public const MAIOR_OBSERVACAO = 50000;

    public function aceita(?RespostaChecklist $resposta): bool
    {
        return $resposta === null || match ($this) {
            self::Resposta => true,
            self::Marcacao => $resposta === RespostaChecklist::Sim,
            self::Texto => false,
        };
    }

    /** "Observacoes gerais" guarda textos longos, inclusive o relatorio anterior ao checklist. */
    public function limiteDaObservacao(): int
    {
        return $this === self::Texto ? self::MAIOR_OBSERVACAO : 5000;
    }
}
