<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Turma;
use Carbon\CarbonImmutable;

/**
 * Data do item do Conteudo relativa ao inicio das aulas (issue #88, regra 8): o item guarda
 * "Dia N as HH:MM" (Dia 1 = primeiro dia de aula) e cada turma ganha a data a partir do
 * proprio inicio. Turma sem inicio ou item sem dia nao tem data. Estatico e sem estado.
 */
final class AgendaRelativa
{
    /**
     * Data do item nesta turma; null quando o item nao tem dia ou a turma nao tem inicio.
     *
     * @return array{inicio: CarbonImmutable, fim: ?CarbonImmutable}|null
     */
    public static function naTurma(ModuloItem $item, Turma $turma): ?array
    {
        if ($item->agenda_dia === null || $item->agenda_hora === null || $turma->aulas_inicio === null) {
            return null;
        }

        $dia1 = CarbonImmutable::parse($turma->aulas_inicio)->startOfDay();

        return [
            'inicio' => self::momento($dia1, $item->agenda_dia, (string) $item->agenda_hora),
            'fim' => $item->agenda_dia_fim === null || $item->agenda_hora_fim === null
                ? null
                : self::momento($dia1, $item->agenda_dia_fim, (string) $item->agenda_hora_fim),
        ];
    }

    /** "Dia 3, 08:00" ou "Dia 3, 08:00 a Dia 5, 18:00"; null sem dia. */
    public static function rotulo(ModuloItem $item): ?string
    {
        if ($item->agenda_dia === null || $item->agenda_hora === null) {
            return null;
        }

        $inicio = 'Dia '.$item->agenda_dia.', '.self::hora((string) $item->agenda_hora);

        if ($item->agenda_dia_fim === null || $item->agenda_hora_fim === null) {
            return $inicio;
        }

        return $inicio.' a Dia '.$item->agenda_dia_fim.', '.self::hora((string) $item->agenda_hora_fim);
    }

    /** HH:MM (o banco devolve HH:MM:SS). */
    public static function hora(?string $hora): ?string
    {
        return $hora === null || $hora === '' ? null : substr($hora, 0, 5);
    }

    private static function momento(CarbonImmutable $dia1, int $dia, string $hora): CarbonImmutable
    {
        [$h, $m] = array_map('intval', explode(':', $hora) + [1 => 0]);

        return $dia1->addDays($dia - 1)->setTime($h, $m);
    }
}
