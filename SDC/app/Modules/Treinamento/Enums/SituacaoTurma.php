<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

use App\Modules\Treinamento\Models\Turma;
use Carbon\CarbonInterface;

/**
 * Situacao que a turma mostra. E derivada das datas: so o cancelamento e manual
 * (cancelada_em), e a unica coluna que a guarda.
 *
 * PRECEDENCIA (primeira que casar vence):
 *   1. cancelada_em preenchido                     -> Cancelada
 *   2. aulas_fim antes de hoje                     -> Encerrada
 *   3. tem calendario e aulas_inicio ate hoje      -> Em andamento
 *   4. inscricoes abertas (periodo e nao cancelada)-> Inscricoes abertas
 *   5. inscricoes_inicio depois de hoje            -> Agendada
 *   6. caso restante                               -> Inscricoes encerradas
 *
 * Turma sem nenhuma data cai na 4: inscricao aberta desde a publicacao, como o
 * curso sempre foi. A turma de oferta livre nunca entra na 3 (sem calendario).
 */
enum SituacaoTurma: string
{
    case AGENDADA = 'AGENDADA';
    case INSCRICOES_ABERTAS = 'INSCRICOES_ABERTAS';
    case INSCRICOES_ENCERRADAS = 'INSCRICOES_ENCERRADAS';
    case EM_ANDAMENTO = 'EM_ANDAMENTO';
    case ENCERRADA = 'ENCERRADA';
    case CANCELADA = 'CANCELADA';

    public function getLabel(): string
    {
        return match ($this) {
            self::AGENDADA => 'Agendada',
            self::INSCRICOES_ABERTAS => 'Inscrições abertas',
            self::INSCRICOES_ENCERRADAS => 'Inscrições encerradas',
            self::EM_ANDAMENTO => 'Em andamento',
            self::ENCERRADA => 'Encerrada',
            self::CANCELADA => 'Cancelada',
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
            $turma->aulas_fim !== null && $turma->aulas_fim->copy()->startOfDay()->lessThan($dia) => self::ENCERRADA,
            $turma->temCalendario() && $turma->aulas_inicio !== null && $turma->aulas_inicio->copy()->startOfDay()->lessThanOrEqualTo($dia) => self::EM_ANDAMENTO,
            $turma->inscricoesAbertas($hoje) => self::INSCRICOES_ABERTAS,
            $turma->inscricoesNaoAbriram($hoje) => self::AGENDADA,
            default => self::INSCRICOES_ENCERRADAS,
        };
    }
}
