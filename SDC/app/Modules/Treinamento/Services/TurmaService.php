<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services;

use App\Models\User;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Enums\TipoEventoCurso;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\Gestao\CronogramaRelativoService;
use App\Modules\Treinamento\Support\AvisoDeCursos;
use App\Modules\Treinamento\Support\ConexaoTreinamento;
use App\Modules\Treinamento\Support\ControleDeVagas;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Collection;

/**
 * Regras e comandos das turmas (Curso > Versao > Turma).
 *
 * Toda versao tem uma turma PADRAO (criada pelo banco) que espelha as datas e
 * as vagas do treinamento: escrever na padrao e escrever no treinamento, e o
 * gatilho leva para a turma. No EAD a versao pode ter turmas extras, que
 * guardam tudo em si; a extra pode nascer sem datas e fica fechada ate recebe-las. Datas sao Y-m-d; vagas null = ilimitadas. Turmas ativas da
 * versao nao acontecem ao mesmo tempo (exigirSemTurmaEmParalelo), e turma nova so
 * entra com o curso publicado e ativo (motivoParaNaoCriar).
 *
 * Sem estado: resolvido pelo container e seguro como singleton sob Octane.
 */
class TurmaService
{
    /** Campos que o gestor edita. */
    private const CAMPOS = ['nome', 'inscricoes_inicio', 'inscricoes_fim', 'aulas_inicio', 'aulas_fim', 'vagas'];

    private const CAMPOS_DE_DATA = ['inscricoes_inicio', 'inscricoes_fim', 'aulas_inicio', 'aulas_fim'];

    /** Turma padrao: o que vai para o treinamento em vez de ficar na turma. */
    private const ESPELHO_NO_TREINAMENTO = ['aulas_inicio' => 'data_inicio', 'aulas_fim' => 'data_fim', 'vagas' => 'numero_vagas'];

    public function __construct(
        private readonly HistoricoDoCursoService $historico,
        private readonly CronogramaRelativoService $cronogramaRelativo,
    ) {}

    // ─── Leitura ────────────────────────────────────────────────────────────

    /**
     * Todas as turmas da versao, inclusive as canceladas, com a contagem de aprovadas.
     *
     * @return Collection<int, Turma>
     */
    public function daVersao(Treinamento $versao): Collection
    {
        return Turma::query()
            ->where('treinamento_id', $versao->getKey())
            ->withCount('inscricoesAprovadas')
            ->naOrdem()
            ->get()
            ->each(fn (Turma $turma) => $turma->setRelation('treinamento', $versao));
    }

    /** Turma padrao da versao; se faltar (dado antigo), o banco a cria a partir do treinamento. */
    public function padraoDe(Treinamento $versao): Turma
    {
        $turma = Turma::query()->where('treinamento_id', $versao->getKey())->where('padrao', true)->first();

        if ($turma === null) {
            $linha = ConexaoTreinamento::conexao()->selectOne('SELECT treinamento.turma_padrao_de(?) AS id', [$versao->getKey()]);
            $turma = Turma::query()->findOrFail((int) $linha->id);
        }

        return $turma->setRelation('treinamento', $versao);
    }

    /** Turma da inscricao; inscricao sem turma (codigo antigo) conta na padrao. */
    public function daInscricao(Inscricao $inscricao): Turma
    {
        $versao = $inscricao->treinamento;

        if ($inscricao->turma_id === null) {
            return $this->padraoDe($versao);
        }

        $turma = $inscricao->relationLoaded('turma') && $inscricao->turma !== null
            ? $inscricao->turma
            : Turma::query()->findOrFail($inscricao->turma_id);

        return $turma->setRelation('treinamento', $versao);
    }

    /**
     * @return Collection<int, Turma>
     */
    public function abertasParaInscricao(Treinamento $versao, ?CarbonInterface $agora = null): Collection
    {
        return $versao->turmasParaInscricao($agora);
    }

