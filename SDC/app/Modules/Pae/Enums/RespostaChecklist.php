<?php

declare(strict_types=1);

namespace App\Modules\Pae\Enums;

/** Resposta do analista a um item do checklist GMG 83. */
enum RespostaChecklist: string
{
    case Sim = 'sim';
    case Nao = 'nao';
    case NaoAplicavel = 'nao_aplicavel';
}
