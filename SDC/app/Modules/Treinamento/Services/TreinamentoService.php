<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services;

use App\Models\Municipio;
use App\Models\User;
use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Enums\TipoEventoCurso;
use App\Modules\Treinamento\Jobs\EmitirCertificadosTreinamentoJob;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Rules\CursoSemOutroEad;
use App\Modules\Treinamento\Services\Gestao\CronogramaRelativoService;
use App\Modules\Treinamento\Services\Video\AutorizacaoVideoService;
use App\Modules\Shared\BaseService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class TreinamentoService extends BaseService
{
    /**
     * Cursos que a pessoa ve na lista de Capacitacoes: com treinamento.cursos.view, todos os visiveis
     * (restringe por modo de acesso, sem filtro de publico); so com o acesso de professor, os que a
     * Area do Gestor sempre mostrou (ProfessorService::consultaDe, ponto unico dessa regra).
     */
    public function escopo(?Model $usuario): Builder
    {
        if ($usuario instanceof User && !$usuario->can('treinamento.cursos.view')) {
            return app(ProfessorService::class)->consultaDe($usuario);
        }

        return Treinamento::query()->visivelPara($usuario);
    }

    public function list(array $filters = [], int $perPage = 15, ?Model $usuario = null): LengthAwarePaginator
    {
        // withCount: vagas_disponiveis/total_inscricoes/podeReceberInscricao da linha
        // leem o count da consulta em vez de um count por curso.
        $query = $this->escopo($usuario)
            ->with(['modulos'])
            ->comTurmas()
            ->withCount(['inscricoes', 'inscricoesAprovadas']);

        if (!empty($filters['pasta_id'])) {
            $query->where('pasta_id', (int) $filters['pasta_id']);
        }

        if (!empty($filters['search'])) {
            $query->buscarTexto((string) $filters['search'], ['titulo', 'descricao']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['modalidade'])) {
            $query->where('modalidade', $filters['modalidade']);
        }

        if (!empty($filters['tipo'])) {
            $query->where('tipo', $filters['tipo']);
        }

        // O id desempata cursos do mesmo segundo (mesma ordem que a Area do Gestor ja usava) e
        // impede que um curso pule ou repita entre paginas.
        return $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->paginate($perPage);
    }

    /**
     * Municipios de MG para o select de "municipio de realizacao" (catalogo
     * cacheado do sdc, so id e nome).
     *
     * @return list<array{id: int, nome: string}>
     */
    public function municipiosDeMg(): array
    {
        return Municipio::catalogo()
            ->where('uf', 'MG')
            ->map(fn (array $m) => ['id' => $m['id'], 'nome' => $m['nome']])
            ->values()
            ->all();
    }

    public function findById(int $id): ?Treinamento
    {
        // Sem `inscricoes`: a tela do curso nao lista inscritos (LGPD e N+1); quem
        // precisa deles usa a pagina de inscricoes, que exige treinamento.inscricoes.view.
        return Treinamento::with(['curso', 'pasta', 'modulos'])
            ->comTurmas()
            ->withCount(['inscricoes', 'inscricoesAprovadas'])
            ->find($id);
    }

    /** Sem curso informado, a capacitacao se liga ao curso do catalogo de mesmo titulo (ou cria um). */
    public function create(array $data, ?int $userId = null): Treinamento
    {
        if (empty($data['curso_id'])) {
            $data['curso_id'] = app(CatalogoService::class)->doTitulo((string) $data['titulo'], $userId)->id;
        }

        // O autor entra na lista de donos do curso (Treinamento::donos).
        $data['created_by'] ??= $userId;

        $treinamento = $this->semColisaoDeVersao(fn () => Treinamento::create($data));

        app(HistoricoDoCursoService::class)->registrar(
            (int) $treinamento->id,
            TipoEventoCurso::CURSO_CRIADO,
            'Curso criado.',
            ['titulo' => $treinamento->titulo, 'modalidade' => $treinamento->modalidade?->value],
        );

        return $treinamento;
    }

    public function update(int $id, array $data): bool
    {
        $treinamento = Treinamento::find($id);
        if (!$treinamento) {
            return false;
        }

        // As datas do curso sao as da Turma 1 (gatilho): sem turma em paralelo com ela.
        if (array_key_exists('data_inicio', $data) || array_key_exists('data_fim', $data)) {
            app(TurmaService::class)->exigirDatasDoCursoSemParalelo(
                $treinamento,
                array_key_exists('data_inicio', $data) ? $data['data_inicio'] : $treinamento->data_inicio,
                array_key_exists('data_fim', $data) ? $data['data_fim'] : $treinamento->data_fim,
            );
        }

        $alterado = $this->semColisaoDeVersao(fn () => $treinamento->update($data));

        // So vira linha de historico o que de fato mudou: salvar o formulario
        // sem mexer em nada nao enche a tela do gestor.
        $mudancas = array_keys($treinamento->getChanges());
        $mudancas = array_values(array_diff($mudancas, ['updated_at']));

        if ($alterado && $mudancas !== []) {
            app(HistoricoDoCursoService::class)->registrar(
                (int) $treinamento->id,
                TipoEventoCurso::CURSO_ATUALIZADO,
                'Curso atualizado: '.implode(', ', $mudancas).'.',
                ['campos' => $mudancas],
            );
        }

        // O inicio do curso e o da Turma 1 (gatilho): as datas do conteudo dela andam junto.
        if ($alterado && in_array('data_inicio', $mudancas, true)) {
            app(CronogramaRelativoService::class)->sincronizarTurma(app(TurmaService::class)->padraoDe($treinamento));
        }

        return $alterado;
    }

    /** Indice unico (curso, versao) do EAD estourado por corrida: vira mensagem, nao 500. */
    private function semColisaoDeVersao(callable $grava): mixed
    {
        try {
            return $grava();
        } catch (UniqueConstraintViolationException) {
            throw new \DomainException(CursoSemOutroEad::MENSAGEM);
        }
    }

    public function delete(int $id): bool
    {
        $treinamento = Treinamento::find($id);
        if (!$treinamento) {
            return false;
        }
        return $treinamento->delete();
    }

    public function getStatistics(?Model $usuario = null, ?int $pastaId = null): array
    {
        $visiveis = fn () => $this->escopo($usuario)->when($pastaId !== null, fn ($q) => $q->where('pasta_id', $pastaId));

        return [
            'total' => $visiveis()->count(),
            'planejados' => $visiveis()->where('status', StatusTreinamento::PLANEJADO->value)->count(),
            'em_andamento' => $visiveis()->where('status', StatusTreinamento::EM_ANDAMENTO->value)->count(),
            'concluidos' => $visiveis()->where('status', StatusTreinamento::CONCLUIDO->value)->count(),
        ];
    }

    public function export(array $filters = [], ?Model $usuario = null): array
    {
        $query = Treinamento::query()->visivelPara($usuario);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->get()->toArray();
    }

    /**
     * Publica o treinamento no catalogo do Portal do Cidadao (gera o slug
     * publico). Nao depende do status interno (PLANEJADO/EM_ANDAMENTO ainda
     * podem ser publicados para abrir inscricao antecipada).
     */
    public function publicar(Treinamento $treinamento): void
    {
        if ($treinamento->status === StatusTreinamento::CANCELADO || $treinamento->status === StatusTreinamento::CONCLUIDO) {
            throw new \DomainException('Nao e possivel publicar um treinamento cancelado ou concluido.');
        }

        $treinamento->publicarNoPortal();

        app(HistoricoDoCursoService::class)->registrar(
            (int) $treinamento->id,
            TipoEventoCurso::CURSO_PUBLICADO,
            'Curso publicado no catalogo.',
            ['publicado_em' => $treinamento->publicado_em?->toIso8601String()],
        );
    }

    public function liberarPresenca(Treinamento $treinamento, User $por): void
    {
        $this->exigirControleDePresenca($treinamento);

        if (!$treinamento->status->podeRegistrarFrequencia()) {
            throw new \DomainException('So e possivel liberar a presenca de um treinamento Em Andamento.');
        }

        $treinamento->liberarPresenca($por);
    }

    public function bloquearPresenca(Treinamento $treinamento): void
    {
        $this->exigirControleDePresenca($treinamento);

        $treinamento->bloquearPresenca();
    }

    private function exigirControleDePresenca(Treinamento $treinamento): void
    {
        if (!$treinamento->usaControleDePresenca()) {
            throw new \DomainException('Cursos EAD nao usam controle de presenca: a conclusao segue o progresso na trilha.');
        }
    }

    /**
     * @param  int|null  $por  quem muda (grava quem encerrou ao concluir ou cancelar)
     */
    public function transicionarStatus(Treinamento $treinamento, StatusTreinamento $novoStatus, ?int $por = null): void
    {
        if (!$treinamento->status->canTransitionTo($novoStatus)) {
            throw new \DomainException(
                "Nao e possivel mudar o status de {$treinamento->status->getLabel()} para {$novoStatus->getLabel()}."
            );
        }

        // Fluxo do EAD (issue #88): o curso so comeca depois de publicado; sem isso o aluno
        // teria um curso em andamento sem conteudo liberado. O presencial nao depende disso.
        if ($novoStatus === StatusTreinamento::EM_ANDAMENTO && $treinamento->isEad() && ! $treinamento->estaPublicado()) {
            throw new \DomainException('Publique o curso antes de iniciar o treinamento: o EAD só começa com o conteúdo publicado.');
        }

        $anterior = $treinamento->status;

        if ($novoStatus === StatusTreinamento::CONCLUIDO) {
            $treinamento->finalizar($por);
            $this->aposEncerrar($treinamento);
            $this->registrarMudancaDeStatus($treinamento, $anterior, $novoStatus);
            EmitirCertificadosTreinamentoJob::dispatch($treinamento->id);
            return;
        }

        $treinamento->update(['status' => $novoStatus->value]);
        if ($novoStatus->encerraOCurso()) {
            $treinamento->registrarEncerramento($por);
            $this->aposEncerrar($treinamento);
        }
        $this->registrarMudancaDeStatus($treinamento, $anterior, $novoStatus);
    }

    /** O video autoriza por sessao com cache: o curso encerrado perde o video agora, nao ao fim do TTL. */
    private function aposEncerrar(Treinamento $treinamento): void
    {
        app(AutorizacaoVideoService::class)->revogarAutorizacoesDoCurso((int) $treinamento->id);
    }

    private function registrarMudancaDeStatus(Treinamento $treinamento, StatusTreinamento $anterior, StatusTreinamento $novo): void
    {
        app(HistoricoDoCursoService::class)->registrar(
            (int) $treinamento->id,
            $novo === StatusTreinamento::CANCELADO ? TipoEventoCurso::CURSO_CANCELADO : TipoEventoCurso::STATUS_ALTERADO,
            'Status alterado de '.$anterior->getLabel().' para '.$novo->getLabel().'.',
            ['de' => $anterior->value, 'para' => $novo->value],
        );
    }
}
