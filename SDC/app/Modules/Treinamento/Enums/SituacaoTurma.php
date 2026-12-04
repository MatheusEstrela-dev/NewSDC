<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

use App\Modules\Treinamento\Models\Turma;
use Carbon\CarbonInterface;

/**
 * Situacao que a turma mostra. E derivada das datas: so o cancelamento
 * (cancelada_em) e a pausa (pausada_em) sao manuais, e sao as colunas que as guardam.
 *
 * PRECEDENCIA (primeira que casar vence):
 *   1. cancelada_em preenchido                     -> Cancelada
 *   2. pausada_em preenchido                       -> Pausada
 *   3. aulas_fim antes de hoje                     -> Encerrada
 *   4. tem calendario e aulas_inicio ate hoje      -> Em andamento
 *   5. inscricoes abertas (periodo, sem cancelamento nem pausa) -> Inscricoes abertas
 *   6. inscricoes_inicio depois de hoje            -> Agendada
 *   7. caso restante                               -> Inscricoes encerradas
 *
 * Turma sem nenhuma data cai na 5: inscricao aberta desde a publicacao, como o
 * curso sempre foi. A turma de oferta livre nunca entra na 4 (sem calendario).
 * A pausa vem logo abaixo do cancelamento: turma pausada nao abre a sala nem na
 * data de inicio, entao "Em andamento" mentiria.
 */
enum SituacaoTurma: string
{
    case AGENDADA = 'AGENDADA';
    case INSCRICOES_ABERTAS = 'INSCRICOES_ABERTAS';
    case INSCRICOES_ENCERRADAS = 'INSCRICOES_ENCERRADAS';
    case EM_ANDAMENTO = 'EM_ANDAMENTO';
    case ENCERRADA = 'ENCERRADA';
    case CANCELADA = 'CANCELADA';
    case PAUSADA = 'PAUSADA';

    public function getLabel(): string
    {
        return match ($this) {
            self::AGENDADA => 'Agendada',
            self::INSCRICOES_ABERTAS => 'Inscrições abertas',
            self::INSCRICOES_ENCERRADAS => 'Inscrições encerradas',
            self::EM_ANDAMENTO => 'Em andamento',
            self::ENCERRADA => 'Encerrada',
            self::CANCELADA => 'Cancelada',
            self::PAUSADA => 'Pausada',
        };
    }

    /** Variante do atomo Badge. */
    public function getVariant(): string
    {
        return match ($this) {
            self::AGENDADA => 'neutral',
            self::INSCRICOES_ABERTAS => 'success',
            self::INSCRICOES_ENCERRADAS => 'warning',
            self::EM_ANDAMENTO => 'info',
            self::ENCERRADA => 'neutral',
            self::CANCELADA => 'danger',
            self::PAUSADA => 'warning',
        };
    }

    public function getBadgeColor(): string
    {
        return match ($this) {
            self::AGENDADA => 'gray',
            self::INSCRICOES_ABERTAS => 'green',
            self::INSCRICOES_ENCERRADAS => 'yellow',
            self::EM_ANDAMENTO => 'blue',
            self::ENCERRADA => 'slate',
            self::CANCELADA => 'red',
            self::PAUSADA => 'orange',
        };
    }

    /**
     * @return list<array{value: string, label: string, color: string}>
     */
    public static function toSelectArray(): array
    {
        return array_map(
            fn (self $situacao) => [
                'value' => $situacao->value,
                'label' => $situacao->getLabel(),
                'color' => $situacao->getBadgeColor(),
            ],
            self::cases(),
        );
    }

    public static function de(Turma $turma, CarbonInterface $hoje): self
    {
        $dia = $hoje->copy()->startOfDay();

        return match (true) {
            $turma->estaCancelada() => self::CANCELADA,
            $turma->estaPausada() => self::PAUSADA,
            $turma->aulas_fim !== null && $turma->aulas_fim->copy()->startOfDay()->lessThan($dia) => self::ENCERRADA,
            $turma->temCalendario() && $turma->aulas_inicio !== null && $turma->aulas_inicio->copy()->startOfDay()->lessThanOrEqualTo($dia) => self::EM_ANDAMENTO,
            $turma->inscricoesAbertas($hoje) => self::INSCRICOES_ABERTAS,
            $turma->inscricoesNaoAbriram($hoje) => self::AGENDADA,
            default => self::INSCRICOES_ENCERRADAS,
        };
    }
}
