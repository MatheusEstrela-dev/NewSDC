<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Rules\CpfValido;

/**
 * Texto colado (planilha, e-mail) em listas de CPF. Puro e estatico: a tela da
 * lista e a validacao do formulario do curso usam a mesma leitura.
 */
final class ColagemDeCpfs
{
    /**
     * Pedacos separados por espaco, tab, quebra de linha, virgula ou ponto e virgula.
     * Valido: so digitos, sem repetir. Invalido: como foi colado, sem repetir, na ordem
     * (nada some calado; o CPF de 10 digitos, com o zero perdido pelo Excel, volta aqui).
     *
     * @return array{validos: list<string>, invalidos: list<string>}
     */
    public static function analisar(string $texto): array
    {
        $validos = [];
        $invalidos = [];

        foreach (preg_split('/[\s,;]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $pedaco) {
            if (CpfValido::valido($pedaco)) {
                $validos[PessoaPorCpf::somenteDigitos($pedaco)] = true;
            } else {
                $invalidos[$pedaco] = true;
            }
        }

        return [
            'validos' => array_map('strval', array_keys($validos)),
            'invalidos' => array_map('strval', array_keys($invalidos)),
        ];
    }
}
