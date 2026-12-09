<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Gestao;

use App\Modules\Treinamento\Support\AgendaRelativa;
use App\Models\User;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Enums\TipoEventoCronograma;
use App\Modules\Treinamento\Models\CursoCronograma;
use App\Modules\Treinamento\Models\CursoEvento;
use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Resources\TurmaResource;
use App\Modules\Treinamento\Services\TurmaService;
use App\Modules\Treinamento\Support\CursoDoMenu;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Lado de LEITURA do fluxo do gestor. So consulta: nenhum metodo aqui escreve.
 *
 * Sem estado entre chamadas - o service e singleton sob Octane e guardar o
 * resultado de um curso vazaria para a proxima requisicao. Quem precisar de
 * memo por requisicao faz como IndicadoresConsulta: um objeto por request.
 *
 * O nome do autor vem de users, que vive no banco sdc: e resolvido em UMA
 * consulta por pagina (pluck por lote), nunca uma por linha.
 */
class GestaoCursoConsulta
{
    public function __construct(private readonly TurmaService $turmas)
    {
    }

    /**
     * Props comuns das telas de gestao do curso: a aba Gestao da area do curso
     * e a pagina avulsa aberta pelo detalhe do curso. $abreArea vai para o menu
     * (CursoDoMenu): a avulsa calcula, a da area ja passou pelo leciona.curso.
     *
     * @return array{curso: array, historico: LengthAwarePaginator, tipoEventoCronogramaOptions: array, turmas: list<array>, turmas_config: array, provas_da_versao: list<array>}
     */
    public function pagina(Treinamento $curso, int $paginaHistorico = 1, bool $abreArea = true): array
    {
        return [
            'curso' => $this->resumo($curso, $abreArea),
            'historico' => $this->historico($curso, 15, max(1, $paginaHistorico)),
            'tipoEventoCronogramaOptions' => TipoEventoCronograma::toSelectArray(),
            'turmas' => TurmaResource::collection($this->turmas->daVersao($curso))->resolve(),
            'turmas_config' => $this->configuracaoDasTurmas($curso),
            'provas_da_versao' => $this->provasDaVersao($curso),
        ];
    }

    /**
     * O que a tela de turmas precisa para decidir o que mostrar: se a versao
     * admite varias turmas, se da para criar (e, se nao, por que) e qual e a
     * turma padrao (a que o calendario abre). A regra de criar e a mesma do
     * TurmaService::criar: o botao nunca promete o que o envio recusa.
     *
     * @return array{admite_varias: bool, pode_criar: bool, motivo_nao_cria: ?string, padrao_id: int}
     */
    private function configuracaoDasTurmas(Treinamento $curso): array
    {
        $motivo = $this->turmas->motivoParaNaoCriar($curso);

        return [
            'admite_varias' => $curso->admiteVariasTurmas(),
            'pode_criar' => $motivo === null,
            'motivo_nao_cria' => $motivo,
            'padrao_id' => (int) $this->turmas->padraoDe($curso)->id,
        ];
    }

    /**
     * Provas da trilha da versao, para ligar uma data de prova ao cronograma.
     *
     * @return list<array{id: int, titulo: string, pasta: string}>
     */
    private function provasDaVersao(Treinamento $curso): array
    {
        return ModuloItem::query()
            ->where('tipo', TipoItem::PROVA->value)
            ->whereHas('modulo', fn ($query) => $query->where('treinamento_id', $curso->id))
            ->with('modulo:id,titulo,ordem')
            ->orderBy('modulo_id')
            ->orderBy('ordem')
            ->get()
            ->map(fn (ModuloItem $item) => [
                'id' => (int) $item->getKey(),
                'titulo' => (string) $item->titulo,
                'pasta' => (string) $item->modulo?->titulo,
            ])
            ->values()
            ->all();
    }

