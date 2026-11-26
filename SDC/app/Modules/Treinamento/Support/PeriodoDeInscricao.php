<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Treinamento\Models\Turma;
use DomainException;

/**
 * Periodo de inscricao da TURMA: de inscricoes_inicio ate o fim das inscricoes
 * (inscricoes_fim, ou o fim das aulas quando a turma nao definiu o prazo).
 *
 * Turma sem inscricoes_inicio e aberta desde a publicacao: e a inscricao
 * antecipada que o modulo sempre permitiu (TreinamentoService::publicar abre a
 * inscricao de um curso PLANEJADO antes de ele comecar), e a turma padrao nasce
 * assim. So o gestor, ao definir inscricoes_inicio numa turma, adia a abertura.
 */
final class PeriodoDeInscricao
{
    public static function exigirAberto(Turma $turma): void
    {
        if ($turma->estaCancelada()) {
            throw new DomainException('Esta turma foi cancelada.');
        }

        if ($turma->inscricoesNaoAbriram()) {
            throw new DomainException('As inscrições abrem em '.$turma->inscricoes_inicio->format('d/m/Y').'.');
        }

        if ($turma->inscricoesEncerradas()) {
            throw new DomainException('As inscrições encerraram em '.$turma->fimDasInscricoes()->format('d/m/Y').'.');
        }
    }
}
