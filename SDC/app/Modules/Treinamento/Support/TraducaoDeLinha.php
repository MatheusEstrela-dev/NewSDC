<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use Illuminate\Database\Connection;

/**
 * Adapta o formato de uma tabela da origem ao do destino durante a copia, quando
 * os dois bancos nao estao na mesma versao do schema. A copia chama `preparar`
 * uma vez por execucao, antes de ler ou comparar linhas.
 */
interface TraducaoDeLinha
{
    /** Decide, pelo schema da origem, se ha o que traduzir; false = copia direta. */
    public function preparar(Connection $origem, Connection $destino): bool;

    /**
     * @param  array<string, mixed>  $linha  linha como esta na origem
     * @return array<string, mixed> linha no formato do destino
     */
    public function traduzir(array $linha): array;

    /**
     * @param  list<string>  $colunasDaOrigem
     * @return list<string> colunas que a linha traduzida tem
     */
    public function colunasDoDestino(array $colunasDaOrigem): array;

    /** @return list<string> colunas gravadas so na insercao (o destino e quem manda depois) */
    public function soNaInsercao(): array;

    /**
     * Colunas comparaveis, na mesma ordem nos dois lados: o hash e posicional.
     *
     * @param  list<string>  $colunasDaOrigem
     * @return array{origem: list<string>, destino: list<string>}
     */
    public function colunasDeConferencia(array $colunasDaOrigem): array;
}