    /**
     * Turma em que a inscricao entra. Periodo e vaga sao conferidos depois, no
     * InscricaoService, que trava a linha.
     */
    public function turmaParaInscricao(Treinamento $versao, ?int $turmaId): Turma
    {
        if (! $versao->admiteVariasTurmas()) {
            $padrao = $this->padraoDe($versao);

            if ($turmaId !== null && $turmaId !== (int) $padrao->getKey()) {
                throw new DomainException('Turma inválida para esta capacitação.');
            }

            return $padrao;
        }

        if ($turmaId !== null) {
            $turma = Turma::query()->where('treinamento_id', $versao->getKey())->find($turmaId);

            if ($turma === null) {
                throw new DomainException('Turma inválida para esta capacitação.');
            }

            if ($turma->estaCancelada()) {
                throw new DomainException('Esta turma foi cancelada.');
            }

            return $turma->setRelation('treinamento', $versao);
        }

        $abertas = $this->abertasParaInscricao($versao);

        if ($abertas->count() > 1) {
            throw new DomainException('Escolha a turma em que deseja se inscrever.');
        }

        return $abertas->first() ?? throw new DomainException($this->motivoSemTurmaAberta($versao));
    }

    /** Atualizacao de versao nao tem tela de escolha: com turma unica a padrao; com varias, a primeira aberta. */
    public function turmaParaAtualizacao(Treinamento $vigente): Turma
    {
        if (! $vigente->admiteVariasTurmas()) {
            return $this->padraoDe($vigente);
        }

        return $this->abertasParaInscricao($vigente)->first()
            ?? throw new DomainException($this->motivoSemTurmaAberta($vigente));
    }

    /**
     * Nenhuma turma recebe inscricao agora. Turma no periodo que so lotou sai da lista de
     * abertas, mas o motivo verdadeiro e a vaga, com a mesma frase de quem escolheu a turma.
     */
    private function motivoSemTurmaAberta(Treinamento $versao): string
    {
        $lotadas = $versao->turmasAtivas()->filter(fn (Turma $turma) => $turma->inscricoesAbertas() && ! $turma->temVaga());

        return match (true) {
            $lotadas->count() === 1 => ControleDeVagas::SEM_VAGA,
            $lotadas->count() > 1 => 'Não há mais vagas nas turmas com inscrições abertas.',
            default => 'Nenhuma turma está com inscrições abertas.',
        };
    }

    /**
     * Vagas das turmas ativas. restantes e a soma do que cada turma ainda tem
     * (mesma conta de Treinamento::vagas_disponiveis); null = alguma e ilimitada.
     *
     * @return array{vagas: ?int, ocupadas: int, restantes: ?int, turmas_ativas: int, turmas_abertas: int}
     */
    public function resumoDaVersao(Treinamento $versao): array
    {
        $ativas = $versao->turmasAtivas();

        return [
            'vagas' => $versao->vagasDaOferta(),
            'ocupadas' => $ativas->sum(fn (Turma $turma) => $turma->totalDeAprovadas()),
            'restantes' => $versao->vagas_disponiveis,
            'turmas_ativas' => $ativas->count(),
            'turmas_abertas' => $ativas->filter(fn (Turma $turma) => $turma->inscricoesAbertas())->count(),
        ];
    }

    /**
     * Menor inicio e maior fim das aulas das turmas ativas.
     *
     * @return array{inicio: ?CarbonImmutable, fim: ?CarbonImmutable}
     */
    public function periodoDaVersao(Treinamento $versao): array
    {
        $ativas = $versao->turmasAtivas();
        $inicio = $ativas->pluck('aulas_inicio')->filter()->min();
        $fim = $ativas->pluck('aulas_fim')->filter()->max();

        return [
            'inicio' => $inicio === null ? null : CarbonImmutable::parse($inicio),
            'fim' => $fim === null ? null : CarbonImmutable::parse($fim),
        ];
    }

