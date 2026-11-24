<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\ListaVip;

use App\Models\User;
use App\Modules\Treinamento\Enums\TipoPessoaListaVip;
use App\Modules\Treinamento\Models\Cidadao;
use App\Modules\Treinamento\Models\ListaVip;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Support\AvisoDeCursos;
use App\Modules\Treinamento\Support\ColagemDeCpfs;
use App\Modules\Treinamento\Support\PessoaPorCpf;
use DomainException;

/**
 * Escrita da lista VIP. Pode-se preparar a lista com o curso em qualquer modo:
 * ela so VALE no modo LISTA_VIP (a tela avisa quando o modo e outro).
 */
class ListaVipComandos
{
    private const LOTE = 500;

    /** @return bool true = entrou; false = ja estava */
    public function adicionarConta(Treinamento $curso, TipoPessoaListaVip $tipo, int $id, User $autor): bool
    {
        $pessoa = match ($tipo) {
            TipoPessoaListaVip::SERVIDOR => User::query()->find($id),
            TipoPessoaListaVip::CIDADAO => Cidadao::query()->find($id),
            default => null,
        };
        $cpf = $pessoa === null ? '' : PessoaPorCpf::cpfDe($pessoa);

        if (strlen($cpf) !== 11) {
            throw new DomainException('Pessoa não encontrada.');
        }

        return $this->adicionarCpfs($curso, [$cpf], $autor)['adicionados'] === 1;
    }

    /**
     * insertOrIgnore: a corrida com outro gestor nao vira 500. O insert em lote nao
     * preenche timestamps, entao cada linha leva autor e data (sem created_at a linha
     * colada sairia sem "Adicionado em" e, ordenando por created_at desc, NULL vem primeiro).
     *
     * @param  list<string>  $cpfsValidos  so digitos
     * @return array{adicionados: int, ja_estavam: int}
     */
    public function adicionarCpfs(Treinamento $curso, array $cpfsValidos, ?User $autor): array
    {
        $cpfs = array_values(array_unique($cpfsValidos));
        $agora = now();
        $adicionados = 0;

        foreach (array_chunk($cpfs, self::LOTE) as $lote) {
            $adicionados += ListaVip::query()->insertOrIgnore(array_map(fn (string $cpf) => [
                'treinamento_id' => $curso->id,
                'cpf' => $cpf,
                'adicionado_por' => $autor?->id,
                'created_at' => $agora,
                'updated_at' => $agora,
            ], $lote));
        }

        if ($adicionados > 0) {
            AvisoDeCursos::avisarCursos();
        }

        return ['adicionados' => $adicionados, 'ja_estavam' => count($cpfs) - $adicionados];
    }

    /** @return array{adicionados: int, ja_estavam: int, invalidos: list<string>} */
    public function colarCpfs(Treinamento $curso, string $texto, User $autor): array
    {
        $analise = ColagemDeCpfs::analisar($texto);

        return [...$this->adicionarCpfs($curso, $analise['validos'], $autor), 'invalidos' => $analise['invalidos']];
    }

    /** Entrada de outro curso = 404. */
    public function remover(Treinamento $curso, int $entradaId): void
    {
        ListaVip::query()->where('treinamento_id', $curso->id)->findOrFail($entradaId)->delete();

        AvisoDeCursos::avisarCursos();
    }
}
