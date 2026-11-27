<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Aluno;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Treinamento\DTOs\EstadoTrilha;
use App\Modules\Treinamento\Enums\NotaAvaliacaoCurso;
use App\Modules\Treinamento\Enums\NotaRelevanciaCurso;
use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Enums\SituacaoAvaliacaoCurso;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Models\Certificado;
use App\Modules\Treinamento\Models\Cidadao;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Pasta;
use App\Modules\Treinamento\Models\ProgressoItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\TreinamentoProfessor;
use App\Modules\Treinamento\Resources\CertificadoDoAlunoResource;
use App\Modules\Treinamento\Resources\TurmaResource;
use App\Modules\Treinamento\Services\BibliotecaService;
use App\Modules\Treinamento\Services\ConclusaoService;
use App\Modules\Treinamento\Services\CredencialQrService;
use App\Modules\Treinamento\Services\InscricaoService;
use App\Modules\Treinamento\Services\PastaService;
use App\Modules\Treinamento\Services\TrilhaService;
use App\Modules\Treinamento\Support\NovasVersoesDoAluno;
use App\Modules\Treinamento\Support\VersoesDoCurso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class MeusCursosController extends Controller
{
    public function __construct(
        private readonly TrilhaService $trilha,
        private readonly InscricaoService $inscricaoService,
        private readonly CredencialQrService $credenciais,
        private readonly ConclusaoService $conclusao,
        private readonly PastaService $pastasDeCurso,
        private readonly BibliotecaService $biblioteca,
    ) {}

    public function __invoke(Request $request): Response
    {
        $usuario = $request->user();
        $userId = (int) $usuario->getKey();

        $inscricoes = $this->doServidor($userId)
            ->with(['treinamento', 'avaliacao'])
            ->whereHas('treinamento')
            ->orderByDesc('data_inscricao')
            ->get();

        // Na raiz so as pastas (contagens); dentro de uma pasta so os cursos dela.
        $pasta = $this->pastasDeCurso->daRequisicao($request->query('categoria'));
        $disponiveis = $this->disponiveis($usuario, $inscricoes);
        $daPasta = fn (Treinamento $t) => $pasta !== null && $t->pasta_id === $pasta->id;

        return Inertia::render('Treinamento/Aluno/MeusCursos', [
            'continuar' => $pasta === null ? $this->continuar($inscricoes, $usuario) : [],
            'meus_cursos' => $this->cursos($inscricoes->filter(fn (Inscricao $i) => $daPasta($i->treinamento))->values(), $usuario),
            'avaliacoes_pendentes' => $this->avaliacoesPendentes($userId),
            'notas_avaliacao' => NotaAvaliacaoCurso::toSelectArray(),
            'notas_relevancia' => NotaRelevanciaCurso::toSelectArray(),
            'certificados' => CertificadoDoAlunoResource::collection($this->certificados($userId))->resolve(),
            'credencial' => $request->user() instanceof User ? $this->credenciais->paraServidor($request->user()) : null,
            'sexo_padrao' => $this->inscricaoService->sexoDaUltimaInscricao($request->user())?->value,
            'data_nascimento_padrao' => $this->inscricaoService->dataNascimentoDaUltimaInscricao($request->user()),
            'disponiveis' => $disponiveis
                ->filter($daPasta)
                ->map(fn (Treinamento $t) => $this->disponivel($t))
                ->values()
                ->all(),
            'categorias' => $this->pastas($inscricoes, $disponiveis, $pasta, $usuario),
        ]);
    }

    /**
     * Faixa "Continuar de onde parou" (so na raiz): ate 3 cursos EAD com inscricao
     * aprovada e nao concluida em que a sala esta acessivel, do ultimo
     * progresso (ou da inscricao, se ainda nao comecou) para o mais antigo.
     *
     * @param  Collection<int, Inscricao>  $inscricoes
     * @return list<array<string, mixed>>
     */
    private function continuar(Collection $inscricoes, User $usuario): array
    {
        $abertas = $inscricoes->filter(fn (Inscricao $i) => $i->status === StatusInscricao::APROVADA
            && $i->treinamento->isEad()
            && ! $i->estaConcluida()
            && $i->treinamento->bloqueioDoAluno() === null);
        if ($abertas->isEmpty()) {
            return [];
        }

        $ultimo = ProgressoItem::query()
            ->toBase()
            ->selectRaw('inscricao_id, MAX(updated_at) AS ultimo')
            ->whereIn('inscricao_id', $abertas->modelKeys())
            ->groupBy('inscricao_id')
            ->pluck('ultimo', 'inscricao_id');

        $recentes = $abertas
            ->sortByDesc(fn (Inscricao $i) => (string) ($ultimo[$i->id] ?? $i->data_inscricao))
            ->take(3)
            ->values();

        return $this->cursos($recentes, $usuario)
            ->map(fn (array $c) => ['id' => $c['id'], 'titulo' => $c['titulo'], 'percentual' => $c['percentual'], 'sala_url' => $c['sala_url']])
            ->all();
    }

    /**
     * Pastas: cursos do aluno (inscricoes) + disponiveis para
     * inscricao. Os disponiveis nunca repetem um curso ja inscrito.
     *
     * @param  Collection<int, Inscricao>  $inscricoes
     * @param  Collection<int, Treinamento>  $disponiveis
     * @return list<array<string, mixed>>
     */
    private function pastas(Collection $inscricoes, Collection $disponiveis, ?Pasta $ativa, User|Cidadao $ator): array
    {
        $totais = $this->pastasDeCurso->comBiblioteca(
            $this->pastasDeCurso->totaisDe($inscricoes->pluck('treinamento')->merge($disponiveis)),
            $this->biblioteca->totalNaPastaPara($ator),
        );
        // "Em andamento" e so inscricao aprovada e nao concluida: pendente aparece a parte
        // ("aguardando aprovacao") e reprovada/cancelada nao entram no resumo (o card mostra o status).
        $aprovadas = $inscricoes->filter(fn (Inscricao $i) => $i->status === StatusInscricao::APROVADA);
        $concluidos = $this->contarPorPasta($aprovadas->filter(fn (Inscricao $i) => $i->estaConcluida()));
        $andamento = $this->contarPorPasta($aprovadas->reject(fn (Inscricao $i) => $i->estaConcluida()));
        $aguardando = $this->contarPorPasta($inscricoes->filter(fn (Inscricao $i) => $i->status === StatusInscricao::PENDENTE));
        $abertos = $this->pastasDeCurso->totaisDe($disponiveis);

        return array_map(function (array $item) use ($andamento, $aguardando, $concluidos, $abertos) {
            $id = $item['id'];
            $item['resumo'] = $item['em_breve'] ? null : $this->resumoDaPasta(
                $andamento[$id] ?? 0,
                $aguardando[$id] ?? 0,
                $concluidos[$id] ?? 0,
                $abertos[$id] ?? 0,
            );

            return $item;
        }, $this->pastasDeCurso->mosaico($totais, $ativa));
    }

    /**
     * @param  Collection<int, Inscricao>  $inscricoes
     * @return array<int, int> pasta_id => total
     */
    private function contarPorPasta(Collection $inscricoes): array
    {
        return $this->pastasDeCurso->totaisDe($inscricoes->pluck('treinamento'));
    }

    /** "2 em andamento · 1 aguardando aprovação · 1 concluído · 3 disponíveis", sem as partes zeradas; null se tudo zero. */
    private function resumoDaPasta(int $andamento, int $aguardando, int $concluidos, int $abertos): ?string
    {
        $partes = array_filter([
            $andamento > 0 ? "{$andamento} em andamento" : null,
            $aguardando > 0 ? "{$aguardando} aguardando aprovação" : null,
            $concluidos > 0 ? $concluidos.($concluidos === 1 ? ' concluído' : ' concluídos') : null,
            $abertos > 0 ? $abertos.($abertos === 1 ? ' disponível' : ' disponíveis') : null,
        ]);

        return $partes === [] ? null : implode(' · ', $partes);
    }

    /** Inscricoes do proprio servidor (a inscricao nunca vem da URL). */
    private function doServidor(int $userId): Builder
    {
        return Inscricao::query()
            ->where('inscrito_type', (new User)->getMorphClass())
            ->where('inscrito_id', $userId);
    }

    /**
     * @param  Collection<int, Inscricao>  $inscricoes
     * @return Collection<int, array<string, mixed>>
     */
    private function cursos(Collection $inscricoes, User $usuario): Collection
    {
        $rotulos = VersoesDoCurso::rotulos($inscricoes->pluck('treinamento'));
        $ead = $inscricoes->filter(fn (Inscricao $i) => $i->treinamento->isEad());
        $novas = NovasVersoesDoAluno::para($ead, $usuario);
        // Trilha das inscricoes EAD aprovadas em lote (sem N+1 por curso); as demais modalidades nao tem sala.
        $estados = $this->trilha->estadosDeInscricoes($ead->filter(fn (Inscricao $i) => $i->status === StatusInscricao::APROVADA));

        return $inscricoes->map(fn (Inscricao $i) => $this->curso($i, $estados[$i->id] ?? null) + [
            'versao_rotulo' => $rotulos[$i->treinamento_id] ?? null,
            'nova_versao' => isset($novas[$i->id])
                ? $novas[$i->id] + ['atualizar_url' => route('treinamentos.aluno.atualizar', $novas[$i->id]['id'])]
                : null,
        ])->values();
    }

    /**
     * Certificados do proprio servidor, de qualquer modalidade de curso (o dos
     * eventos sai ao avaliar aqui mesmo), dos mais recentes aos mais antigos.
     *
     * @return Collection<int, Certificado>
     */
    private function certificados(int $userId): Collection
    {
        return Certificado::query()
            ->whereIn('inscricao_id', $this->doServidor($userId)->select('id'))
            ->with(['treinamento', 'inscricao.avaliacao'])
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Eventos (presencial/online/semi, sem sala de aula) em que o servidor ja
     * cumpriu os requisitos e falta so avaliar para concluir. O EAD avalia na
     * propria sala (etapa final da trilha). O filtro em SQL corta o grosso;
     * a frequencia minima e conferida pelo mesmo criterio da conclusao.
     *
     * @return list<array<string, mixed>>
     */
    private function avaliacoesPendentes(int $userId): array
    {
        return $this->doServidor($userId)
            ->aprovadas()
            ->whereNull('concluido_em')
            ->whereDoesntHave('avaliacao')
            ->whereHas('treinamento', fn ($q) => $q->where('modalidade', '!=', ModalidadeTreinamento::EAD->value)
                ->where('status', StatusTreinamento::CONCLUIDO->value))
            ->with('treinamento')
            ->orderByDesc('data_inscricao')
            ->get()
            ->filter(fn (Inscricao $i) => $this->conclusao->requisitosCumpridos($i))
            ->map(fn (Inscricao $i) => [
                'inscricao_id' => $i->id,
                'treinamento_id' => $i->treinamento_id,
                'titulo' => $i->treinamento->titulo,
                'modalidade_label' => $i->treinamento->modalidade->getLabel(),
                'carga_horaria' => $i->treinamento->carga_horaria,
                'url_avaliar' => route('treinamentos.aluno.avaliacao', $i->treinamento_id),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function curso(Inscricao $inscricao, ?EstadoTrilha $estado): array
    {
        $aprovada = $inscricao->status === StatusInscricao::APROVADA;
        $ead = $inscricao->treinamento->isEad();
        $situacao = $inscricao->treinamento->situacaoEfetiva();
        // Encerrado (pelo gestor ou pela data) so pesa no EAD, que tem sala.
        $encerrado = $ead && $inscricao->treinamento->estaEncerrado();
        $avaliacao = $estado === null ? null : SituacaoAvaliacaoCurso::de(
            $inscricao->avaliacao !== null,
            $this->conclusao->requisitosCumpridos($inscricao, $estado),
        );

        return [
            'id' => $inscricao->treinamento_id,
            'titulo' => $inscricao->treinamento->titulo,
            'carga_horaria' => $inscricao->treinamento->carga_horaria,
            'descricao' => $inscricao->treinamento->descricao,
            'instrutor' => $inscricao->treinamento->instrutor,
            'capa_url' => $inscricao->treinamento->capaUrl(),
            'status_label' => $inscricao->status->getLabel(),
            'aprovada' => $aprovada,
            // A avaliacao conta como etapa: trilha completa sem avaliar nao chega a 100%.
            'percentual' => $estado?->percentualDoCurso($avaliacao === SituacaoAvaliacaoCurso::ENVIADA || $inscricao->estaConcluida()) ?? 0,
            'concluido' => $inscricao->estaConcluida(),
            'avaliacao_pendente' => $avaliacao === SituacaoAvaliacaoCurso::LIBERADA && ! $inscricao->estaConcluida(),
            'eh_ead' => $ead,
            'modalidade_label' => $inscricao->treinamento->modalidade->getLabel(),
            'tipo_label' => $inscricao->treinamento->tipo?->getLabel(),
            'eh_evento' => $inscricao->treinamento->tipo?->ehEvento() ?? false,
            'detalhe_url' => $ead ? null : route('treinamentos.show', $inscricao->treinamento_id),
            'sala_url' => $ead && $aprovada && $inscricao->treinamento->bloqueioDoAluno() === null ? route('treinamentos.aluno.sala', $inscricao->treinamento_id) : null,
            'situacao' => $situacao->value,
            'situacao_label' => $encerrado ? 'Encerrado' : $situacao->getLabel(),
            'situacao_variant' => $encerrado ? 'neutral' : $situacao->getVariant(),
            'encerrado' => $encerrado,
            'modo_acesso' => $inscricao->treinamento->modo_acesso->value,
        ];
    }

    /**
     * Cursos de qualquer modalidade abertos a inscricao em que o usuario ainda nao
     * esta inscrito nem leciona. A versao vigente de um curso que a pessoa ja
     * concluiu numa versao anterior nao entra: ali ela usa "Atualizar".
     *
     * @param  Collection<int, Inscricao>  $inscricoes  inscricoes do usuario, com `treinamento`
     * @return Collection<int, Treinamento>
     */
    private function disponiveis(User $usuario, Collection $inscricoes): Collection
    {
        $inscritos = $inscricoes->pluck('treinamento_id')->all();
        $formadoEm = $inscricoes
            ->filter(fn (Inscricao $i) => $i->treinamento->isEad() && $i->concluido_em !== null && $i->treinamento->curso_id !== null)
            ->map(fn (Inscricao $i) => $i->treinamento->curso_id)
            ->unique()
            ->all();
        $leciona = TreinamentoProfessor::query()->where('user_id', $usuario->getKey())->pluck('treinamento_id')->all();

        return Treinamento::query()
            ->visivelPara($usuario, PublicoAlvo::de($usuario))
            ->inscritivelPor($usuario)
            ->noCatalogo()
            ->withCount('inscricoesAprovadas')
            ->whereNotIn('id', array_merge($inscritos, $leciona))
            ->when($formadoEm !== [], fn ($q) => $q->where(fn ($w) => $w->whereNull('curso_id')->orWhereNotIn('curso_id', $formadoEm)))
            ->orderBy('titulo')
            ->get()
            ->filter(fn (Treinamento $t) => $t->aceitaInscricaoAlemDaSituacao() && ! $t->encerrouInscricoes())
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function disponivel(Treinamento $t): array
    {
        return [
            'id' => $t->id,
            'titulo' => $t->titulo,
            'carga_horaria' => $t->carga_horaria,
            'descricao' => $t->descricao,
            'instrutor' => $t->instrutor,
            'capa_url' => $t->capaUrl(),
            'eh_ead' => $t->isEad(),
            'modalidade_label' => $t->modalidade->getLabel(),
            'tipo_label' => $t->tipo?->getLabel(),
            'eh_evento' => $t->tipo?->ehEvento() ?? false,
            'situacao' => $t->situacaoEfetiva()->value,
            'situacao_label' => $t->situacaoEfetiva()->getLabel(),
            'situacao_variant' => $t->situacaoEfetiva()->getVariant(),
            'pausado' => ! $t->situacaoEfetiva()->recebeInscricao(),
            'modo_acesso' => $t->modo_acesso->value,
            'turmas' => $t->admiteVariasTurmas() ? TurmaResource::opcoes($t->turmasParaInscricao()) : [],
        ];
    }
}
