<?php

declare(strict_types=1);

namespace App\Modules\Pae\Services;

use App\Core\Events\DomainEvent;
use App\Core\Outbox\OutboxDispatcher;
use App\Models\User;
use App\Modules\Pae\Domain\ContextoTransicao;
use App\Modules\Pae\Domain\Events\ProtocoloEnviadoV1;
use App\Modules\Pae\Domain\Exceptions\TransicaoProibidaException;
use App\Modules\Pae\Domain\Workflows\PaeProtocoloWorkflow;
use App\Modules\Pae\DTOs\IdentificacaoPaeDTO;
use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeChecklistResposta;
use App\Modules\Pae\Models\PaeComunicacao;
use App\Modules\Pae\Models\PaeEmpnto;
use App\Modules\Pae\Models\PaeMunicipioImpactado;
use App\Modules\Pae\Models\PaeProtocolo;
use Carbon\CarbonImmutable;
use App\Modules\Pae\Support\AcessoProtocolo;
use App\Modules\Pae\Support\CicloProtocolo;
use App\Modules\Pae\Support\ProcessoPae;
use App\Modules\Pae\Support\TimelinePae;
use App\Modules\Pae\Support\TravaProtocolo;
use App\Modules\Shared\BaseService;
use App\Support\Database\OperadorLike;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaeProtocoloService extends BaseService
{
    /** O que o analista pede pela tela. Os outros status nascem de um ato proprio: admitir, notificar, emitir o CCPAE. */
    private const PEDIDOS_DA_ANALISE = [
        PaeProtocoloStatus::ANALISE,
        PaeProtocoloStatus::APROVADO,
        PaeProtocoloStatus::REPROVADO,
    ];

    /** O que a versao do ciclo seguinte leva da anterior, alem das informacoes basicas (abrirNovoCiclo). */
    private const HERDADOS_NO_CICLO = [
        'analista_atual_id',
        'user_id',
        'created_by',
        'pae_empnto_id',
        'empnto_search',
        'sei_numero',
        'obs',
        // Os prazos contam do processo: entrada (Art. 7) e notificacao da FEAM (Art. 9).
        'dt_entrada',
        'dt_notificacao_feam',
        'dt_notificacao_feam_estimada',
        // A admissao e da versao que passou pela triagem (ProcessoPae::raiz); a nova nunca e legada.
        'admissibilidade_triagem_versao',
    ];

    public function __construct(
        private readonly OutboxDispatcher $outbox,
        private readonly PaeProtocoloWorkflow $workflow,
    ) {}

    /** Com $user, so o que ele alcanca e o que pode fazer em cada linha; sem, tudo (exportacao). */
    public function list(array $filters = [], int $perPage = 15, ?User $user = null): LengthAwarePaginator
    {
        $query = PaeProtocolo::query()
            ->withCount(['comunicacoes as comunicacoes_pendentes_count' => fn ($q) => $q->where('status', 'pendente')])
            ->with([
                'analistaAtual:id,name',
                'municipio:id,nome',
                'empreendimento:id,pae_empdor_id,nome',
                'empreendimento.empdor:id,nome',
                'analise:id,pae_protocolo_id',
                'analise.notificacoes:id,pae_analise_id,dt_notificacao,dt_devolutiva,dt_encerramento',
                'decisaoAdmissibilidadeVigente' => fn ($consulta) => $consulta->select(
                    'pae_admissibilidade_decisoes.id',
                    'pae_admissibilidade_decisoes.protocolo_id',
                    'pae_admissibilidade_decisoes.tipo',
                    'pae_admissibilidade_decisoes.prazo_correcao_em',
                ),
            ]);

        $mostrarArquivados = filter_var($filters['arquivado'] ?? false, FILTER_VALIDATE_BOOL);
        $mostrarArquivados
            ? $query->where('arquivado', true)
            : $query->ativo();

        if ($user !== null) {
            $query->visiveisPara($user);
        }

        $busca = trim((string) ($filters['search'] ?? ''));
        if ($busca !== '') {
            $query->whereAny(['num_protocolo', 'sigibar', 'sei_numero', 'empnto_search'], OperadorLike::insensivel(), "%{$busca}%");
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        switch ($filters['status_grupo'] ?? null) {
            case 'vencidos':
                $query->vencidos();
                break;
            case 'historico':
                $query->whereIn('status', [
                    PaeProtocoloStatus::APROVADO->value,
                    PaeProtocoloStatus::CCPAE->value,
                    PaeProtocoloStatus::ATIVO_3_ANOS->value,
                    PaeProtocoloStatus::REPROVADO->value,
                    PaeProtocoloStatus::REPROVADO_SUMARIAMENTE->value,
                ]);
                break;
            case 'ciclos_esgotados':
                $query->whereNotNull('ciclos_esgotados_em');
                break;
        }

        if (!empty($filters['analista_id'])) {
            $query->where('analista_atual_id', $filters['analista_id']);
        }

        if (!empty($filters['empreendedor'])) {
            $query->where('empreendedor_nome', $filters['empreendedor']);
        }

        if (!empty($filters['data_inicio'])) {
            $query->where('dt_entrada', '>=', $filters['data_inicio']);
        }

        if (!empty($filters['data_fim'])) {
            $query->where('dt_entrada', '<=', $filters['data_fim']);
        }

        // O id desempata: muitos protocolos entram no mesmo dia e, sem ele, as paginas se repetem.
        $pagina = $query->orderByDesc('dt_entrada')->orderByDesc('id')->paginate($perPage);
        $hoje = CarbonImmutable::today();
        $pagina->getCollection()->each(static function (PaeProtocolo $protocolo) use ($hoje, $user): void {
            $decisao = $protocolo->decisaoAdmissibilidadeVigente;
            // A versao encerrada pela devolutiva so se consulta (ProcessoPae): nem desarquivar, nem editar, nem atribuir.
            $ativa = ProcessoPae::avisoDeHistorico($protocolo) === null;
            $podeAlterar = $ativa && ($user === null || AcessoProtocolo::bloqueio($user, $protocolo) === null);
            $podeGerir = $ativa && ($user === null || AcessoProtocolo::bloqueioParaGerir($user, $protocolo) === null);
            $protocolo->setAttribute('pode_alterar', $podeAlterar);
            // Na entrada o botao tambem aparece e leva a decisao, onde se admite ja com o analista.
            $protocolo->setAttribute('aguarda_admissao', $protocolo->aguardaAdmissao());
            $protocolo->setAttribute('pode_atribuir', $podeGerir && ($protocolo->aceitaAtribuicao() || $protocolo->aguarda_admissao));
            $protocolo->setAttribute('pode_emitir_ccpae', $podeAlterar && PaeProtocoloWorkflow::transicaoPermitida(
                $protocolo->status, PaeProtocoloStatus::CCPAE, ProcessoPae::legado($protocolo),
            ));
            $protocolo->setAttribute('correcao_prazo_vencido', $decisao?->tipo === 'correcao_solicitada'
                && $decisao->prazo_correcao_em?->isBefore($hoje));
        });

        return $pagina;
    }

    /**
     * Quem pode analisar (conta ativa que edita o PAE) e quem ja tem protocolo.
     * `apto` separa os dois: o filtro lista todos, a atribuicao so os aptos.
     *
     * @return Collection<int, array{value: string, label: string, apto: bool}>
     */
    public function analistas(): Collection
    {
        $editam = static fn ($consulta) => $consulta->where('name', 'pae.protocolos.edit');
        $aptos = User::query()
            ->where('active', true)->whereNotIn('status', User::BLOCKED_STATUSES)
            ->where(static fn ($consulta) => $consulta
                ->whereHas('permissions', $editam)
                ->orWhereHas('roles.permissions', $editam))
            ->pluck('id')->flip();

        return User::query()
            ->whereIn('id', $aptos->keys())
            ->orWhereIn('id', PaeProtocolo::query()->whereNotNull('analista_atual_id')->select('analista_atual_id'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (User $u): array => ['value' => (string) $u->id, 'label' => $u->name, 'apto' => $aptos->has($u->id)]);
    }

    /** @return Collection<int, array{value: string, label: string}> */
    public function empreendedores(User $user): Collection
    {
        return PaeProtocolo::query()
            ->visiveisPara($user)
            ->whereNotNull('empreendedor_nome')
            ->distinct()->orderBy('empreendedor_nome')->pluck('empreendedor_nome')
            ->map(static fn (string $nome): array => ['value' => $nome, 'label' => $nome]);
    }

    public function findById(int $id): ?PaeProtocolo
    {
        return PaeProtocolo::with(['analistaAtual', 'tramitacoes.usuario', 'timeline.usuario'])->find($id);
    }

    public function gerarNumProtocolo(): string
    {
        return DB::transaction(function () {
            $this->travarSequencialProtocolo();

            $hoje = now()->format('d.m.Y');

            return sprintf('%s-%04d-001', $hoje, $this->proximoSequencialGlobal());
        });
    }

    private function travarSequencialProtocolo(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SELECT pg_advisory_xact_lock(hashtext('pae_protocolo_seq'))");
        }
    }

    /**
     * Sequencial (NNNN) continuo e global: NAO reseta por dia. Retorna o maior
     * NNNN ja emitido (qualquer data) + 1. Protocolos relacionados reaproveitam
     * o NNNN do protocolo base (variam so no sufixo -SSS), portanto nao criam
     * novo NNNN e o max continua correto.
     */
    private function proximoSequencialGlobal(): int
    {
        $max = 0;

        PaeProtocolo::withTrashed()
            ->pluck('num_protocolo')
            ->each(function (?string $num) use (&$max) {
                if ($num !== null && preg_match('/^\d{2}\.\d{2}\.\d{4}-(\d{4})-\d{3}$/', $num, $m)) {
                    $max = max($max, (int) $m[1]);
                }
            });

        return $max + 1;
    }

    public function create(array $data, User $user): PaeProtocolo
    {
        // Fora da transacao de proposito: gerarNumProtocolo abre a sua e toma o
        // advisory lock do sequencial; aninhar viraria savepoint e o lock ficaria
        // retido ate o fim da criacao inteira, serializando os cadastros.
        $data['num_protocolo'] ??= $this->gerarNumProtocolo();

        return DB::transaction(function () use ($data, $user): PaeProtocolo {
            $protocolo = PaeProtocolo::create([
                ...$data,
                'status' => PaeProtocoloStatus::NOVO->value,
                'user_id' => $user->id,
                'created_by' => $user->id,
                'dt_entrada' => now()->toDateString(),
            ]);

            if (!empty($data['pae_empnto_id'])) {
                $empnto = PaeEmpnto::with('empdor:id,nome')->find($data['pae_empnto_id']);
                if ($empnto) {
                    $protocolo->update([
                        'empnto_search' => PaeProtocolo::textoDeBusca($empnto->empdor?->nome, $empnto->nome),
                        'barragem_nome' => $empnto->nome,
                        'empreendedor_nome' => $empnto->empdor?->nome,
                        'municipio_id' => $empnto->municipio_id,
                        'coord_pae_nome' => $empnto->coordenador,
                        'coord_pae_email' => $empnto->email_coord,
                    ]);
                }
            }

            TimelinePae::registrar($protocolo, 'criacao', 'Protocolo criado no sistema SDC.', $user);

            $this->publicarProtocoloEnviado($protocolo, $user);

            return $protocolo;
        });
    }

    /**
     * ProtocoloEnviadoV1 no outbox, na MESMA transacao do insert.
     *
     * Executor e creditado coincidem aqui e isso e regra, nao atalho: quem
     * registra o protocolo e quem responde por ele (created_by / user_id). O
     * analista so aparece depois, em atribuir(), e nao herda este marco.
     *
     * A prova de entrega e dt_entrada, coluna de marco -- nunca updated_at.
     */
    private function publicarProtocoloEnviado(PaeProtocolo $protocolo, User $user): void
    {
        $this->outbox->persist(new ProtocoloEnviadoV1(
            eventId:       DomainEvent::newId(),
            aggregateType: 'pae_protocolo',
            aggregateId:   (string) $protocolo->id,
            occurredAt:    new \DateTimeImmutable(),
            metadata: [
                'protocolo_id'      => (int) $protocolo->id,
                'num_protocolo'     => $protocolo->num_protocolo,
                'ciclo'             => CicloProtocolo::de($protocolo->num_protocolo),
                'empreendimento_id' => $protocolo->pae_empnto_id === null ? null : (int) $protocolo->pae_empnto_id,
                'origem'            => 'protocolo',
                'actor_user_id'     => (int) $user->id,
                'credited_user_id'  => $protocolo->created_by === null ? (int) $user->id : (int) $protocolo->created_by,
                // Nao existe prazo de envio de protocolo no PAE.
                'prazo_em'          => null,
                'entregue_em'       => $protocolo->dt_entrada?->toDateString(),
            ],
        ));
    }

    public function changeStatus(
        PaeProtocolo $protocolo,
        PaeProtocoloStatus $novo,
        User $user,
        string $obs = ''
    ): PaeProtocolo {
        if (! in_array($novo, self::PEDIDOS_DA_ANALISE, true)) {
            throw ValidationException::withMessages(['status' => "A situação \"{$novo->getLabel()}\" não pode ser definida por aqui."]);
        }

        // A fundamentacao da reprovacao segue para a FEAM e as COMPDECs.
        if ($novo === PaeProtocoloStatus::REPROVADO && mb_strlen(trim($obs)) < 10) {
            throw ValidationException::withMessages(['obs' => 'Escreva a fundamentação da reprovação (mínimo de 10 caracteres).']);
        }

        try {
            return DB::transaction(fn (): PaeProtocolo => $this->workflow->transitar(
                TravaProtocolo::tomar($protocolo, $user), $novo, $user, $obs,
            ));
        } catch (TransicaoProibidaException $e) {
            throw ValidationException::withMessages(['status' => $e->getMessage()]);
        }
    }

    /** Volta a analise aprovada para o checklist ser corrigido antes do certificado. */
    public function reabrirAnalise(PaeProtocolo $protocolo, User $user, string $justificativa): PaeProtocolo
    {
        try {
            return DB::transaction(fn (): PaeProtocolo => $this->workflow->transitar(
                TravaProtocolo::tomar($protocolo, $user, gestao: true),
                PaeProtocoloStatus::ANALISE, $user, "Análise reaberta: {$justificativa}", ContextoTransicao::reabertura(),
            ));
        } catch (TransicaoProibidaException $e) {
            throw ValidationException::withMessages(['status' => $e->getMessage()]);
        }
    }

    /**
     * Atribui ou troca o analista. O status nao muda: quem leva a Notificacao e
     * a notificacao emitida. Protocolo anterior a triagem entra em Gerenciamento
     * por aqui, porque nao passa pela admissao.
     */
    public function atribuir(PaeProtocolo $protocolo, User $analista, User $user): PaeProtocolo
    {
        try {
            return DB::transaction(function () use ($protocolo, $analista, $user): PaeProtocolo {
                $protocolo = TravaProtocolo::tomarAtivo($protocolo, $user, gestao: true);
                if ($protocolo->analista_atual_id === $analista->id && ! $protocolo->status->ehEntrada()) {
                    return $protocolo;
                }
                if (! $protocolo->aceitaAtribuicao()) {
                    throw ValidationException::withMessages(['analista_id' => $protocolo->status->ehEntrada()
                        ? 'Registre a admissão do protocolo antes de atribuir um analista.'
                        : "Protocolo em {$protocolo->status->getLabel()} não recebe novo analista."]);
                }

                $protocolo->update(['analista_atual_id' => $analista->id, 'updated_by' => $user->id]);
                if ($protocolo->status->ehEntrada()) {
                    $this->workflow->conduzirAte($protocolo, PaeProtocoloStatus::GERENCIAMENTO, $user, "Analista {$analista->name} atribuído.");
                }

                TimelinePae::registrar($protocolo, 'atribuicao', "Protocolo atribuído ao analista {$analista->name}.", $user);

                return $protocolo->fresh();
            });
        } catch (TransicaoProibidaException $e) {
            throw ValidationException::withMessages(['status' => $e->getMessage()]);
        }
    }

    public function relacionar(PaeProtocolo $base, User $user): PaeProtocolo
    {
        return DB::transaction(function () use ($base, $user) {
            $this->travarSequencialProtocolo();

            $novo = PaeProtocolo::create([
                'num_protocolo'       => $this->numeroDaProximaVersao($base->num_protocolo),
                'status'              => PaeProtocoloStatus::NOVO->value,
                'user_id'             => $user->id,
                'created_by'          => $user->id,
                'dt_entrada'          => now()->toDateString(),
                'pae_empnto_id'       => $base->pae_empnto_id,
                'empnto_search'       => $base->empnto_search,
                ...$base->only(IdentificacaoPaeDTO::campos()),
                'protocolo_origem_id' => $base->id,
            ]);

            TimelinePae::registrar(
                $base,
                'relacionamento',
                "Versão {$novo->num_protocolo} criada a partir deste protocolo.",
                $user
            );
            TimelinePae::registrar(
                $novo,
                'criacao',
                "Protocolo criado como versão relacionada de {$base->num_protocolo}.",
                $user
            );

            return $novo;
        });
    }

    /**
     * A devolutiva encerra o ciclo de analise: o seguinte continua numa versao nova do
     * mesmo processo (-001 -> -002), na etapa em que a anterior estava, com o checklist
     * de analise vazio. Ela herda as informacoes basicas, os municipios da ZAS e da ZSS,
     * o Anexo J da triagem, o analista e as datas dos prazos; a admissao e a contagem
     * dos ciclos sao do processo (ProcessoPae). A anterior fica arquivada so para
     * consulta, com o checklist, as notificacoes, os anexos e a linha do tempo do ciclo;
     * os envios as COMPDECs ainda pendentes passam para a nova, onde se trabalha.
     *
     * Numero fora do padrao dd.mm.aaaa-NNNN-VVV (formato antigo) nao versiona: o ciclo
     * segue no mesmo protocolo, como antes. Chamado com o protocolo ja travado, na
     * transacao da devolutiva.
     *
     * @param  string  $motivo  O que abriu o ciclo, para a tramitacao e a linha do tempo.
     */
    public function abrirNovoCiclo(PaeProtocolo $anterior, User $user, string $motivo): ?PaeProtocolo
    {
        if (self::prefixo((string) $anterior->num_protocolo) === null) {
            return null;
        }

        return DB::transaction(function () use ($anterior, $user, $motivo): PaeProtocolo {
            $this->travarSequencialProtocolo();

            $novo = PaeProtocolo::create([
                ...$anterior->only([...IdentificacaoPaeDTO::campos(), ...self::HERDADOS_NO_CICLO]),
                'num_protocolo'       => $this->numeroDaProximaVersao($anterior->num_protocolo),
                'status'              => $anterior->status->value,
                'arquivado'           => false,
                'protocolo_origem_id' => $anterior->id,
                'updated_by'          => $user->id,
            ]);
            $this->copiarDaTriagem($anterior, $novo);
            $envios = PaeComunicacao::query()
                ->where('protocolo_id', $anterior->id)
                ->where('status', 'pendente')
                ->update(['protocolo_id' => $novo->id]);

            // Query direta: arquivar aqui e consequencia do ciclo, nao edicao de alguem (sem trilha de avisos).
            PaeProtocolo::query()->whereKey($anterior->getKey())->update(['arquivado' => true, 'updated_by' => $user->id]);

            $this->workflow->registrarContinuacao($novo, $user, "Versão aberta pela {$motivo}, a partir de {$anterior->num_protocolo}.");
            TimelinePae::registrar($anterior, 'ciclo_analise', "Ciclo de análise encerrado pela {$motivo}. "
                ."O ciclo seguinte segue na versão {$novo->num_protocolo}, com o checklist reiniciado; "
                .'esta versão fica arquivada como histórico, só para consulta.'
                .($envios > 0 ? " {$envios} envio(s) pendente(s) às COMPDECs passaram para a nova versão." : ''), $user);
            TimelinePae::registrar($novo, 'ciclo_analise', "Versão aberta pela {$motivo}, a partir de {$anterior->num_protocolo}. "
                .'Herdou as informações básicas, os municípios da ZAS e da ZSS, o Anexo J, o analista, os prazos e a admissão; '
                .'o checklist de análise recomeça vazio.', $user);

            return $novo;
        });
    }

    /**
     * Municipios da ZAS e da ZSS e respostas do Anexo J vao como estavam, com quem
     * confirmou e quando: sao a base da admissao, que a nova versao herda.
     */
    private function copiarDaTriagem(PaeProtocolo $anterior, PaeProtocolo $novo): void
    {
        $comNovoProtocolo = static fn (Collection $linhas): array => $linhas
            ->map(static fn (object $linha): array => ['protocolo_id' => $novo->id, ...(array) $linha])
            ->all();

        PaeMunicipioImpactado::query()->insert($comNovoProtocolo(
            $anterior->municipiosImpactados()->toBase()
                ->get(['municipio_id', 'na_zas', 'na_zss', 'confirmado_por', 'confirmado_em', 'created_at', 'updated_at']),
        ));

        PaeChecklistResposta::query()->insert($comNovoProtocolo(
            $anterior->checklistRespostas()
                ->whereHas('item.pasta', static fn ($pasta) => $pasta->where('slug', PaeChecklistPasta::SLUG_TRIAGEM))
                ->toBase()
                ->get(['item_id', 'resposta', 'observacao', 'updated_by', 'created_at', 'updated_at']),
        ));
    }

    /** Prefixo dd.mm.aaaa-NNNN de um numero versionavel; null no formato antigo. */
    private static function prefixo(string $numProtocolo): ?string
    {
        return preg_match('/^(\d{2}\.\d{2}\.\d{4}-\d{4})-\d{3}$/', $numProtocolo, $m) === 1 ? $m[1] : null;
    }

    private function numeroDaProximaVersao(string $numProtocolo): string
    {
        $prefixo = self::prefixo($numProtocolo) ?? throw ValidationException::withMessages([
            'protocolo' => 'Somente protocolos no formato dd.mm.aaaa-XXXX-VVV podem ser relacionados.',
        ]);

        return sprintf('%s-%03d', $prefixo, $this->proximaVersao($prefixo));
    }

    private function proximaVersao(string $prefixo): int
    {
        $max = 0;

        PaeProtocolo::withTrashed()
            ->where('num_protocolo', 'like', $prefixo . '-%')
            ->pluck('num_protocolo')
            ->each(function (string $num) use (&$max) {
                if (preg_match('/-(\d{3})$/', $num, $m)) {
                    $max = max($max, (int) $m[1]);
                }
            });

        return $max + 1;
    }

    public function delete(PaeProtocolo $paeProtocolo, User $user): void
    {
        DB::transaction(static fn () => TravaProtocolo::tomar($paeProtocolo, $user)->delete());
    }

    public function arquivar(PaeProtocolo $paeProtocolo, User $user): PaeProtocolo
    {
        return $this->marcarArquivado($paeProtocolo, $user, true);
    }

    public function desarquivar(PaeProtocolo $paeProtocolo, User $user): PaeProtocolo
    {
        // Duas versoes ativas do mesmo processo dividiriam o ciclo, a notificacao e o prazo.
        $historico = ProcessoPae::avisoDeHistorico($paeProtocolo);
        if ($historico !== null) {
            throw ValidationException::withMessages(['protocolo' => $historico]);
        }

        return $this->marcarArquivado($paeProtocolo, $user, false);
    }

    private function marcarArquivado(PaeProtocolo $paeProtocolo, User $user, bool $arquivado): PaeProtocolo
    {
        return DB::transaction(static function () use ($paeProtocolo, $user, $arquivado): PaeProtocolo {
            $protocolo = TravaProtocolo::tomar($paeProtocolo, $user);
            if ($protocolo->arquivado !== $arquivado) {
                $protocolo->update(['arquivado' => $arquivado]);
            }

            return $protocolo->fresh();
        });
    }

    public function getStatistics(User $user): array
    {
        $base = fn () => PaeProtocolo::ativo()->visiveisPara($user);

        return [
            'total' => $base()->count(),
            'novo' => $base()->where('status', PaeProtocoloStatus::NOVO->value)->count(),
            'analise' => $base()->where('status', PaeProtocoloStatus::ANALISE->value)->count(),
            'aprovado' => $base()->where('status', PaeProtocoloStatus::APROVADO->value)->count(),
            'ccpae' => $base()->where('status', PaeProtocoloStatus::CCPAE->value)->count(),
            'ativo_3_anos' => $base()->where('status', PaeProtocoloStatus::ATIVO_3_ANOS->value)->count(),
            'reprovado' => $base()->where('status', PaeProtocoloStatus::REPROVADO->value)->count(),
            'reprovado_sumariamente' => $base()->where('status', PaeProtocoloStatus::REPROVADO_SUMARIAMENTE->value)->count(),
            'vencidos' => $base()->vencidos()->count(),
            'ciclos_esgotados' => $base()->whereNotNull('ciclos_esgotados_em')->count(),
        ];
    }

}
