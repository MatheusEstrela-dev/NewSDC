<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support;

use App\Models\User;
use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\Checklist\AvaliacaoChecklist;
use App\Modules\Pae\Support\Checklist\LeitorChecklist;

/**
 * O que o usuario pode fazer agora para o protocolo andar e, quando nao pode,
 * o que falta. So informa a tela: quem decide e a maquina de estados.
 *
 * `tipo` diz como a tela age: `aba` abre uma aba do acompanhamento, `tela` uma
 * tela da pasta, `status` pede a transicao, `rota` chama uma decisao propria da
 * CEDEC, `atribuir` e `ccpae` abrem os respectivos modais. `notifica` marca a acao
 * que libera o formulario de emissao na aba de notificacoes; `aviso` e so texto de apoio.
 */
final class ProximasEtapas
{
    /**
     * Com o protocolo de outro analista, a gestao ve so os seus atos (atribuir e as
     * decisoes da CEDEC); quem altera o conteudo e o analista.
     *
     * @return list<array<string, mixed>>
     */
    public static function de(PaeProtocolo $protocolo, ?User $user): array
    {
        if ($user === null || $protocolo->arquivado || AcessoProtocolo::bloqueioParaGerir($user, $protocolo) !== null) {
            return [];
        }
        $alteraConteudo = AcessoProtocolo::bloqueio($user, $protocolo) === null;

        $acoes = match ($protocolo->status) {
            PaeProtocoloStatus::NOVO,
            PaeProtocoloStatus::ENTRADA_PROCESSO,
            PaeProtocoloStatus::CRIACAO_SDC => self::naEntrada($protocolo, $user),
            PaeProtocoloStatus::GERENCIAMENTO => self::noGerenciamento($protocolo),
            PaeProtocoloStatus::NOTIFICACAO => self::naNotificacao($protocolo),
            PaeProtocoloStatus::ANALISE => self::naAnalise($protocolo),
            PaeProtocoloStatus::APROVADO => [
                self::ccpae(LeitorChecklist::avaliar($protocolo)),
                self::acao('rota', 'pae.protocolo.reabrir-analise', 'Reabrir análise', 'pae.protocolos.validar', exigeObs: true, variante: 'secondary'),
            ],
            default => [],
        };

        return array_values(array_map(
            static fn (array $acao): array => array_diff_key($acao, ['permissao' => true]),
            array_filter($acoes, static fn (array $acao): bool => $user->can($acao['permissao'])
                && ($alteraConteudo || in_array($acao['permissao'], AcessoProtocolo::PERMISSOES_DE_GESTAO, true))),
        ));
    }

    /** @return list<array<string, mixed>> */
    private static function naEntrada(PaeProtocolo $protocolo, User $user): array
    {
        if (! $protocolo->exigeAdmissao()) {
            return [self::atribuir()];
        }

        $impedimentos = TriagemPae::impedimentos($protocolo, TriagemPae::avaliacao($protocolo));

        if ($user->can('pae.protocolos.validar')) {
            $rotulo = $user->can('pae.protocolos.atribuir') ? 'Admitir e atribuir analista' : 'Decidir a admissão';

            return [self::acao('aba', 'admissibilidade', $rotulo, 'pae.protocolos.validar', $impedimentos)];
        }

        // Quem nao decide ve o que falta na triagem, ou que agora e com a CEDEC.
        return [[
            ...self::acao('tela', 'informacoes', 'Preencher a triagem', 'pae.protocolos.edit', variante: 'secondary'),
            'impedimentos' => $impedimentos,
            'aviso' => $impedimentos === [] ? TriagemPae::AGUARDA_DECISAO : null,
        ]];
    }

    /** @return list<array<string, mixed>> */
    private static function noGerenciamento(PaeProtocolo $protocolo): array
    {
        if ($protocolo->analista_atual_id === null) {
            return [self::atribuir()];
        }

        $checklist = LeitorChecklist::avaliar($protocolo);

        return [
            self::notificar($checklist->impedimentosDaNotificacao()),
            self::transicao(PaeProtocoloStatus::ANALISE, 'Iniciar análise final', $checklist->impedimentosPara(PaeProtocoloStatus::ANALISE)),
            ...self::atalhoLegado($protocolo, $checklist),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function naNotificacao(PaeProtocolo $protocolo): array
    {
        if ($protocolo->ciclos_esgotados_em === null) {
            return [self::acao('aba', 'notificacoes', 'Registrar a devolutiva', 'pae.protocolos.edit')];
        }

        return [
            self::acao('rota', 'pae.protocolo.encerrar-espera', 'Encerrar a espera e analisar', 'pae.protocolos.validar', exigeObs: true),
            self::notificar(LeitorChecklist::avaliar($protocolo)->impedimentosDaNotificacao(), 'Notificar novamente'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function naAnalise(PaeProtocolo $protocolo): array
    {
        $checklist = LeitorChecklist::avaliar($protocolo);

        return [
            self::transicao(PaeProtocoloStatus::APROVADO, 'Aprovar', $checklist->impedimentosPara(PaeProtocoloStatus::APROVADO), variante: 'success'),
            self::notificar($checklist->impedimentosDaNotificacao()),
            self::transicao(PaeProtocoloStatus::REPROVADO, 'Reprovar', $checklist->impedimentosPara(PaeProtocoloStatus::REPROVADO), exigeObs: true, variante: 'danger'),
            ...self::atalhoLegado($protocolo, $checklist),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function atalhoLegado(PaeProtocolo $protocolo, AvaliacaoChecklist $checklist): array
    {
        return $protocolo->admissibilidade_legada_sem_triagem ? [self::ccpae($checklist)] : [];
    }

    /** @return array<string, mixed> */
    private static function ccpae(AvaliacaoChecklist $checklist): array
    {
        return self::acao('ccpae', null, 'Emitir CCPAE', 'pae.protocolos.edit',
            $checklist->impedimentosPara(PaeProtocoloStatus::CCPAE), variante: 'success');
    }

    /** @return array<string, mixed> */
    private static function atribuir(): array
    {
        return self::acao('atribuir', null, 'Atribuir analista', 'pae.protocolos.atribuir');
    }

    /**
     * @param  list<array<string, mixed>>  $impedimentos
     * @return array<string, mixed>
     */
    private static function notificar(array $impedimentos, string $rotulo = 'Notificar o empreendedor'): array
    {
        return ['notifica' => true, ...self::acao('aba', 'notificacoes', $rotulo, 'pae.protocolos.edit', $impedimentos, variante: 'warning')];
    }

    /**
     * @param  list<array<string, mixed>>  $impedimentos
     * @return array<string, mixed>
     */
    private static function transicao(
        PaeProtocoloStatus $novo,
        string $rotulo,
        array $impedimentos,
        bool $exigeObs = false,
        string $variante = 'primary',
    ): array {
        return self::acao('status', $novo->value, $rotulo, 'pae.protocolos.edit', $impedimentos, $exigeObs, $variante);
    }

    /**
     * @param  list<array<string, mixed>>  $impedimentos
     * @return array<string, mixed>
     */
    private static function acao(
        string $tipo,
        ?string $alvo,
        string $rotulo,
        string $permissao,
        array $impedimentos = [],
        bool $exigeObs = false,
        string $variante = 'primary',
    ): array {
        return [
            'tipo' => $tipo,
            'alvo' => $alvo,
            'rotulo' => $rotulo,
            'permissao' => $permissao,
            'impedimentos' => $impedimentos,
            'liberada' => $impedimentos === [],
            'exige_obs' => $exigeObs,
            'variante' => $variante,
        ];
    }
}
