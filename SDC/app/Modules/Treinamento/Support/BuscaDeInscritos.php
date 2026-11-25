<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Models\User;
use App\Modules\Shared\Support\PadraoBusca;
use App\Modules\Treinamento\Models\Cidadao;
use App\Modules\Treinamento\Models\Inscricao;
use Illuminate\Database\Eloquent\Builder;

/**
 * Busca de inscritos por termo, sem JOIN entre bancos: acha as pessoas do curso
 * em cada cadastro (servidor e cidadao) e restringe as inscricoes pelo vinculo.
 *
 * Quem so acompanha o andamento (professor) busca por nome: CPF e e-mail nunca
 * entram, para a tela nao revelar dado que a propria lista nao mostra.
 */
final class BuscaDeInscritos
{
    /** Abaixo disto o termo e ignorado: a lista inteira continua na tela. */
    public const MINIMO = 2;

    public static function aplicar(Builder $inscricoes, int $treinamentoId, ?string $termo, bool $soNome = false): void
    {
        $termo = trim((string) $termo);
        if (mb_strlen($termo) < self::MINIMO) {
            return;
        }

        $porTipo = [];
        foreach ([User::class => User::query(), Cidadao::class => Cidadao::query()] as $tipo => $pessoas) {
            $ids = Inscricao::query()->porTreinamento($treinamentoId)->where('inscrito_type', $tipo)->distinct()->pluck('inscrito_id');
            $porTipo[$tipo] = $ids->isEmpty() ? [] : self::comTermo($pessoas->whereIn('id', $ids), $termo, $soNome)->pluck('id')->all();
        }

        $inscricoes->where(function (Builder $grupo) use ($porTipo) {
            foreach ($porTipo as $tipo => $ids) {
                $grupo->orWhere(fn (Builder $q) => $q->where('inscrito_type', $tipo)->whereIn('inscrito_id', $ids));
            }
        });
    }

    private static function comTermo(Builder $pessoas, string $termo, bool $soNome): Builder
    {
        $padrao = (string) PadraoBusca::contem($termo);

        if ($soNome) {
            return $pessoas->where('name', 'ilike', $padrao);
        }

        $digitos = PessoaPorCpf::somenteDigitos($termo);
        if ($digitos !== '' && preg_match('/^[\d.\-\s]+$/', $termo) === 1) {
            return $pessoas->where('cpf', 'like', $digitos.'%');
        }

        return $pessoas->where(fn (Builder $q) => $q->where('name', 'ilike', $padrao)->orWhere('email', 'ilike', $padrao));
    }
}
