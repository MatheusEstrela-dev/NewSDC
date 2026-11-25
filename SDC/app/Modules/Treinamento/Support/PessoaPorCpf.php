<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Models\User;
use App\Modules\Treinamento\Models\Cidadao;
use Illuminate\Database\Eloquent\Model;

/**
 * Helpers de CPF compartilhados: normalizacao, mascara e identidades (servidor e
 * cidadao) de um mesmo CPF. Estaticos e sem estado.
 */
final class PessoaPorCpf
{
    public static function somenteDigitos(string $valor): string
    {
        return preg_replace('/\D/', '', $valor) ?? '';
    }

    /** @param  Model|string  $pessoa  User, Cidadao ou CPF (com ou sem mascara) */
    public static function cpfDe(Model|string $pessoa): string
    {
        return self::somenteDigitos(is_string($pessoa) ? $pessoa : (string) ($pessoa->cpf ?? ''));
    }

    /**
     * Dos CPFs dados (so digitos), os que sao de alguma conta: servidor ou cidadao
     * nao excluido, em duas consultas, sem JOIN entre bancos.
     *
     * @param  list<string>  $cpfs
     * @return list<string>
     */
    public static function comConta(array $cpfs): array
    {
        if ($cpfs === []) {
            return [];
        }

        $daConta = [
            ...User::query()->whereIn('cpf', $cpfs)->pluck('cpf')->all(),
            ...Cidadao::query()->whereIn('cpf', $cpfs)->pluck('cpf')->all(),
        ];

        return array_values(array_intersect($cpfs, array_map('strval', $daConta)));
    }

    /**
     * Todas as identidades do CPF: servidor (banco sdc) e cidadao (treinamento),
     * em duas consultas, sem JOIN entre bancos. O cidadao excluido conta.
     *
     * @return array<class-string, list<int>>
     */
    public static function identidades(string $cpf): array
    {
        return [
            User::class => User::query()->where('cpf', $cpf)->pluck('id')->map(fn ($id) => (int) $id)->all(),
            Cidadao::class => Cidadao::withTrashed()->where('cpf', $cpf)->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ];
    }

    /** 12345678909 -> ***.456.789-** ; sem 11 digitos devolve vazio. */
    public static function mascarar(string $cpf): string
    {
        $d = self::somenteDigitos($cpf);

        return strlen($d) === 11 ? '***.'.substr($d, 3, 3).'.'.substr($d, 6, 3).'-**' : '';
    }
}
