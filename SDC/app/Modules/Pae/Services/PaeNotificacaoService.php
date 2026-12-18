<?php

declare(strict_types=1);

namespace App\Modules\Pae\Services;

use App\Core\Events\DomainEvent;
use App\Core\Outbox\OutboxDispatcher;
use App\Mail\PaeNotificacaoMail;
use App\Models\User;
use App\Modules\Pae\Domain\ContextoTransicao;
use App\Modules\Pae\Domain\Events\RevisaoAceitaV1;
use App\Modules\Pae\Domain\Exceptions\TransicaoProibidaException;
use App\Modules\Pae\Domain\Workflows\PaeProtocoloWorkflow;
use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Models\PaeAnalise;
use App\Modules\Pae\Models\PaeDilacao;
use App\Modules\Pae\Models\PaeNotificacao;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\Checklist\LeitorChecklist;
use App\Modules\Pae\Support\CicloProtocolo;
use App\Modules\Pae\Support\Datas;
use App\Modules\Pae\Support\EmissaoProtocolo;
use App\Modules\Pae\Support\PrazoNotificacao;
use App\Modules\Pae\Support\ProcessoPae;
use App\Modules\Pae\Support\TimelinePae;
use App\Modules\Pae\Support\TravaProtocolo;
use App\Modules\Notificacoes\DTO\NotificacaoSpec;
use App\Modules\Notificacoes\Jobs\EntregarNotificacaoJob;
use App\Modules\Shared\BaseService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PaeNotificacaoService extends BaseService
{
    /** Mantido para chamadores antigos; a fonte e PrazoNotificacao. */
    public const PRAZO_DIAS = PrazoNotificacao::PRAZO_DIAS;

    /**
     * A renovacao AUTOMATICA para no 3o ciclo do processo (todas as versoes, ver
     * ProcessoPae). A Resolucao GMG 83/2024 nao limita ciclos; depois disso a decisao
     * e da CEDEC (Art. 139), e a emissao manual continua livre.
     */
    public const MAX_CICLOS_AUTOMATICOS = 3;

    private const ETAPAS_QUE_NOTIFICAM = [
        PaeProtocoloStatus::GERENCIAMENTO,
        PaeProtocoloStatus::NOTIFICACAO,
        PaeProtocoloStatus::ANALISE,
    ];

    public function __construct(
        private readonly OutboxDispatcher $outbox,
        private readonly PaePrazoService $prazos,
        private readonly PaeComunicacaoService $comunicacoes,
        private readonly PaeProtocoloWorkflow $workflow,
        private readonly PaeProtocoloService $protocolos,
    ) {}

    /**
     * Cobra do empreendedor as pendencias do checklist e guarda o retrato delas:
     * o checklist muda depois, o que foi cobrado nao. A renovacao automatica
     * repete a cobranca do ciclo anterior.
     */
    public function emitir(PaeProtocolo $protocolo, User $user, array $dados, bool $automatica = false): PaeNotificacao
    {
        return DB::transaction(function () use ($protocolo, $user, $dados, $automatica): PaeNotificacao {
            $protocolo = TravaProtocolo::tomar($protocolo, $user);
            $this->assertPodeEmitir($protocolo);

            $analise = PaeAnalise::firstOrCreate(
                ['pae_protocolo_id' => $protocolo->id],
                [
                    'user_id' => $protocolo->analista_atual_id,
                    'status'  => 'EM_ANDAMENTO',
                    'parecer' => '',
                ]
            );

            // O ciclo e do processo: a primeira notificacao da versao -002 e o 2o ciclo.
            $ciclo = ProcessoPae::notificacoes($protocolo)->count() + 1;

            if ($automatica && $ciclo > self::MAX_CICLOS_AUTOMATICOS) {
                throw ValidationException::withMessages([
                    'notificacao' => 'A renovacao automatica para no '.self::MAX_CICLOS_AUTOMATICOS.'o ciclo: a proxima notificacao e decisao da CEDEC.',
                ]);
            }

            // Olha so a ULTIMA notificacao: a renovacao automatica deixa as
            // anteriores sem devolutiva para sempre. Com os ciclos esgotados,
            // notificar de novo e uma das decisoes possiveis da CEDEC.
            $ultima = $analise->notificacoes()->reorder()->orderByDesc('dt_notificacao')->orderByDesc('id')->first();
            if (! $automatica && $ultima?->emAberto() && $protocolo->ciclos_esgotados_em === null) {
                throw ValidationException::withMessages([
                    'notificacao' => 'Existe uma notificacao com prazo em aberto. Registre a devolutiva antes de emitir outra.',
                ]);
            }

            $pendencias = $automatica ? $ultima?->pendencias : $this->pendenciasDoChecklist($protocolo);

            $notificacao = $analise->notificacoes()->create([
                'num_sei'        => $dados['num_sei'],
                'user_id'        => $user->id,
                'dt_notificacao' => now()->toDateString(),
                'prorrogacao'    => false,
                'obs'            => $dados['obs'] ?? null,
                'pendencias'     => $pendencias,
                'copia_compdec_zas_obrigatoria' => true,
            ]);

            // Nova notificacao tira o protocolo da fila "ciclos esgotados" e abre nova pausa.
            PaeProtocolo::query()->whereKey($protocolo->getKey())->update(['ciclos_esgotados_em' => null]);
            $this->prazos->recalcular($protocolo);

            $origem = $automatica ? 'automaticamente por vencimento do ciclo anterior' : "por {$user->name}";
            TimelinePae::registrar(
                $protocolo,
                'notificacao',
                "Notificacao {$ciclo} emitida {$origem}. SEI {$notificacao->num_sei}. Prazo de " . PrazoNotificacao::PRAZO_DIAS . ' dias para devolutiva.',
                $user
            );

            $atual = $this->transitar($protocolo, PaeProtocoloStatus::NOTIFICACAO, $user,
                "Notificação {$ciclo} emitida. SEI {$notificacao->num_sei}.", ContextoTransicao::notificacaoEmitida());

            $this->comunicacoes->abrir($protocolo, 'notificacao', $notificacao->id);
            // O e-mail descreve o protocolo ja em Notificacao, com o prazo recalculado.
            $this->enviarEmail($atual, $notificacao, $ciclo, $user);
            $this->avisarAnalistaNoInbox($protocolo, $ciclo, $automatica);

            return $notificacao;
        });
    }

    /**
     * CEDEC desiste de esperar a devolutiva depois dos ciclos automaticos e leva
     * o protocolo a Analise, onde pode reprovar ou notificar de novo.
     */
    public function encerrarEspera(PaeProtocolo $protocolo, User $user, string $justificativa): PaeProtocolo
    {
        return DB::transaction(function () use ($protocolo, $user, $justificativa): PaeProtocolo {
            $protocolo = TravaProtocolo::tomarAtivo($protocolo, $user, gestao: true);
            if ($protocolo->status !== PaeProtocoloStatus::NOTIFICACAO || $protocolo->ciclos_esgotados_em === null) {
                throw ValidationException::withMessages([
                    'status' => 'A espera só pode ser encerrada depois de esgotados os ciclos automáticos de notificação.',
                ]);
            }

            PaeNotificacao::query()
                ->whereHas('analise', fn ($q) => $q->where('pae_protocolo_id', $protocolo->id))
                ->abertas()
                ->update(['dt_encerramento' => now()->toDateString()]);
            PaeProtocolo::query()->whereKey($protocolo->getKey())->update(['ciclos_esgotados_em' => null]);
            $this->prazos->recalcular($protocolo);

            return $this->transitar($protocolo, PaeProtocoloStatus::ANALISE, $user,
                "Espera pela devolutiva encerrada: {$justificativa}", ContextoTransicao::fimDaEspera());
        });
    }

    /**
     * @return list<array{codigo: string, pasta: string, texto: string, artigos: ?string, observacao: ?string}>
     */
    private function pendenciasDoChecklist(PaeProtocolo $protocolo): array
    {
        $checklist = LeitorChecklist::avaliar($protocolo);
        $impedimentos = $checklist->impedimentosDaNotificacao();
        if ($impedimentos !== []) {
            throw ValidationException::withMessages(['notificacao' => implode(' ', array_column($impedimentos, 'mensagem'))]);
        }

        return array_map(static fn (array $item): array => [
            'codigo' => $item['codigo'],
            'pasta' => $item['pasta'],
            'texto' => $item['texto'],
            'artigos' => $item['artigos'],
            'observacao' => $item['observacao'],
        ], $checklist->cobraveis());
    }

    private function transitar(
        PaeProtocolo $protocolo,
        PaeProtocoloStatus $novo,
        User $user,
        string $obs,
        ContextoTransicao $contexto,
    ): PaeProtocolo {
        try {
            return $this->workflow->transitar($protocolo, $novo, $user, $obs, $contexto);
        } catch (TransicaoProibidaException $e) {
            throw ValidationException::withMessages(['notificacao' => $e->getMessage()]);
        }
    }

    /**
     * Espelha no inbox do sistema o aviso que ja vai por e-mail.
     *
     * Importa principalmente na emissao automatica (pae:verificar-notificacoes, que
     * roda no schedule): ali nao ha ninguem na tela, e o analista precisa encontrar
     * o fato ao entrar no sistema, sem depender de ter visto o e-mail.
     *
     * Despacha job e retorna: o request que emitiu a notificacao nao espera entrega.
     */
    private function avisarAnalistaNoInbox(PaeProtocolo $protocolo, int $ciclo, bool $automatica): void
    {
        $analista = $protocolo->analista_atual_id ?? $protocolo->user_id;

        if ($analista === null) {
            return;
        }

        $urgente = $ciclo >= self::MAX_CICLOS_AUTOMATICOS;

        EntregarNotificacaoJob::dispatch(
            new NotificacaoSpec(
                modulo: 'pae',
                titulo: $urgente ? 'PAE no ultimo ciclo automatico de notificacao' : 'Notificacao PAE emitida',
                mensagem: sprintf(
                    'Protocolo %s: notificacao %d emitida%s. Prazo de %d dias para devolutiva.',
                    (string) $protocolo->num_protocolo,
                    $ciclo,
                    $automatica ? ' automaticamente' : '',
                    PrazoNotificacao::PRAZO_DIAS,
                ),
                tipo: $urgente ? 'urgent' : 'warning',
                // O modulo pae tem janela 0 em config/notificacoes.php: cada ciclo e
                // um prazo proprio e nao deve ser absorvido por outro card.
                groupKey: null,
                acaoUrl: $protocolo->urlNotificacao(),
                acaoTexto: 'Ver protocolo',
            ),
            [(int) $analista],
        )->afterCommit();
    }

    /** Aviso unico quando a ultima renovacao automatica vence sem devolutiva. */
    private function avisarCiclosEsgotados(PaeProtocolo $protocolo, int $ciclo): void
    {
        $analista = $protocolo->analista_atual_id ?? $protocolo->user_id;

        if ($analista === null) {
            return;
        }

        EntregarNotificacaoJob::dispatch(
            new NotificacaoSpec(
                modulo: 'pae',
                titulo: 'PAE: ciclos de notificacao esgotados',
                mensagem: sprintf(
                    'Protocolo %s: a notificacao %d venceu sem devolutiva. Decisao da CEDEC: suspender, reprovar ou notificar novamente.',
                    (string) $protocolo->num_protocolo,
                    $ciclo,
                ),
                tipo: 'urgent',
                groupKey: null,
                acaoUrl: $protocolo->urlNotificacao(),
                acaoTexto: 'Ver protocolo',
            ),
            [(int) $analista],
        );
    }

    /**
     * Protocolo primeiro, notificacao depois: a mesma ordem da emissao e do fim
     * da espera. A integracao usa a mesma trava para conferir antes de gravar.
     * Com $quemAltera, so o analista do protocolo passa (TravaProtocolo).
     *
     * @return array{PaeProtocolo, PaeNotificacao}
     */
    public function travar(int $notificacaoId, ?User $quemAltera = null): array
    {
        $protocoloId = PaeAnalise::query()
            ->whereHas('notificacoes', fn ($q) => $q->whereKey($notificacaoId))
            ->value('pae_protocolo_id')
            ?? throw (new ModelNotFoundException())->setModel(PaeNotificacao::class, [$notificacaoId]);

        return [
            TravaProtocolo::tomarAtivo((int) $protocoloId, $quemAltera),
            PaeNotificacao::query()->lockForUpdate()->findOrFail($notificacaoId),
        ];
    }

    public function registrarDevolutiva(PaeNotificacao $notificacao, User $user, string $dtDevolutiva): PaeNotificacao
    {
        return DB::transaction(function () use ($notificacao, $user, $dtDevolutiva): PaeNotificacao {
            [$protocolo, $notificacao] = $this->travar((int) $notificacao->getKey(), $user);

            if ($notificacao->dt_devolutiva) {
                throw ValidationException::withMessages([
                    'devolutiva' => 'Este ciclo de notificacao ja possui devolutiva registrada.',
                ]);
            }

            if ($notificacao->dt_encerramento) {
                throw ValidationException::withMessages([
                    'devolutiva' => 'A espera deste ciclo ja foi encerrada.',
                ]);
            }

            if (Datas::dia($dtDevolutiva)->lessThan(Datas::dia($notificacao->dt_notificacao))) {
                throw ValidationException::withMessages([
                    'dt_devolutiva' => 'A devolutiva nao pode ser anterior a emissao da notificacao.',
                ]);
            }

            $notificacao->update(['dt_devolutiva' => $dtDevolutiva]);

            // A resposta vale para a cobranca inteira: os ciclos que a rotina
            // renovou no meio do caminho deixam de esperar.
            PaeNotificacao::query()
                ->where('pae_analise_id', $notificacao->pae_analise_id)
                ->abertas()
                ->update(['dt_encerramento' => $dtDevolutiva]);

            TimelinePae::registrar(
                $protocolo,
                'notificacao',
                "Devolutiva registrada para a notificacao SEI {$notificacao->num_sei} em " .
                    now()->parse($dtDevolutiva)->format('d/m/Y') . '.',
                $user
            );
            PaeProtocolo::query()->whereKey($protocolo->getKey())->update(['ciclos_esgotados_em' => null]);
            $this->prazos->recalcular($protocolo);

            // A resposta do empreendedor encerra o ciclo: a analise do que ele mandou
            // recomeca o checklist numa versao nova, e esta vira historico.
            if ($protocolo->status === PaeProtocoloStatus::NOTIFICACAO) {
                $protocolo = $this->transitar($protocolo, PaeProtocoloStatus::ANALISE, $user,
                    "Devolutiva recebida. SEI {$notificacao->num_sei}.", ContextoTransicao::fimDaEspera());
                $novo = $this->protocolos->abrirNovoCiclo($protocolo, $user, sprintf(
                    'devolutiva de %s à notificação SEI %s',
                    Datas::dia($dtDevolutiva)->format('d/m/Y'),
                    $notificacao->num_sei,
                ));
                if ($novo !== null) {
                    $this->prazos->recalcular($novo);
                }
            }

            $this->publicarRevisaoAceita($notificacao, $protocolo, $user);

            return $notificacao->fresh();
        });
    }

    /**
     * Dilacao ja decidida pela CEDEC: estende o prazo desta notificacao (Art. 11).
     * O tempo continua fora dos 300 dias porque a diligencia segue aberta.
     */
    public function registrarDilacao(PaeNotificacao $notificacao, int $dias, string $justificativa, User $user): PaeDilacao
    {
        return DB::transaction(function () use ($notificacao, $dias, $justificativa, $user): PaeDilacao {
            [$protocolo, $notificacao] = $this->travar((int) $notificacao->getKey(), $user);
            if (! $notificacao->emAberto()) {
                throw ValidationException::withMessages([
                    'dilacao' => 'Este ciclo ja tem devolutiva ou foi encerrado: nao cabe dilacao.',
                ]);
            }

            $dilacao = PaeDilacao::create([
                'protocolo_id' => $protocolo->id,
                'pae_notificacao_id' => $notificacao->id,
                'status' => PaeDilacao::STATUS_APROVADA,
                'dias_adicionais' => $dias,
                'justificativa' => $justificativa,
                'aprovado_por' => $user->id,
            ]);

            $notificacao->load('dilacoes');
            $vencimento = PrazoNotificacao::vencimento($notificacao->dt_notificacao, $notificacao->diasDilacao());

            if (! PrazoNotificacao::vencida($notificacao->dt_notificacao, $notificacao->diasDilacao(), null)) {
                PaeProtocolo::query()->whereKey($protocolo->getKey())->update(['ciclos_esgotados_em' => null]);
            }

            TimelinePae::registrar(
                $protocolo,
                'dilacao',
                "Dilacao de {$dias} dias registrada para a notificacao SEI {$notificacao->num_sei}. "
                    ."Novo vencimento: {$vencimento->format('d/m/Y')}. Justificativa: {$justificativa}",
                $user
            );

            $this->prazos->recalcular($protocolo);

            return $dilacao;
        });
    }

    /**
     * RevisaoAceitaV1 no outbox, na MESMA transacao do registro da devolutiva.
     *
     * A guarda de reentrada ja esta acima: devolutiva duas vezes no mesmo ciclo
     * lanca ValidationException e nao chega aqui. Reprocessar o mesmo ciclo
     * produz a mesma chave canonica no adaptador (notificacao + ciclo + marco).
     *
     * O creditado e o servidor que registrou o aceite. A revisao em si vem do
     * empreendimento, que nao e usuario do sistema -- nao existe terceiro a
     * creditar e por isso nao ha validador_user_id aqui.
     *
     * As duas datas sao colunas de marco, nunca updated_at: prazo e
     * dt_notificacao + PRAZO_DIAS (mais dilacoes aprovadas), entrega e dt_devolutiva.
     */
    private function publicarRevisaoAceita(
        PaeNotificacao $notificacao,
        ?PaeProtocolo $protocolo,
        User $user,
    ): void {
        $prazo = $notificacao->dt_notificacao === null
            ? null
            : PrazoNotificacao::vencimento($notificacao->dt_notificacao, $notificacao->diasDilacao());

        $this->outbox->persist(new RevisaoAceitaV1(
            eventId:       DomainEvent::newId(),
            aggregateType: 'pae_notificacao',
            aggregateId:   (string) $notificacao->id,
            occurredAt:    new \DateTimeImmutable(),
            metadata: [
                'notificacao_id'    => (int) $notificacao->id,
                'analise_id'        => $notificacao->pae_analise_id === null ? null : (int) $notificacao->pae_analise_id,
                'protocolo_id'      => $protocolo === null ? null : (int) $protocolo->id,
                // Ciclo real da notificacao (1..n), nao o ciclo do
                // protocolo: aqui o recurso premiado e o ciclo de notificacao.
                'ciclo'             => $this->cicloDaNotificacao($notificacao, $protocolo),
                'ciclo_protocolo'   => CicloProtocolo::de($protocolo?->num_protocolo),
                'num_sei'           => $notificacao->num_sei,
                'actor_user_id'     => (int) $user->id,
                'credited_user_id'  => (int) $user->id,
                'validador_user_id' => null,
                'prazo_em'          => $prazo?->toDateString(),
                'entregue_em'       => $notificacao->fresh()?->dt_devolutiva?->toDateString(),
            ],
        ));
    }

    /**
     * Posicao da notificacao no processo (1..n, todas as versoes), a mesma
     * contagem que listarPorProtocolo mostra na tela. Sem protocolo vinculado
     * cai em 1 -- o ciclo compoe a chave canonica e nao pode ficar indefinido.
     */
    private function cicloDaNotificacao(PaeNotificacao $notificacao, ?PaeProtocolo $protocolo): int
    {
        if ($protocolo === null) {
            return 1;
        }

        $ids = array_map('intval', ProcessoPae::notificacoes($protocolo)->pluck('id')->all());
        $posicao = array_search((int) $notificacao->id, $ids, true);

        return $posicao === false ? 1 : $posicao + 1;
    }

    /** Rotina diaria (pae:verificar-notificacoes). */
    public function processarVencimentos(): int
    {
        $ids = PaeProtocolo::query()
            ->ativo()
            ->where('status', PaeProtocoloStatus::NOTIFICACAO)
            ->whereHas('analise.notificacoes', fn ($q) => $q->abertas())
            ->pluck('id');

        $processadas = 0;
        foreach ($ids as $id) {
            // Um protocolo com problema nao pode segurar o prazo dos outros.
            try {
                $processadas += (int) DB::transaction(fn (): bool => $this->processarVencimento((int) $id));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $processadas;
    }

    /** Confere tudo de novo sob a trava: a devolutiva pode ter chegado enquanto a rotina andava. */
    private function processarVencimento(int $protocoloId): bool
    {
        $protocolo = TravaProtocolo::tomar($protocoloId);
        $notificacoes = $protocolo->analise()->with('notificacoes.dilacoes')->first()?->notificacoes;
        $ultima = $notificacoes?->last();

        if ($protocolo->arquivado || $protocolo->status !== PaeProtocoloStatus::NOTIFICACAO || ! $ultima?->emAberto()
            || ! PrazoNotificacao::vencida($ultima->dt_notificacao, $ultima->diasDilacao(), $ultima->dt_devolutiva)) {
            return false;
        }

        // A ultima desta versao e a ultima do processo; o ciclo conta as versoes anteriores.
        $ciclo = ProcessoPae::notificacoes($protocolo)->count();
        $autor = $protocolo->analistaAtual
            ?? throw new RuntimeException("Protocolo PAE {$protocolo->num_protocolo} sem analista: o ciclo {$ciclo} venceu e nao foi renovado.");

        if ($ciclo < self::MAX_CICLOS_AUTOMATICOS) {
            $this->emitir($protocolo, $autor, [
                'num_sei' => $ultima->num_sei,
                'obs' => 'Emitida automaticamente: ciclo '.$ciclo.' vencido sem devolutiva.',
            ], true);

            return true;
        }

        // Sinaliza uma vez; a decisao (reprovar ou notificar) e da CEDEC (Art. 139).
        if ($protocolo->ciclos_esgotados_em !== null) {
            return false;
        }

        PaeProtocolo::query()->whereKey($protocolo->getKey())->update(['ciclos_esgotados_em' => now()->toDateString()]);
        TimelinePae::registrar(
            $protocolo,
            'ciclos_esgotados',
            "Notificacao {$ciclo} vencida sem devolutiva. Ciclos automaticos esgotados: aguardando decisao da CEDEC.",
            $autor
        );
        $this->avisarCiclosEsgotados($protocolo, $ciclo);

        return true;
    }

    /**
     * Ciclos do processo inteiro, de todas as versoes: o numero e a posicao no
     * processo, e cada um diz em que versao foi emitido.
     */
    public function listarPorProtocolo(PaeProtocolo $protocolo): array
    {
        return ProcessoPae::notificacoes($protocolo)
            ->with([
                'dilacoes.aprovador:id,name',
                'analise.protocolo' => static fn ($versao) => $versao->withTrashed()->select('id', 'num_protocolo'),
            ])
            ->get()
            ->values()
            ->map(function (PaeNotificacao $n, int $i) use ($protocolo): array {
                $dias = $n->diasDilacao();
                $versao = $n->analise?->protocolo;

                return [
                    'id' => $n->id,
                    'ciclo' => $i + 1,
                    'protocolo_id' => $versao?->id,
                    'num_protocolo' => $versao?->num_protocolo,
                    'desta_versao' => $versao !== null && (int) $versao->id === (int) $protocolo->id,
                    'num_sei' => $n->num_sei,
                    'dt_notificacao' => $n->dt_notificacao->toDateString(),
                    'prazo_final' => PrazoNotificacao::vencimento($n->dt_notificacao, $dias)->toDateString(),
                    'dias_dilacao' => $dias,
                    'dt_devolutiva' => $n->dt_devolutiva?->toDateString(),
                    'dt_encerramento' => $n->dt_encerramento?->toDateString(),
                    'vencida' => PrazoNotificacao::vencida($n->dt_notificacao, $dias, $n->dt_devolutiva),
                    'obs' => $n->obs,
                    'pendencias' => $n->pendencias ?? [],
                    'dilacoes' => $n->dilacoes->map(fn (PaeDilacao $d): array => [
                        'id' => $d->id,
                        'dias_adicionais' => $d->dias_adicionais,
                        'justificativa' => $d->justificativa,
                        'aprovado_por' => $d->aprovador?->name,
                        'registrada_em' => $d->created_at?->toDateString(),
                    ])->values()->all(),
                ];
            })
            ->all();
    }

    private function assertPodeEmitir(PaeProtocolo $protocolo): void
    {
        if (! $protocolo->analista_atual_id) {
            throw ValidationException::withMessages([
                'notificacao' => 'Delegue o protocolo a um analista antes de emitir notificacoes.',
            ]);
        }

        if ($protocolo->arquivado || ! in_array($protocolo->status, self::ETAPAS_QUE_NOTIFICAM, true)) {
            throw ValidationException::withMessages([
                'notificacao' => 'A notificação é emitida com o protocolo ativo em Gerenciamento, Análise ou Notificação.',
            ]);
        }
    }

    /** O e-mail da identificacao do protocolo vale primeiro; o do cadastro de empreendimentos cobre os antigos. */
    private function enviarEmail(PaeProtocolo $protocolo, PaeNotificacao $notificacao, int $ciclo, User $user): void
    {
        $protocolo->loadMissing('empreendimento');
        $empnto = $protocolo->empreendimento;
        $destino = $protocolo->coord_pae_email ?? $empnto?->email_coord;

        if (! $destino) {
            TimelinePae::registrar(
                $protocolo,
                'notificacao',
                'PAE sem e-mail de coordenador: notificacao registrada apenas no sistema.',
                $user
            );

            return;
        }

        $mail = Mail::to($destino);

        if ($empnto?->email_coord_sub) {
            $mail->cc($empnto->email_coord_sub);
        }

        $mail->queue((new PaeNotificacaoMail(
            protocoloNumero: $protocolo->num_protocolo,
            barragemNome: $protocolo->barragem_nome ?? $empnto?->nome ?? '',
            ciclo: $ciclo,
            numSei: $notificacao->num_sei,
            dtNotificacao: $notificacao->dt_notificacao->format('d/m/Y'),
            prazoFinal: PrazoNotificacao::vencimento($notificacao->dt_notificacao)->format('d/m/Y'),
            pendencias: $notificacao->pendencias ?? [],
            emissao: $this->emissaoParaEmail($protocolo),
        ))->afterCommit());
    }

    /**
     * Resumo do protocolo no corpo do e-mail (a mesma fonte da impressao). Falha
     * aqui nao pode desfazer a notificacao ja gravada: o e-mail sai so com as
     * pendencias. O savepoint mantem a transacao da emissao viva mesmo se a
     * leitura falhar no banco (no PostgreSQL um erro aborta a transacao inteira).
     *
     * @return array<string, mixed>
     */
    private function emissaoParaEmail(PaeProtocolo $protocolo): array
    {
        try {
            return DB::transaction(static fn (): array => EmissaoProtocolo::basica($protocolo));
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }
}