    public function todasEncerradas(Treinamento $versao, ?CarbonInterface $agora = null): bool
    {
        $hoje = CarbonImmutable::parse($agora ?? now())->startOfDay();

        return $versao->turmasAtivas()->every(
            fn (Turma $turma) => $turma->aulas_fim !== null && CarbonImmutable::parse($turma->aulas_fim)->startOfDay()->lessThan($hoje),
        );
    }

    public function temTurmasExtrasAtivas(Treinamento $versao): bool
    {
        return $versao->turmasAtivas()->contains(fn (Turma $turma) => ! $turma->padrao);
    }

    // ─── Escrita ────────────────────────────────────────────────────────────

    /**
     * Por que a versao nao recebe turma nova; null = pode. Turma nova so depois da
     * publicacao e nunca em curso concluido ou cancelado. A Turma 1 nao passa por
     * aqui: o banco a cria junto com o curso.
     */
    public function motivoParaNaoCriar(Treinamento $versao): ?string
    {
        return match (true) {
            ! $versao->admiteVariasTurmas() => 'Só cursos EAD têm várias turmas.',
            $versao->status === StatusTreinamento::CANCELADO => 'Curso cancelado não recebe novas turmas.',
            $versao->status === StatusTreinamento::CONCLUIDO => 'Curso concluído não recebe novas turmas.',
            ! $versao->estaPublicado() => 'Publique o curso para criar novas turmas.',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    public function criar(Treinamento $versao, array $dados, User $autor): Turma
    {
        $motivo = $this->motivoParaNaoCriar($versao);

        if ($motivo !== null) {
            throw new DomainException($motivo);
        }

        $dados = $this->normalizar($dados);

        $this->exigirAulasDaTurmaExtra(null, $dados);
        $this->exigirPeriodosValidos($dados);

        [$turma, $reaberto] = ConexaoTreinamento::transacao(function () use ($versao, $dados, $autor): array {
            // Versao travada: duas turmas criadas juntas nao passam ao mesmo tempo pela
            // checagem de paralelo (a edicao trava a mesma linha pelo ControleDeVagas).
            ConexaoTreinamento::conexao()->selectOne('SELECT id FROM treinamento.treinamentos WHERE id = ? FOR UPDATE', [$versao->getKey()], false);
            $this->exigirSemTurmaEmParalelo((int) $versao->getKey(), null, $dados['aulas_inicio'] ?? null, $dados['aulas_fim'] ?? null);

            $total = Turma::query()->where('treinamento_id', $versao->getKey())->count();
            $nome = trim((string) ($dados['nome'] ?? ''));

            $turma = Turma::create([
                'treinamento_id' => $versao->getKey(),
                'nome' => $nome !== '' ? $nome : 'Turma '.($total + 1),
                'padrao' => false,
                'inscricoes_inicio' => $dados['inscricoes_inicio'] ?? null,
                'inscricoes_fim' => $dados['inscricoes_fim'] ?? null,
                'aulas_inicio' => $dados['aulas_inicio'] ?? null,
                'aulas_fim' => $dados['aulas_fim'] ?? null,
                'vagas' => $dados['vagas'] ?? null,
                'created_by' => (int) $autor->getKey(),
            ]);

            $reaberto = ! $turma->aulasTerminaram() && $this->reabrirEncerradoPelaData($versao);

            $this->historico->registrar(
                (int) $versao->getKey(),
                TipoEventoCurso::TURMA_CRIADA,
                'Turma "'.$turma->nome.'" criada.'.($reaberto ? ' O curso, encerrado pela data, foi reaberto.' : ''),
                ['turma_id' => $turma->getKey(), 'depois' => $this->valores($turma), 'curso_reaberto' => $reaberto],
                (int) $autor->getKey(),
            );

            return [$turma, $reaberto];
        });

        // A lista de turmas carregada antes nao tem a nova (prazoVencido e as vagas leem dela).
        $versao->unsetRelation('turmas');

        // Com inicio, a turma ja nasce com as datas do conteudo (dia relativo de cada item).
        $this->cronogramaRelativo->sincronizarTurma($turma, $autor);

        if ($reaberto) {
            $versao->forceFill(['encerrado_em' => null])->syncOriginalAttribute('encerrado_em');
        }

        return $turma->setRelation('treinamento', $versao);
    }

    /**
     * Edita a turma (inclui prorrogar: mudar as datas a qualquer momento). Na
     * padrao, datas e vagas vao para o treinamento e o banco espelha na turma.
     *
     * @param  array<string, mixed>  $dados  so as chaves presentes mudam
     */
    public function atualizar(Turma $turma, array $dados, User $autor): Turma
    {
        if ($turma->estaCancelada()) {
            throw new DomainException('Turma cancelada não pode ser alterada.');
        }

        $dados = $this->normalizar($dados);
        $inicioAntes = $turma->aulas_inicio?->toDateString();

        ConexaoTreinamento::transacao(function () use ($turma, $dados, $autor): void {
            // Travada primeiro, relida depois: duas edicoes ou uma aprovacao nao se cruzam.
            $ocupadas = ControleDeVagas::contagemDaTurmaComTrava($turma)['ocupadas'];
            $turma->refresh();

            $antes = $this->valores($turma);
            $fimAntes = $turma->fimDasInscricoes();
            $this->exigirAulasDaTurmaExtra($turma, array_merge($antes, $dados));

            // So valida o periodo quando alguma data vem na edicao: dado legado
            // invertido nao pode impedir renomear a turma ou mudar vagas.
            if (array_intersect(self::CAMPOS_DE_DATA, array_keys($dados)) !== []) {
                $this->exigirPeriodosValidos(array_merge($antes, $dados));
            }

            // Paralelo so quando as aulas mudam de fato: o formulario manda todas as datas, e
            // turma ja sobreposta (dado antigo) precisa poder trocar nome e vagas.
            $novas = array_merge($antes, $dados);
            if ($novas['aulas_inicio'] !== $antes['aulas_inicio'] || $novas['aulas_fim'] !== $antes['aulas_fim']) {
                $this->exigirSemTurmaEmParalelo((int) $turma->treinamento_id, (int) $turma->getKey(), $novas['aulas_inicio'], $novas['aulas_fim']);
            }
            $this->exigirVagasValidas($dados, $ocupadas);

            $this->gravar($turma, $dados);

            $turma->refresh();
            $depois = $this->valores($turma);
            $mudou = array_keys(array_filter($depois, fn ($valor, $campo) => $valor !== $antes[$campo], ARRAY_FILTER_USE_BOTH));

            if ($mudou === []) {
                return;
            }

            $prorrogada = $this->adiou($antes['aulas_fim'], $depois['aulas_fim'])
                || $this->adiou($fimAntes?->toDateString(), $turma->fimDasInscricoes()?->toDateString());

            $this->historico->registrar(
                (int) $turma->treinamento_id,
                $prorrogada ? TipoEventoCurso::TURMA_PRORROGADA : TipoEventoCurso::TURMA_ATUALIZADA,
                'Turma "'.$turma->nome.'" '.($prorrogada ? 'prorrogada.' : 'atualizada.'),
                [
                    'turma_id' => $turma->getKey(),
                    'antes' => array_intersect_key($antes, array_flip($mudou)),
                    'depois' => array_intersect_key($depois, array_flip($mudou)),
                ],
                (int) $autor->getKey(),
            );
        });

        // Inicio das aulas mudou (ou chegou, ou saiu): as datas do conteudo andam junto.
        if ($turma->aulas_inicio?->toDateString() !== $inicioAntes) {
            $this->cronogramaRelativo->sincronizarTurma($turma, $autor);
        }

        return $turma;
    }

    /**
     * Cancela a turma extra, que precisa estar sem inscrito ativo (pendente ou
     * aprovado): o gestor primeiro move os inscritos. Cancelar inscricoes junto
     * prenderia o aluno, que nao poderia entrar em outra turma da versao. A
     * padrao nunca cancela: encerrar a oferta e cancelar o curso.
     */
    public function cancelar(Turma $turma, User $autor, ?string $motivo = null): void
    {
        if ($turma->padrao) {
            throw new DomainException('A turma padrão não pode ser cancelada; para encerrar a oferta, cancele o curso.');
        }

        if ($turma->estaCancelada()) {
            throw new DomainException('Esta turma já foi cancelada.');
        }

        $motivo = $motivo === null || trim($motivo) === '' ? null : trim($motivo);

        ConexaoTreinamento::transacao(function () use ($turma, $autor, $motivo): void {
            ControleDeVagas::contagemDaTurmaComTrava($turma);

            $temInscritos = Inscricao::query()
                ->where('turma_id', $turma->getKey())
                ->whereIn('status', [StatusInscricao::PENDENTE->value, StatusInscricao::APROVADA->value])
                ->exists();

            if ($temInscritos) {
                throw new DomainException('Mova os inscritos para outra turma antes de cancelar.');
            }

            $turma->forceFill([
                'cancelada_em' => now(),
                'cancelada_por' => (int) $autor->getKey(),
                'cancelamento_motivo' => $motivo,
            ])->save();

            $this->historico->registrar(
                (int) $turma->treinamento_id,
                TipoEventoCurso::TURMA_CANCELADA,
                'Turma "'.$turma->nome.'" cancelada.',
                ['turma_id' => $turma->getKey(), 'motivo' => $motivo],
                (int) $autor->getKey(),
            );
        });

        AvisoDeCursos::avisar();
    }

    /**
     * Pausa a turma antes do inicio das aulas: nao recebe inscricao nova e a sala nao
     * abre, nem quando chegar a data. Reversivel (retomar). Vale para a turma padrao;
     * quem ja se inscreveu continua inscrito.
     */
    public function pausar(Turma $turma, User $autor): void
    {
        ConexaoTreinamento::transacao(function () use ($turma, $autor): void {
            // Travada e relida: a pausa nao cruza com cancelamento nem com outra pausa.
            ControleDeVagas::contagemDaTurmaComTrava($turma);
            $turma->refresh();

            if ($turma->estaPausada()) {
                throw new DomainException('Esta turma já está pausada.');
            }

            if (! $turma->podeSerPausada()) {
                throw new DomainException('Só é possível pausar turma cujas aulas ainda não começaram.');
            }

            $turma->forceFill([
                'pausada_em' => now(),
                'pausada_por' => (int) $autor->getKey(),
            ])->save();

            $this->historico->registrar(
                (int) $turma->treinamento_id,
                TipoEventoCurso::TURMA_PAUSADA,
                'Turma "'.$turma->nome.'" pausada.',
                ['turma_id' => $turma->getKey()],
                (int) $autor->getKey(),
            );
        });
    }

    /** Desfaz a pausa: inscricao e sala voltam a seguir as datas da turma. */
    public function retomar(Turma $turma, User $autor): void
    {
        ConexaoTreinamento::transacao(function () use ($turma, $autor): void {
            ControleDeVagas::contagemDaTurmaComTrava($turma);
            $turma->refresh();

            if (! $turma->estaPausada()) {
                throw new DomainException('Esta turma não está pausada.');
            }

            $pausadaEm = $turma->pausada_em?->toIso8601String();

            $turma->forceFill(['pausada_em' => null, 'pausada_por' => null])->save();

            $this->historico->registrar(
                (int) $turma->treinamento_id,
                TipoEventoCurso::TURMA_RETOMADA,
                'Turma "'.$turma->nome.'" retomada.',
                ['turma_id' => $turma->getKey(), 'pausada_em' => $pausadaEm],
                (int) $autor->getKey(),
            );
        });
    }

    /**
     * Datas novas do curso vao para a turma padrao pelo gatilho, entao a regra de
     * turmas em paralelo vale para elas tambem. So confere quando alguma data muda:
     * curso com turmas ja sobrepostas (dado antigo) segue editavel no resto.
     */
    public function exigirDatasDoCursoSemParalelo(Treinamento $versao, mixed $inicio, mixed $fim): void
    {
        $novoInicio = $this->dataOuNull($inicio);
        $novoFim = $this->dataOuNull($fim);

        if ($novoInicio === $versao->data_inicio?->toDateString() && $novoFim === $versao->data_fim?->toDateString()) {
            return;
        }

        $this->exigirSemTurmaEmParalelo((int) $versao->getKey(), (int) $this->padraoDe($versao)->getKey(), $novoInicio, $novoFim);
    }

    /**
     * Move inscricoes para outra turma ativa da mesma versao. Lista vazia = todas
     * as pendentes e aprovadas que ainda nao concluiram; quem concluiu nunca muda.
     * As aprovadas que entram cabem nas vagas do destino.
     *
     * @param  list<int>  $inscricaoIds
     * @return int quantas mudaram de turma
     */
    public function moverInscricoes(Turma $origem, Turma $destino, array $inscricaoIds, User $autor): int
    {
        if ($destino->estaCancelada()
            || (int) $destino->getKey() === (int) $origem->getKey()
            || (int) $destino->treinamento_id !== (int) $origem->treinamento_id) {
            throw new DomainException('A turma de destino precisa ser outra turma ativa da mesma versão.');
        }

        // Turma sem datas tem a sala fechada: quem fosse movido ficaria sem aula e sem data.
        if ($destino->aguardaDatas()) {
            throw new DomainException('Informe as datas das aulas da turma de destino antes de mover alunos para ela.');
        }

        $movidas = ConexaoTreinamento::transacao(function () use ($origem, $destino, $inscricaoIds, $autor): array {
            $vagasTravadas = ControleDeVagas::travarTurmas((int) $origem->treinamento_id, [(int) $origem->getKey(), (int) $destino->getKey()]);

            $consulta = Inscricao::query()
                ->where('turma_id', $origem->getKey())
                ->whereNull('concluido_em')
                ->whereIn('status', [StatusInscricao::PENDENTE->value, StatusInscricao::APROVADA->value]);

            if ($inscricaoIds !== []) {
                $consulta->whereIn('id', $inscricaoIds);
            }

            $inscricoes = $consulta->get(['id', 'status']);

            if ($inscricoes->isEmpty()) {
                throw new DomainException('Nenhuma inscrição para mover.');
            }

            $aprovadasQueEntram = $inscricoes->where('status', StatusInscricao::APROVADA)->count();
            $travadoDestino = $vagasTravadas[(int) $destino->getKey()] ?? null;

            // Destino relido sob a trava: ausente ou cancelado nunca e "ilimitado".
            if ($travadoDestino === null || $travadoDestino['cancelada']) {
                throw new DomainException('A turma de destino precisa ser outra turma ativa da mesma versão.');
            }

            $limite = $travadoDestino['vagas'];

            if ($limite !== null) {
                $ocupadas = Inscricao::query()->where('turma_id', $destino->getKey())->where('status', StatusInscricao::APROVADA->value)->count();
                $restantes = max(0, $limite - $ocupadas);

                if ($aprovadasQueEntram > $restantes) {
                    throw new DomainException('A turma de destino só tem '.$restantes.' vaga(s).');
                }
            }

            $ids = $inscricoes->pluck('id')->map(fn ($id) => (int) $id)->all();
            Inscricao::query()->whereIn('id', $ids)->update(['turma_id' => $destino->getKey()]);

            $this->historico->registrar(
                (int) $origem->treinamento_id,
                TipoEventoCurso::INSCRICOES_TROCADAS_DE_TURMA,
                count($ids).' aluno(s) movido(s) de "'.$origem->nome.'" para "'.$destino->nome.'".',
                ['de' => $origem->getKey(), 'para' => $destino->getKey(), 'ids' => $ids, 'total' => count($ids)],
                (int) $autor->getKey(),
            );

            return $ids;
        });

        // O update em lote nao passa por observer.
        AvisoDeCursos::avisar();

        return count($movidas);
    }

    /** Troca uma inscricao de turma (feito pelo gestor). Quem concluiu nunca troca. */
    public function trocarDeTurma(Inscricao $inscricao, Turma $destino, User $autor): void
    {
        $movivel = ! $inscricao->estaConcluida()
            && in_array($inscricao->status, [StatusInscricao::PENDENTE, StatusInscricao::APROVADA], true);

        if (! $movivel) {
            throw new DomainException('Esta inscrição não pode trocar de turma.');
        }

        $this->moverInscricoes($this->daInscricao($inscricao), $destino, [(int) $inscricao->getKey()], $autor);
    }

    // ─── Internos ───────────────────────────────────────────────────────────

    /**
     * Grava a edicao: na padrao, datas e vagas vao para o treinamento (o gatilho
     * espelha) e o resto fica na turma; na extra, tudo fica na turma.
     *
     * @param  array<string, mixed>  $dados
     */
    private function gravar(Turma $turma, array $dados): void
    {
        if (! $turma->padrao) {
            $turma->update($dados);

            return;
        }

        $noTreinamento = [];
        foreach (self::ESPELHO_NO_TREINAMENTO as $campo => $coluna) {
            if (array_key_exists($campo, $dados)) {
                $noTreinamento[$coluna] = $dados[$campo];
            }
        }

        if ($noTreinamento !== []) {
            Treinamento::query()->findOrFail($turma->treinamento_id)->update($noTreinamento);
        }

        $naTurma = array_diff_key($dados, self::ESPELHO_NO_TREINAMENTO);
        if ($naTurma !== []) {
            $turma->update($naTurma);
        }
    }

    /**
     * Fica so com os campos conhecidos, datas em Y-m-d e vagas inteiras.
     *
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function normalizar(array $dados): array
    {
        $dados = array_intersect_key($dados, array_flip(self::CAMPOS));

        foreach (self::CAMPOS_DE_DATA as $campo) {
            if (array_key_exists($campo, $dados)) {
                $dados[$campo] = $dados[$campo] === null || $dados[$campo] === '' ? null : CarbonImmutable::parse($dados[$campo])->toDateString();
            }
        }

        if (array_key_exists('vagas', $dados)) {
            $dados['vagas'] = $dados['vagas'] === null || $dados['vagas'] === '' ? null : (int) $dados['vagas'];
        }

        if (array_key_exists('nome', $dados)) {
            $nome = trim((string) $dados['nome']);

            if ($nome === '') {
                unset($dados['nome']);
            } else {
                $dados['nome'] = $nome;
            }
        }

        return $dados;
    }

    /**
     * Valores editaveis da turma, no formato que o historico e a comparacao usam.
     *
     * @return array<string, mixed>
     */
    private function valores(Turma $turma): array
    {
        $valores = ['nome' => $turma->nome];

        foreach (self::CAMPOS_DE_DATA as $campo) {
            $valores[$campo] = $turma->{$campo}?->toDateString();
        }

        $valores['vagas'] = $turma->vagas;

        return $valores;
    }

    /**
     * Turma extra: as aulas vem com inicio e fim, ou sem nenhum dos dois (o gestor ainda
     * nao tem as datas; a turma fica "Sem datas", fechada, ate recebe-las). Uma data so
     * deixaria a turma sem periodo para conferir o paralelo. Tirar as datas de turma com
     * inscrito ativo fecharia a sala de quem ja esta nela. A padrao segue as datas do
     * treinamento e nao entra aqui.
     *
     * @param  array<string, mixed>  $valores
     */
    private function exigirAulasDaTurmaExtra(?Turma $turma, array $valores): void
    {
        if ($turma?->padrao) {
            return;
        }

        $semInicio = ($valores['aulas_inicio'] ?? null) === null;
        $semFim = ($valores['aulas_fim'] ?? null) === null;

        if ($semInicio !== $semFim) {
            throw new DomainException('Informe o início e o fim das aulas, ou deixe os dois em branco para definir depois.');
        }

        if ($semInicio && $turma !== null && $turma->aulas_inicio !== null && $turma->temInscritosAtivos()) {
            throw new DomainException('A turma já tem inscritos: as datas das aulas não podem ficar em branco.');
        }
    }

    /**
     * @param  array<string, mixed>  $valores
     */
    private function exigirPeriodosValidos(array $valores): void
    {
        $aulasInicio = $valores['aulas_inicio'] ?? null;
        $aulasFim = $valores['aulas_fim'] ?? null;

        if ($aulasInicio !== null && $aulasFim !== null && $aulasFim < $aulasInicio) {
            throw new DomainException('O fim das aulas não pode ser antes do início.');
        }

        $inscricoesInicio = $valores['inscricoes_inicio'] ?? null;
        $inscricoesFim = $valores['inscricoes_fim'] ?? null;

        if ($inscricoesInicio !== null && $inscricoesFim !== null && $inscricoesFim < $inscricoesInicio) {
            throw new DomainException('O fim das inscrições não pode ser antes do início.');
        }
    }

    /**
     * Sem turmas em paralelo na versao: as aulas de duas turmas ativas nao se cruzam
     * (inicio < fim da outra e inicio da outra < fim). Encostar pode: uma termina no
     * dia em que a outra comeca. Turma sem as duas datas fica de fora; cancelada nao
     * conta, pausada conta (pode voltar).
     */
    private function exigirSemTurmaEmParalelo(int $versaoId, ?int $turmaId, ?string $inicio, ?string $fim): void
    {
        if ($inicio === null || $fim === null) {
            return;
        }

        $outra = Turma::query()
            ->where('treinamento_id', $versaoId)
            ->ativas()
            ->when($turmaId !== null, fn ($consulta) => $consulta->whereKeyNot($turmaId))
            ->whereNotNull('aulas_inicio')
            ->whereNotNull('aulas_fim')
            ->where('aulas_inicio', '<', $fim)
            ->where('aulas_fim', '>', $inicio)
            ->naOrdem()
            ->first();

        if ($outra === null) {
            return;
        }

        throw new DomainException(
            'As datas das aulas coincidem com as de "'.$outra->nome.'" (de '.Turma::dataCurta($outra->aulas_inicio)
            .' a '.Turma::dataCurta($outra->aulas_fim).'). Turmas da mesma versão não podem acontecer ao mesmo tempo:'
            .' a próxima pode começar no dia em que a anterior termina.'
        );
    }

    /**
     * O agendador encerra o curso quando a ultima turma acaba e so o reabre na proxima
     * rodada: sem isto a turma nova nasceria sem inscricao. So o encerramento da data
     * (sem autor) volta; concluido e cancelado nao.
     */
    private function reabrirEncerradoPelaData(Treinamento $versao): bool
    {
        return Treinamento::query()
            ->whereKey($versao->getKey())
            ->whereNotNull('encerrado_em')
            ->whereNull('encerrado_por')
            ->whereNotIn('status', [StatusTreinamento::CONCLUIDO->value, StatusTreinamento::CANCELADO->value])
            ->update(['encerrado_em' => null]) > 0;
    }

    private function dataOuNull(mixed $valor): ?string
    {
        return $valor === null || $valor === '' ? null : CarbonImmutable::parse($valor)->toDateString();
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function exigirVagasValidas(array $dados, int $ocupadas): void
    {
        if (! array_key_exists('vagas', $dados) || $dados['vagas'] === null) {
            return;
        }

        if ($dados['vagas'] < 1) {
            throw new DomainException('O número de vagas precisa ser maior que zero.');
        }

        if ($dados['vagas'] < $ocupadas) {
            throw new DomainException('A turma já tem '.$ocupadas.' aluno(s) aprovado(s): as vagas não podem ficar abaixo disso.');
        }
    }

    /** O prazo foi para depois (ou deixou de existir). */
    private function adiou(?string $antes, ?string $depois): bool
    {
        if ($antes === null) {
            return false;
        }

        return $depois === null || $depois > $antes;
    }
}
