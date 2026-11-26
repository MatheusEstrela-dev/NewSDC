<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services;

use App\Modules\Treinamento\Models\Pasta;
use App\Modules\Treinamento\Models\Treinamento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Pastas das vitrines: opcoes do formulario, mosaico com contagem e cadastro. */
class PastaService
{
    private const ICONE_PADRAO = 'book-open';

    private const COR_PADRAO = 'indigo';

    private const PASSO_DA_ORDEM = 10;

    private const TAMANHO_DA_CHAVE = 40;

    public function __construct(private readonly CapaDeCategoriaService $capas) {}

    /**
     * `$incluirId` mantem a pasta atual da turma na lista mesmo que ela tenha virado "em breve".
     *
     * @return list<array{id: int, nome: string, descricao: ?string}>
     */
    public function opcoes(?int $incluirId = null): array
    {
        return Pasta::query()
            ->where(fn ($q) => $q->escolhivel()->when($incluirId !== null, fn ($w) => $w->orWhere('id', $incluirId)))
            ->naOrdem()
            ->get(['id', 'nome', 'descricao'])
            ->map(fn (Pasta $p) => self::opcao($p))
            ->all();
    }

    /** @return array{id: int, nome: string, descricao: ?string} */
    public static function opcao(Pasta $pasta): array
    {
        return ['id' => $pasta->id, 'nome' => $pasta->nome, 'descricao' => $pasta->descricao];
    }

    /** Pasta vinda da URL (?categoria=<chave>); invalida ou "em breve" vira null. */
    public function daRequisicao(mixed $chave): ?Pasta
    {
        return is_string($chave) && $chave !== ''
            ? Pasta::query()->escolhivel()->where('chave', $chave)->first()
            : null;
    }

    /** Nome repetido (sem diferenciar acento, caixa e espacos) e recusado. */
    public function criar(string $nome, ?string $descricao = null, ?int $userId = null): Pasta
    {
        $nome = trim($nome);
        $normalizado = CatalogoService::normalizarNome($nome);

        $repetida = Pasta::query()->get(['id', 'nome'])
            ->contains(fn (Pasta $p) => CatalogoService::normalizarNome($p->nome) === $normalizado);

        if ($repetida) {
            throw new \DomainException('Já existe uma pasta com este nome.');
        }

        return Pasta::create([
            'chave' => $this->chaveLivre($nome),
            'nome' => $nome,
            'descricao' => trim((string) $descricao) !== '' ? trim((string) $descricao) : null,
            'icone' => self::ICONE_PADRAO,
            'cor' => self::COR_PADRAO,
            'ordem' => (int) Pasta::query()->escolhivel()->max('ordem') + self::PASSO_DA_ORDEM,
            'em_breve' => false,
            'created_by' => $userId,
        ]);
    }

    /**
     * Total por pasta de uma consulta base, numa consulta agrupada.
     *
     * @return array<int, int> pasta_id => total
     */
    public function totais(Builder $base): array
    {
        return $base->toBase()->cloneWithout(['columns', 'orders', 'limit', 'offset'])
            ->selectRaw('pasta_id, COUNT(*) AS total')
            ->groupBy('pasta_id')
            ->pluck('total', 'pasta_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Poe o total de materiais da Biblioteca na pasta Integracao de Saberes (que nao tem turmas).
     *
     * @param  array<int, int>  $totais  total por pasta_id
     * @return array<int, int>
     */
    public function comBiblioteca(array $totais, int $totalMateriais): array
    {
        $id = Pasta::query()->where('chave', Pasta::INTEGRACAO_SABERES)->value('id');

        if ($id !== null) {
            $totais[(int) $id] = $totalMateriais;
        }

        return $totais;
    }

    /**
     * Total por pasta de turmas ja carregadas.
     *
     * @param  iterable<Treinamento>  $turmas
     * @return array<int, int> pasta_id => total
     */
    public function totaisDe(iterable $turmas): array
    {
        $totais = [];

        foreach ($turmas as $turma) {
            $totais[(int) $turma->pasta_id] = ($totais[(int) $turma->pasta_id] ?? 0) + 1;
        }

        return $totais;
    }

    /**
     * Itens do mosaico de pastas (PastasDeCategoria.vue).
     *
     * @param  array<int, int>  $totais  total por pasta_id
     * @return list<array<string, mixed>>
     */
    public function mosaico(array $totais, ?Pasta $ativa): array
    {
        $pastas = Pasta::query()->naOrdem()->get();
        $capas = $this->capas->todas($pastas);

        return $pastas->map(function (Pasta $p) use ($totais, $ativa, $capas): array {
            $total = (int) ($totais[$p->id] ?? 0);

            return [
                'id' => $p->id,
                'valor' => $p->chave,
                'rotulo' => $p->nome,
                'descricao' => $p->descricao,
                'icone' => $p->icone,
                'cor' => $p->cor,
                'total' => $p->em_breve ? null : $total,
                'total_rotulo' => $p->em_breve ? null : $p->rotuloDoTotal($total),
                'ativa' => $ativa !== null && $p->is($ativa),
                'em_breve' => $p->em_breve,
                'imagem' => $capas[$p->chave]['imagem'],
                'capa_propria' => $capas[$p->chave]['propria'],
            ];
        })->all();
    }

    /**
     * Pastas da lista de Capacitacoes: os campos do mosaico (a troca de capa usa todos, inclusive as
     * "em breve") mais o `url` da pasta que leva a outra pagina (a Biblioteca nao filtra turmas).
     * Os chips mostram so as que nao sao "em breve".
     *
     * @param  array<int, int>  $totais  total por pasta_id
     * @return list<array<string, mixed>>
     */
    public function chips(array $totais, ?Pasta $ativa): array
    {
        return array_map(
            fn (array $p): array => [
                ...$p,
                'url' => $p['valor'] === Pasta::INTEGRACAO_SABERES ? route('treinamentos.biblioteca.index') : null,
            ],
            $this->mosaico($totais, $ativa),
        );
    }

    /** Chave estavel da URL e da capa, derivada do nome ("Gestao de Risco" -> GESTAO_DE_RISCO). */
    private function chaveLivre(string $nome): string
    {
        $base = Str::upper(Str::limit(Str::slug($nome, '_'), self::TAMANHO_DA_CHAVE - 4, ''));
        $base = $base !== '' ? $base : 'PASTA';
        $chave = $base;

        for ($i = 2; Pasta::query()->where('chave', $chave)->exists(); $i++) {
            $chave = "{$base}_{$i}";
        }

        return $chave;
    }
}
