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
 * gatilho leva para a turma. Em tutoria a versao pode ter turmas extras, que
 * guardam tudo em si. Datas sao Y-m-d; vagas null = ilimitadas.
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

    public function __construct(private readonly HistoricoDoCursoService $historico) {}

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

    /** Atualizacao de versao nao tem tela de escolha: fora de tutoria a padrao; em tutoria, a primeira aberta. */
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
     * @param  array<string, mixed>  $dados
     */
    public function criar(Treinamento $versao, array $dados, User $autor): Turma
    {
        if (! $versao->admiteVariasTurmas()) {
            throw new DomainException('Só capacitações com tutoria têm várias turmas.');
        }

        if ($versao->status === StatusTreinamento::CANCELADO) {
            throw new DomainException('Curso cancelado não recebe novas turmas.');
        }

        $dados = $this->normalizar($dados);

        $this->exigirAulasDaTurmaExtra(null, $dados);
        $this->exigirPeriodosValidos($dados);

        $turma = ConexaoTreinamento::transacao(function () use ($versao, $dados, $autor): Turma {
            $total = Turma::query()->where('treinamento_id', $versao->getKey())->count();
            $nome = trim((string) ($dados['nome'] ?? ''));

            $turma = Turma::create([
                'treinamento_id' => $versao->getKey(),
                'nome' => $nome !== '' ? $nome : 'Turma '.($total + 1),
                'padrao' => false,
                'inscricoes_inicio' => $dados['inscricoes_inicio'] ?? null,
                'inscricoes_fim' => $dados['inscricoes_fim'] ?? null,
                'aulas_inicio' => $dados['aulas_inicio'],
                'aulas_fim' => $dados['aulas_fim'],
                'vagas' => $dados['vagas'] ?? null,
                'created_by' => (int) $autor->getKey(),
            ]);

            $this->historico->registrar(
                (int) $versao->getKey(),
                TipoEventoCurso::TURMA_CRIADA,
                'Turma "'.$turma->nome.'" criada.',
                ['turma_id' => $turma->getKey(), 'depois' => $this->valores($turma)],
                (int) $autor->getKey(),
            );

            return $turma;
        });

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
     * Turma extra sem aulas viraria "sempre aberta": exige inicio e fim. A padrao
     * segue as datas do treinamento e nao entra aqui.
     *
     * @param  array<string, mixed>  $valores
     */
    private function exigirAulasDaTurmaExtra(?Turma $turma, array $valores): void
    {
        if ($turma?->padrao) {
            return;
        }

        if (($valores['aulas_inicio'] ?? null) === null || ($valores['aulas_fim'] ?? null) === null) {
            throw new DomainException('Informe o início e o fim das aulas da turma.');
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
