<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services;

use App\Models\User;
use App\Modules\Treinamento\DTOs\EstadoTrilha;
use App\Modules\Treinamento\DTOs\SituacaoProva;
use App\Modules\Treinamento\Enums\StatusEntrega;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\Cidadao;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Prova;
use App\Modules\Treinamento\Models\ProjetoEntrega;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Support\BuscaDeInscritos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Visao do professor sobre os alunos do curso EAD. Nunca devolve CPF, e-mail
 * nem telefone (spec 8.6): so nome, origem e andamento.
 */
class AcompanhamentoService
{
    public const ORIGEM_SERVIDOR = 'Servidor';

    public const ORIGEM_CIDADAO = 'Cidadão';

    private const POR_PAGINA = 15;

    public function __construct(
        private readonly TrilhaService $trilha,
        private readonly SituacaoProvaService $situacoesDeProva,
    ) {}

    /**
     * Alunos aprovados com o andamento, paginados. Buscar e por nome (CPF e e-mail
     * nunca aparecem nesta visao); "so travados" depende da trilha calculada de
     * cada um, entao esse filtro pagina em memoria.
     *
     * @return LengthAwarePaginator<int, array{inscricao_id: int, nome: string, origem: string, percentual: float, onde_esta: string, travado: bool, notas: list<array<string, mixed>>}>
     */
    public function alunos(Treinamento $treinamento, bool $soTravados = false, ?string $busca = null, int $pagina = 1): LengthAwarePaginator
    {
        $pagina = max(1, $pagina);
        $consulta = Inscricao::query()
            ->porTreinamento($treinamento->id)
            ->where('status', StatusInscricao::APROVADA->value)
            ->orderBy('id');
        BuscaDeInscritos::aplicar($consulta, $treinamento->id, $busca, soNome: true);

        if ($soTravados) {
            $travados = $this->linhasDosAlunos($treinamento, $consulta->get())
                ->filter(fn (array $aluno) => $aluno['travado'])
                ->values();

            return new LengthAwarePaginator(
                $travados->forPage($pagina, self::POR_PAGINA)->values(),
                $travados->count(),
                self::POR_PAGINA,
                $pagina,
            );
        }

        $inscricoes = $consulta->paginate(self::POR_PAGINA, ['*'], 'page', $pagina);

        return $inscricoes->setCollection($this->linhasDosAlunos($treinamento, $inscricoes->getCollection()));
    }

    /**
     * Uma linha por aluno, na ordem das inscricoes recebidas.
     *
     * @param  Collection<int, Inscricao>  $inscricoes
     * @return Collection<int, array<string, mixed>>
     */
    private function linhasDosAlunos(Treinamento $treinamento, Collection $inscricoes): Collection
    {
        if ($inscricoes->isEmpty()) {
            return collect();
        }

        $nomes = $this->nomesDosInscritos($inscricoes);
        $provas = $this->situacoesDeProva->porInscricoes($treinamento->id, $inscricoes->modelKeys());
        $titulos = $this->titulosDasProvas($provas);

        $estados = $this->trilha->estadosEmLote($treinamento, $inscricoes, $provas);

        return $inscricoes
            ->map(function (Inscricao $inscricao) use ($nomes, $provas, $titulos, $estados) {
                $situacoes = $provas[$inscricao->id] ?? [];
                $estado = $estados[$inscricao->id];

                return [
                    'inscricao_id' => $inscricao->id,
                    'nome' => $nomes[$this->chave($inscricao)] ?? '-',
                    'origem' => $inscricao->inscrito_type === User::class ? self::ORIGEM_SERVIDOR : self::ORIGEM_CIDADAO,
                    'percentual' => $estado->percentual,
                    'onde_esta' => $this->ondeEsta($estado),
                    'travado' => $this->estaTravado($estado) || $this->travadoNaProva($situacoes),
                    'notas' => $this->notas($situacoes, $titulos),
                ];
            })
            ->values();
    }

    /**
     * Entregas ENVIADA, as mais antigas primeiro.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function pendentes(Treinamento $treinamento): Collection
    {
        $entregas = $this->consultaPendentes($treinamento)
            ->orderBy('projeto_entregas.id')
            ->get([
                'projeto_entregas.id',
                'projeto_entregas.arquivo_nome',
                'projeto_entregas.comentario',
                'projeto_entregas.created_at',
                'i.id as inscricao_id',
                'i.inscrito_type',
                'i.inscrito_id',
                'mi.titulo as item',
                'm.titulo as pasta',
            ]);

        $nomes = $this->nomesDosInscritos($entregas);

        return $entregas->map(fn ($e) => [
            'id' => (int) $e->id,
            'aluno' => $nomes[$this->chave($e)] ?? '-',
            'origem' => $e->inscrito_type === User::class ? self::ORIGEM_SERVIDOR : self::ORIGEM_CIDADAO,
            'pasta' => $e->pasta,
            'item' => $e->item,
            'arquivo_nome' => $e->arquivo_nome,
            'comentario' => $e->comentario,
            'enviada_em' => $e->created_at,
        ])->values();
    }

    /**
     * Entrega do curso informado; de outro curso e 404 (nao revela a existencia).
     */
    public function entregaDoCurso(Treinamento $treinamento, int $entregaId): ProjetoEntrega
    {
        return $this->entregasDoCurso($treinamento)->whereKey($entregaId)->firstOrFail();
    }

