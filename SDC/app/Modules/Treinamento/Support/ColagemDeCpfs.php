<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Rules\CpfValido;

/**
 * Texto colado (planilha, e-mail) em listas de CPF. Estatico: a tela da lista e a
 * validacao do formulario do curso usam a mesma leitura.
 */
final class ColagemDeCpfs
{
    private const DIGITOS_DO_CPF = 11;

    /**
     * Pedacos separados por espaco, tab, quebra de linha, virgula ou ponto e virgula.
     * Valido: so digitos, sem repetir. Invalido: como foi colado, sem repetir, na ordem
     * (nada some calado; o CPF de 10 digitos, com o zero perdido pelo Excel, volta aqui).
     * O digito verificador barra erro de digitacao; CPF de uma conta existente nao e
     * erro de digitacao (as contas de teste tem digito que nao fecha) e entra.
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

        $digitosDoColado = [];
        foreach (array_keys($invalidos) as $pedaco) {
            $digitos = PessoaPorCpf::somenteDigitos((string) $pedaco);
            if (strlen($digitos) === self::DIGITOS_DO_CPF) {
                $digitosDoColado[(string) $pedaco] = $digitos;
            }
        }

        foreach (PessoaPorCpf::comConta(array_values(array_unique($digitosDoColado))) as $daConta) {
            foreach (array_keys($digitosDoColado, $daConta, true) as $pedaco) {
                unset($invalidos[$pedaco]);
            }
            $validos[$daConta] = true;
        }

        return [
            'validos' => array_map('strval', array_keys($validos)),
            'invalidos' => array_map('strval', array_keys($invalidos)),
        ];
    }
}
