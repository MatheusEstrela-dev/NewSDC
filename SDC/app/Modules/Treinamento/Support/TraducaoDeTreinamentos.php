<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Models\Pasta;
use Illuminate\Database\Connection;

/**
 * treinamento.treinamentos do banco anterior ao desmembramento (2026-11-25) para o
 * atual: `tipo` (modalidade) vira `modalidade`; `categoria` CURSO vira o tipo CURSO e
 * EVENTO vira o tipo que o titulo indica (mesma regra da migration; sem indicacao,
 * seminario); `pasta_id` recebe a pasta padrao. Origem ja com `modalidade` copia direto.
 *
 * `tipo` e `pasta_id` so entram na insercao: o gestor muda os dois no destino e
 * repetir a copia (ou o delta) nao pode desfazer. A conferencia compara as colunas
 * comuns mais a modalidade, e deixa os dois de fora pelo mesmo motivo; a regra de
 * tipo e pasta fica coberta pelo teste da traducao, nao pelo hash.
 */
final class TraducaoDeTreinamentos implements TraducaoDeLinha
{
    private const CHAVES_DE_PASTA = [Pasta::LIVRE, Pasta::TUTORIA, Pasta::PRESENCIAL, Pasta::EVENTO];

    private const ANTIGAS = ['categoria'];

    private const NOVAS = ['modalidade', 'tipo', 'pasta_id'];

    private bool $ativa = false;

    /** @var array<string, int> chave => id */
    private array $pastas = [];

    public function preparar(Connection $origem, Connection $destino): bool
    {
        $this->ativa = ! in_array('modalidade', $this->colunasDe($origem), true);
        $this->pastas = [];

        if ($this->ativa) {
            $this->pastas = $destino->table('treinamento.pastas')
                ->whereIn('chave', self::CHAVES_DE_PASTA)
                ->pluck('id', 'chave')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (count($this->pastas) !== count(self::CHAVES_DE_PASTA)) {
                throw new \RuntimeException('Destino sem as pastas padrao: rode antes as migrations de database/migrations/treinamento.');
            }
        }

        return $this->ativa;
    }

    public function traduzir(array $linha): array
    {
        if (! $this->ativa) {
            return $linha;
        }

        $tipo = ($linha['categoria'] ?? null) === 'EVENTO'
            ? self::tipoDoEvento((string) ($linha['titulo'] ?? ''))
            : TipoTreinamento::CURSO;
        $modalidade = $linha['tipo'] ?? null;
        $chave = ClassificacaoDeOferta::chavePadrao($tipo, ModalidadeTreinamento::tryFrom((string) $modalidade), (bool) ($linha['com_tutoria'] ?? false));

        unset($linha['categoria']);

        return ['modalidade' => $modalidade, 'tipo' => $tipo->value, 'pasta_id' => $this->pastas[$chave]] + $linha;
    }

    public function colunasDoDestino(array $colunasDaOrigem): array
    {
        if (! $this->ativa) {
            return $colunasDaOrigem;
        }

        $comuns = array_diff($colunasDaOrigem, self::ANTIGAS, ['tipo']);

        return $this->ordenadas([...$comuns, ...self::NOVAS]);
    }

    public function soNaInsercao(): array
    {
        return $this->ativa ? ['tipo', 'pasta_id'] : [];
    }

    public function colunasDeConferencia(array $colunasDaOrigem): array
    {
        if (! $this->ativa) {
            return ['origem' => $colunasDaOrigem, 'destino' => $colunasDaOrigem];
        }

        $comuns = $this->ordenadas(array_diff($colunasDaOrigem, self::ANTIGAS, ['tipo']));

        return ['origem' => [...$comuns, 'tipo'], 'destino' => [...$comuns, 'modalidade']];
    }

    /** Mesma regra da migration renomearTipoEModalidade. */
    public static function tipoDoEvento(string $titulo): TipoTreinamento
    {
        return match (true) {
            stripos($titulo, 'simulado') !== false => TipoTreinamento::SIMULADO,
            stripos($titulo, 'webin') !== false => TipoTreinamento::WEBINARIO,
            stripos($titulo, 'workshop') !== false => TipoTreinamento::WORKSHOP,
            default => TipoTreinamento::SEMINARIO,
        };
    }

    /** @return list<string> */
    private function colunasDe(Connection $conexao): array
    {
        return array_map(
            static fn (object $c): string => $c->column_name,
            $conexao->select(
                "SELECT column_name FROM information_schema.columns WHERE table_schema = 'treinamento' AND table_name = 'treinamentos'",
            ),
        );
    }

    /**
     * @param  array<int, string>  $colunas
     * @return list<string>
     */
    private function ordenadas(array $colunas): array
    {
        $colunas = array_values($colunas);
        sort($colunas);

        return $colunas;
    }
}