    public function contarPendentes(Treinamento $treinamento): int
    {
        return $this->consultaPendentes($treinamento)->count();
    }

    private function entregasDoCurso(Treinamento $treinamento): Builder
    {
        return ProjetoEntrega::query()->whereIn(
            'projeto_entregas.inscricao_id',
            Inscricao::query()->porTreinamento($treinamento->id)->select('id'),
        );
    }

    /**
     * Entregas ENVIADA de itens e pastas ativos, ja unidas a inscricao, ao item
     * e a pasta (aliases i, mi, m).
     */
    private function consultaPendentes(Treinamento $treinamento): Builder
    {
        return $this->entregasDoCurso($treinamento)
            ->where('projeto_entregas.status', StatusEntrega::ENVIADA->value)
            ->join('treinamento.inscricoes as i', 'i.id', '=', 'projeto_entregas.inscricao_id')
            ->join('treinamento.modulo_itens as mi', 'mi.id', '=', 'projeto_entregas.modulo_item_id')
            ->join('treinamento.modulos as m', 'm.id', '=', 'mi.modulo_id')
            ->whereNull('mi.deleted_at')
            ->whereNull('m.deleted_at');
    }

    /**
     * @param  array<int, SituacaoProva>  $situacoes
     */
    private function travadoNaProva(array $situacoes): bool
    {
        foreach ($situacoes as $situacao) {
            if ($situacao->travada()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Uma linha por prova do curso, so com o que o professor precisa ver.
     *
     * @param  array<int, SituacaoProva>  $situacoes
     * @param  array<int, string>  $titulos  por modulo_item_id
     * @return list<array<string, mixed>>
     */
    private function notas(array $situacoes, array $titulos): array
    {
        $linhas = [];
        foreach ($situacoes as $itemId => $s) {
            $linhas[] = [
                'prova_id' => $s->provaId,
                'item_id' => $itemId,
                'titulo' => $titulos[$itemId] ?? '-',
                'escala_nota' => Prova::ESCALA_NOTA,
                'nota_final' => $s->notaFinal,
                'aprovada' => $s->aprovada,
                'tentativas_enviadas' => $s->tentativasEnviadas,
                'tentativas_permitidas' => $s->tentativasPermitidas,
                'travada' => $s->travada(),
            ];
        }

        return $linhas;
    }

    /**
     * @param  array<int, array<int, SituacaoProva>>  $provas
     * @return array<int, string> titulo por modulo_item_id
     */
    private function titulosDasProvas(array $provas): array
    {
        $itemIds = $provas === [] ? [] : array_keys(reset($provas));

        return $itemIds === [] ? [] : ModuloItem::query()->whereIn('id', $itemIds)->pluck('titulo', 'id')->all();
    }

    private function estaTravado(EstadoTrilha $estado): bool
    {
        foreach ($estado->pastas as $pasta) {
            foreach ($pasta->itens as $item) {
                if ($item->liberado && $item->item->tipo === TipoItem::PROJETO && $item->entrega === StatusEntrega::ENVIADA) {
                    return true;
                }
            }
        }

        return false;
    }

    private function ondeEsta(EstadoTrilha $estado): string
    {
        if ($estado->proximoItemId === null) {
            // Nada liberado e a trilha incompleta: a turma ainda nao comecou ou a prova espera a data.
            return $estado->concluidos < $estado->total ? 'Aguardando liberação' : 'Concluiu todos os itens';
        }

        foreach ($estado->pastas as $pasta) {
            foreach ($pasta->itens as $item) {
                if ($item->item->id === $estado->proximoItemId) {
                    return $pasta->modulo->titulo.' - '.$item->item->titulo;
                }
            }
        }

        return 'Concluiu todos os itens';
    }

    /**
     * Nomes por (tipo, id): servidores em UMA consulta no banco `sdc` e
     * cidadaos em UMA no banco do Treinamento, sem join entre bancos.
     *
     * @param  Collection<int, object>  $linhas  com inscrito_type e inscrito_id
     * @return array<string, string>
     */
    private function nomesDosInscritos(Collection $linhas): array
    {
        $nomes = [];

        $ids = fn (string $tipo) => $linhas->where('inscrito_type', $tipo)->pluck('inscrito_id')->unique()->all();

        if (($idsUser = $ids(User::class)) !== []) {
            foreach (User::query()->whereIn('id', $idsUser)->pluck('name', 'id') as $id => $nome) {
                $nomes[User::class.':'.$id] = (string) $nome;
            }
        }
        if (($idsCidadao = $ids(Cidadao::class)) !== []) {
            foreach (Cidadao::query()->whereIn('id', $idsCidadao)->pluck('name', 'id') as $id => $nome) {
                $nomes[Cidadao::class.':'.$id] = (string) $nome;
            }
        }

        return $nomes;
    }

    private function chave(object $linha): string
    {
        return $linha->inscrito_type.':'.$linha->inscrito_id;
    }
}
