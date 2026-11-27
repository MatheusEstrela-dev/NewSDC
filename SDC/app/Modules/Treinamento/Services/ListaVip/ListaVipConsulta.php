<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\ListaVip;

use App\Models\Municipio;
use App\Models\User;
use App\Modules\Decretacoes\Services\RedecService;
use App\Modules\Shared\Support\PadraoBusca;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Enums\TipoPessoaListaVip;
use App\Modules\Treinamento\Models\Cidadao;
use App\Modules\Treinamento\Models\ListaVip;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Support\PessoaPorCpf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/** Leitura da lista VIP do curso: resumo, pagina e busca de pessoas (sem JOIN entre bancos). */
class ListaVipConsulta
{
    public const POR_PAGINA = 20;

    private const LIMITE_BUSCA = 10;

    private const MINIMO_BUSCA = 3;

    /** @return array{modo: string, modo_label: string, total: int, redecs: list<array{id: int, label: ?string}>, compdecs: list<array{id: int, label: ?string}>} */
    public function resumo(Treinamento $curso): array
    {
        $modo = $curso->modo_acesso ?? ModoAcesso::ABERTO;

        return [
            'modo' => $modo->value,
            'modo_label' => $modo->getLabel(),
            'total' => $curso->listaVip()->count(),
            'redecs' => $curso->redecsDeAcesso()->orderBy('redec_id')->pluck('redec_id')
                ->map(fn ($id) => ['id' => (int) $id, 'label' => RedecService::labelFor((int) $id)])
                ->all(),
            'compdecs' => $this->compdecs($curso),
        ];
    }

    /** @return list<array{id: int, label: ?string}> municipios do modo COMPDECS, com o nome */
    private function compdecs(Treinamento $curso): array
    {
        $ids = $curso->compdecsDeAcesso()->pluck('municipio_id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return [];
        }

        $nomes = Municipio::catalogo()->whereIn('id', $ids)->pluck('nome', 'id');

        return collect($ids)
            ->map(fn (int $id) => ['id' => $id, 'label' => $nomes[$id] ?? null])
            ->sortBy(fn (array $m) => (string) $m['label'])
            ->values()
            ->all();
    }

    /** Numero fixo de consultas por pagina: pessoa, inscricao e autor entram por eager load. */
    public function pagina(Treinamento $curso, int $pagina = 1): LengthAwarePaginator
    {
        $doCurso = fn ($consulta) => $consulta
            ->where('treinamento_id', $curso->id)
            ->whereIn('status', StatusInscricao::valoresAtivos());

        return ListaVip::query()
            ->where('treinamento_id', $curso->id)
            ->with([
                'servidor.inscricoesTreinamento' => $doCurso,
                'cidadao.inscricoes' => $doCurso,
                'adicionadoPor',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::POR_PAGINA, ['*'], 'page', max(1, $pagina));
    }

    /**
     * Servidores e cidadaos por nome (contem) ou por CPF (prefixo, aceita mascara).
     *
     * @return list<array{tipo: string, tipo_label: string, id: int, nome: string, cpf_mascarado: string, na_lista: bool}>
     */
    public function buscarPessoas(Treinamento $curso, string $termo): array
    {
        $termo = trim($termo);
        if (mb_strlen($termo) < self::MINIMO_BUSCA) {
            return [];
        }

        $porCpf = preg_match('/^[\d.\-\s]+$/', $termo) === 1;
        $digitos = PessoaPorCpf::somenteDigitos($termo);
        if ($porCpf && $digitos === '') {
            return [];
        }

        $filtrar = fn (Builder $consulta): Builder => $porCpf
            ? $consulta->where('cpf', 'like', $digitos.'%')
            : $consulta->where('name', 'ilike', (string) PadraoBusca::contem($termo));

        $achadas = [];
        foreach ([
            [TipoPessoaListaVip::SERVIDOR, User::query()],
            [TipoPessoaListaVip::CIDADAO, Cidadao::query()],
        ] as [$tipo, $consulta]) {
            $filtrar($consulta)->whereRaw('length(cpf) = 11')->orderBy('name')->limit(self::LIMITE_BUSCA)
                ->get(['id', 'name', 'cpf'])
                ->each(function ($pessoa) use (&$achadas, $tipo) {
                    $achadas[] = [$tipo, $pessoa];
                });
        }

        $naLista = $this->cpfsNaLista($curso, array_map(fn (array $a) => PessoaPorCpf::cpfDe($a[1]), $achadas));

        return array_map(fn (array $a) => [
            'tipo' => $a[0]->value,
            'tipo_label' => $a[0]->getLabel(),
            'id' => (int) $a[1]->id,
            'nome' => (string) $a[1]->name,
            'cpf_mascarado' => PessoaPorCpf::mascarar((string) $a[1]->cpf),
            'na_lista' => isset($naLista[PessoaPorCpf::cpfDe($a[1])]),
        ], $achadas);
    }

    /**
     * @param  list<string>  $cpfs
     * @return array<string, true>
     */
    private function cpfsNaLista(Treinamento $curso, array $cpfs): array
    {
        if ($cpfs === []) {
            return [];
        }

        return $curso->listaVip()->whereIn('cpf', $cpfs)->pluck('cpf')
            ->mapWithKeys(fn ($cpf) => [(string) $cpf => true])
            ->all();
    }
}
