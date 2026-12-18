<?php

declare(strict_types=1);

namespace App\Modules\Pae\Domain\Workflows;

use App\Core\Events\DomainEvent;
use App\Core\Outbox\OutboxDispatcher;
use App\Models\User;
use App\Modules\Pae\Domain\Contracts\GuardaTransicaoPae;
use App\Modules\Pae\Domain\ContextoTransicao;
use App\Modules\Pae\Domain\Events\ParecerConcluidoV1;
use App\Modules\Pae\Domain\Exceptions\TransicaoProibidaException;
use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Models\PaeTramitacao;
use App\Modules\Pae\Support\CicloProtocolo;
use App\Modules\Pae\Support\ProcessoPae;
use App\Modules\Pae\Support\TimelinePae;
use App\Modules\Pae\Support\TravaProtocolo;
use App\Modules\Pae\Services\PaeComunicacaoService;
use Illuminate\Support\Facades\DB;

/**
 * Maquina de estados do protocolo PAE (padrao Demandas\Domain\Workflows).
 *
 * Unico ponto que grava status: valida pelo enum, roda os guards e registra a
 * tramitacao na mesma transacao; a timeline (conexao de log) grava logo apos o
 * commit. Sem estado proprio (os guards sao stateless e a origem viaja em
 * ContextoTransicao), seguro como singleton no Octane.
 */
final class PaeProtocoloWorkflow
{
    /**
     * Atalho para CCPAE dos protocolos anteriores a triagem, que podem ja ter
     * certificado. Dispensa as etapas, nao o checklist (guard ExigeChecklist).
     */
    private const ORIGENS_VALIDACAO_CCPAE = [
        PaeProtocoloStatus::NOVO,
        PaeProtocoloStatus::ENTRADA_PROCESSO,
        PaeProtocoloStatus::CRIACAO_SDC,
        PaeProtocoloStatus::GERENCIAMENTO,
        PaeProtocoloStatus::NOTIFICACAO,
        PaeProtocoloStatus::ANALISE,
        PaeProtocoloStatus::APROVADO,
        PaeProtocoloStatus::ESPERAR_TRATATIVA,
        PaeProtocoloStatus::DILACAO,
    ];

    /**
     * @param  iterable<GuardaTransicaoPae>  $guardas
     */
    public function __construct(
        private readonly OutboxDispatcher $outbox,
        private readonly PaeComunicacaoService $comunicacoes,
        private readonly iterable $guardas,
    ) {}

    public static function transicaoPermitida(PaeProtocoloStatus $de, PaeProtocoloStatus $para, bool $legado = false): bool
    {
        return $de->canTransitionTo($para)
            || ($legado && $para === PaeProtocoloStatus::CCPAE && in_array($de, self::ORIGENS_VALIDACAO_CCPAE, true));
    }

    public function transitar(
        PaeProtocolo $protocolo,
        PaeProtocoloStatus $novo,
        User $user,
        string $obs = '',
        ?ContextoTransicao $contexto = null,
    ): PaeProtocolo {
        $contexto ??= ContextoTransicao::manual();

        return DB::transaction(function () use ($protocolo, $novo, $user, $obs, $contexto): PaeProtocolo {
            $protocolo = TravaProtocolo::tomar($protocolo);
            $anterior = $protocolo->status;

            if ($anterior === $novo) {
                return $protocolo;
            }
            // A versao que deu lugar a seguinte nao anda mais, nem para o CCPAE: o processo segue na nova.
            $historico = ProcessoPae::avisoDeHistorico($protocolo);
            if ($historico !== null) {
                throw new TransicaoProibidaException($historico);
            }
            if (! self::transicaoPermitida($anterior, $novo, ProcessoPae::legado($protocolo))) {
                throw TransicaoProibidaException::entre($anterior->getLabel(), $novo->getLabel());
            }
            // A emissao do CCPAE desarquiva sozinha, logo abaixo; o resto exige o protocolo ativo.
            if ($protocolo->arquivado && $novo !== PaeProtocoloStatus::CCPAE) {
                throw new TransicaoProibidaException('Protocolo arquivado: desarquive antes de mudar a etapa.');
            }
            foreach ($this->guardas as $guarda) {
                $guarda->check($protocolo, $novo, $contexto);
            }

            $desarquivar = (bool) $protocolo->arquivado && $novo === PaeProtocoloStatus::CCPAE;
            $protocolo->update(array_merge(
                ['status' => $novo->value, 'updated_by' => $user->id],
                $desarquivar ? ['arquivado' => false] : [],
            ));

            $tramitacao = PaeTramitacao::create([
                'protocolo_id' => $protocolo->id,
                'user_id' => $user->id,
                'status' => $novo->value,
                'obs' => $obs ?: null,
            ]);

            $descricao = "Status alterado de '{$anterior->getLabel()}' para '{$novo->getLabel()}'. {$obs}";
            if ($desarquivar) {
                $descricao .= ' Protocolo desarquivado automaticamente pela transicao para CCPAE.';
            }
            TimelinePae::registrar($protocolo, 'status_alterado', $descricao, $user);

            if ($anterior === PaeProtocoloStatus::ANALISE && $novo === PaeProtocoloStatus::REPROVADO) {
                $this->comunicacoes->abrir($protocolo, 'reprovacao_analise', $tramitacao->id, $obs);
            }

            if ($anterior === PaeProtocoloStatus::ANALISE
                && in_array($novo, [PaeProtocoloStatus::APROVADO, PaeProtocoloStatus::REPROVADO], true)) {
                $this->publicarParecerConcluido($protocolo, $anterior, $novo, $user, $tramitacao);
            }

            return $protocolo->fresh();
        });
    }

