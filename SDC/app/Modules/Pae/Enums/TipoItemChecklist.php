<?php

declare(strict_types=1);

namespace App\Modules\Pae\Enums;

/**
 * Forma de preencher um item do checklist GMG 83: pergunta com resposta ou texto
 * livre (so observacao). A conclusao preliminar (CP), que era marcacao, saiu.
 */
enum TipoItemChecklist: string
{
    case Resposta = 'resposta';
    case Texto = 'texto';

    /** Teto geral, para a validacao da requisicao. */
    public const MAIOR_OBSERVACAO = 50000;

    public function aceita(?RespostaChecklist $resposta): bool
    {
        return $resposta === null || match ($this) {
            self::Resposta => true,
            self::Texto => false,
        };
    }

    /** "Observacoes gerais" guarda textos longos, inclusive o relatorio anterior ao checklist. */
    public function limiteDaObservacao(): int
    {
        return $this === self::Texto ? self::MAIOR_OBSERVACAO : 5000;
    }
}