    /**
     * Cartao do curso na tela do gestor.
     *
     * @return array{
     *     id: int,
     *     titulo: string,
     *     tipo: string,
     *     tipo_label: string,
     *     status: string,
     *     status_label: string,
     *     status_exibicao: string,
     *     status_exibicao_label: string,
     *     status_exibicao_variant: string,
     *     situacao: string,
     *     situacao_label: string,
     *     versao: int|null,
     *     cancelavel: bool,
     *     publicado: bool,
     *     publicado_em: string|null,
     *     data_inicio: string|null,
     *     data_fim: string|null,
     *     numero_vagas: int|null,
     *     vagas_ocupadas: int,
     *     vagas_restantes: int|null,
     *     turmas_ativas: int,
     *     total_inscricoes: int,
     *     inscricoes_pendentes: int
     * }
     */
    public function resumo(Treinamento $curso, bool $abreArea = true): array
    {
        $exibicao = $curso->statusDeExibicao();
        $situacao = $curso->situacaoEfetiva();

        $porStatus = Inscricao::query()
            ->porTreinamento((int) $curso->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // Vagas somam as turmas ativas (a coluna numero_vagas e a da turma padrao).
        $vagas = $this->turmas->resumoDaVersao($curso);
        $pendentes = (int) ($porStatus[StatusInscricao::PENDENTE->value] ?? 0);

        return [
            ...CursoDoMenu::de($curso, $abreArea),
            'modalidade' => $curso->modalidade->value,
            // O menu lateral do curso (MenuCurso) le esta marca, igual ao CursoDoMenu.
            'ead' => $curso->isEad(),
            'modalidade_label' => $curso->modalidade->getLabel(),
            'status' => $curso->status->value,
            'status_label' => $curso->status->getLabel(),
            'status_exibicao' => $exibicao->value,
            'status_exibicao_label' => $exibicao->getLabel(),
            'status_exibicao_variant' => $exibicao->getVariant(),
            'situacao' => $situacao->value,
            'situacao_label' => $situacao->getLabel(),
            'publicado_em' => $curso->publicado_em?->toIso8601String(),
            'data_inicio' => $curso->data_inicio?->toDateString(),
            'data_fim' => $curso->data_fim?->toDateString(),
            'numero_vagas' => $curso->numero_vagas === null ? null : (int) $curso->numero_vagas,
            'vagas_ocupadas' => $vagas['ocupadas'],
            'vagas_restantes' => $vagas['restantes'],
            'turmas_ativas' => $vagas['turmas_ativas'],
            'total_inscricoes' => (int) $porStatus->sum(),
            'inscricoes_pendentes' => $pendentes,
        ];
    }

    /**
     * Itens do cronograma que COMECAM dentro da janela, para o calendario.
     *
     * @return list<array{
     *     id: int,
     *     titulo: string,
     *     descricao: string|null,
     *     tipo: string,
     *     tipo_label: string,
     *     inicio: string,
     *     fim: string|null,
     *     local: string|null,
     *     turma_id: int,
     *     modulo_item_id: int|null,
     *     prova_titulo: string|null,
     *     ajustada: bool,
     *     dia_no_conteudo: string|null
     * }>
     */
    public function cronograma(Treinamento $curso, string|\DateTimeInterface $de, string|\DateTimeInterface $ate, ?Turma $turma = null): array
    {
        $inicio = CarbonImmutable::parse($de)->startOfDay();
        $fim = CarbonImmutable::parse($ate)->endOfDay();
        $turma ??= $this->turmas->padraoDe($curso);

        return CursoCronograma::query()
            ->porTreinamento((int) $curso->id)
            ->daTurma($turma)
            ->noIntervalo($inicio, $fim)
            ->with('moduloItem:id,titulo,agenda_dia,agenda_hora,agenda_dia_fim,agenda_hora_fim')
            ->orderBy('inicio')
            ->get()
            ->map(fn (CursoCronograma $item) => [
                'id' => (int) $item->getKey(),
                'titulo' => (string) $item->titulo,
                'descricao' => $item->descricao,
                'tipo' => $item->tipo->value,
                'tipo_label' => $item->tipo->getLabel(),
                'inicio' => $item->inicio->toIso8601String(),
                'fim' => $item->fim?->toIso8601String(),
                'local' => $item->local,
                'turma_id' => (int) ($item->turma_id ?? $turma->id),
                'modulo_item_id' => $item->modulo_item_id,
                'prova_titulo' => $item->moduloItem?->titulo,
                // Data que nasce do dia do item no Conteudo; ajustada = mudada so nesta turma.
                'ajustada' => (bool) $item->ajustada,
                'dia_no_conteudo' => $item->moduloItem !== null ? AgendaRelativa::rotulo($item->moduloItem) : null,
            ])
            ->values()
            ->all();
    }

    /**
     * Historico paginado, do mais recente para o mais antigo.
     *
     * Os itens da pagina sao arrays:
     * array{
     *     id: int,
     *     tipo: string,
     *     tipo_label: string,
     *     variant: string,
     *     descricao: string,
     *     dados: array<string, mixed>,
     *     autor_id: int|null,
     *     autor_nome: string|null,
     *     created_at: string
     * }
     */
    public function historico(Treinamento $curso, int $porPagina = 15, int $pagina = 1): LengthAwarePaginator
    {
        $paginador = CursoEvento::query()
            ->porTreinamento((int) $curso->id)
            ->orderByDesc('id')
            ->paginate($porPagina, ['*'], 'page', $pagina);

        $autores = $this->nomesDosAutores(
            collect($paginador->items())->pluck('autor_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all(),
        );

        $paginador->setCollection(
            $paginador->getCollection()->map(function (CursoEvento $evento) use ($autores) {
                $tipo = $evento->tipoEnum();

                return [
                    'id' => (int) $evento->getKey(),
                    'tipo' => (string) $evento->tipo,
                    'tipo_label' => $tipo?->getLabel() ?? (string) $evento->tipo,
                    'variant' => $tipo?->getVariant() ?? 'info',
                    'descricao' => (string) $evento->descricao,
                    'dados' => is_array($evento->dados) ? $evento->dados : [],
                    'autor_id' => $evento->autor_id === null ? null : (int) $evento->autor_id,
                    'autor_nome' => $evento->autor_id === null ? null : ($autores[(int) $evento->autor_id] ?? null),
                    'created_at' => $evento->created_at?->toIso8601String() ?? '',
                ];
            }),
        );

        return $paginador;
    }

    /**
     * users vive no banco sdc: uma consulta por pagina do historico.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function nomesDosAutores(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }
}