    /**
     * A versao que continua o processo de outra (PaeProtocoloService::abrirNovoCiclo)
     * nasce na etapa em que a anterior chegou por esta maquina: nao ha transicao a
     * validar, so a tramitacao que diz de onde ela veio.
     */
    public function registrarContinuacao(PaeProtocolo $novo, User $user, string $obs): void
    {
        PaeTramitacao::create([
            'protocolo_id' => $novo->id,
            'user_id' => $user->id,
            'status' => $novo->status->value,
            'obs' => $obs,
        ]);
    }

    /** O primeiro dado da triagem tira o protocolo de "Novo". */
    public function iniciarTriagem(PaeProtocolo $protocolo, User $user): PaeProtocolo
    {
        return $protocolo->status === PaeProtocoloStatus::NOVO
            ? $this->transitar($protocolo, PaeProtocoloStatus::ENTRADA_PROCESSO, $user, 'Triagem iniciada.')
            : $protocolo;
    }

    /**
     * Leva o protocolo ate o alvo pelo menor caminho da maquina, numa transacao
     * so: um guard barrando no meio desfaz todos os passos.
     */
    public function conduzirAte(PaeProtocolo $protocolo, PaeProtocoloStatus $alvo, User $user, string $obs = ''): PaeProtocolo
    {
        return DB::transaction(function () use ($protocolo, $alvo, $user, $obs): PaeProtocolo {
            $atual = TravaProtocolo::tomar($protocolo);
            foreach (self::caminho($atual->status, $alvo) as $passo) {
                $atual = $this->transitar($atual, $passo, $user, $obs);
            }

            return $atual;
        });
    }

    /**
     * Busca em largura sobre getAllowedTransitions(). 14 estados: custo nulo.
     *
     * @return list<PaeProtocoloStatus>
     */
    public static function caminho(PaeProtocoloStatus $de, PaeProtocoloStatus $para): array
    {
        if ($de === $para) {
            return [];
        }

        $fila = [[$de, []]];
        $visitados = [$de->value => true];
        while ($fila !== []) {
            [$status, $trilha] = array_shift($fila);
            foreach ($status->getAllowedTransitions() as $proximo) {
                if (isset($visitados[$proximo->value])) {
                    continue;
                }
                $novaTrilha = [...$trilha, $proximo];
                if ($proximo === $para) {
                    return $novaTrilha;
                }
                $visitados[$proximo->value] = true;
                $fila[] = [$proximo, $novaTrilha];
            }
        }

        throw TransicaoProibidaException::entre($de->getLabel(), $para->getLabel());
    }

    /**
     * ParecerConcluidoV1 no outbox, na MESMA transacao da transicao.
     *
     * A saida de ANALISE para APROVADO/REPROVADO e o unico ponto em que a
     * analise se fecha com decisao. O creditado e o proprio analista que emitiu
     * o parecer; validador_user_id nao entra. Entrega pelo dt_status da
     * tramitacao recem-gravada (default do banco, por isso o fresh) e prazo
     * por limite_analise, agora calculado pelo PaePrazoService.
     */
    private function publicarParecerConcluido(
        PaeProtocolo $protocolo,
        PaeProtocoloStatus $statusAnterior,
        PaeProtocoloStatus $novo,
        User $user,
        PaeTramitacao $tramitacao,
    ): void {
        $this->outbox->persist(new ParecerConcluidoV1(
            eventId: DomainEvent::newId(),
            aggregateType: 'pae_protocolo',
            aggregateId: (string) $protocolo->id,
            occurredAt: new \DateTimeImmutable(),
            metadata: [
                'protocolo_id' => (int) $protocolo->id,
                'num_protocolo' => $protocolo->num_protocolo,
                'ciclo' => CicloProtocolo::de($protocolo->num_protocolo),
                'decisao' => $novo->value,
                'status_anterior' => $statusAnterior->value,
                'actor_user_id' => (int) $user->id,
                'credited_user_id' => (int) $user->id,
                'prazo_em' => $protocolo->limite_analise?->toDateString(),
                'entregue_em' => $tramitacao->fresh()?->dt_status?->toIso8601String(),
            ],
        ));
    }
}
