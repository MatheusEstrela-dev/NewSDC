<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support;

use App\Models\User;
use App\Modules\Pae\Models\PaeProtocolo;

/**
 * Quem alcanca cada protocolo, alem da permissao da rota. A gestao ve todos.
 *
 * O conteudo do protocolo com analista so muda pelas maos dele: a gestao, como
 * qualquer outro, so consulta, e assume o protocolo atribuindo-o a si mesma. Sem
 * analista ainda nao ha responsavel: a triagem vem antes da atribuicao e segue
 * aberta a quem edita o PAE.
 */
final class AcessoProtocolo
{
    // Codigo e nome do cargo: hasAnyRole aceita os dois, e ha cargo antigo sem codigo.
    private const GESTAO = ['super-admin', 'Desenvolvedor', 'admin', 'Administrador', 'manager', 'Gestor'];

    private const CONSULTA_GERAL = ['viewer', 'Visualizador'];

    /**
     * Atos de gestao: atribuir o analista e as decisoes da CEDEC (admissao, fim da
     * espera pela devolutiva, reabertura da analise). Mudam quem conduz o protocolo
     * ou a etapa, nunca o que o analista registrou.
     */
    public const PERMISSOES_DE_GESTAO = ['pae.protocolos.atribuir', 'pae.protocolos.validar'];

    /** Cargo de gestao, ou quem recebeu a permissao de decidir pela CEDEC. */
    public static function ehGestao(User $user): bool
    {
        return $user->hasAnyRole(self::GESTAO) || $user->can('pae.protocolos.validar');
    }

    public static function veTodos(User $user): bool
    {
        return self::ehGestao($user) || $user->hasAnyRole(self::CONSULTA_GERAL);
    }

    /** Motivo pelo qual o usuario so consulta o conteudo deste protocolo; null quando pode alterar. */
    public static function bloqueio(User $user, PaeProtocolo $protocolo): ?string
    {
        $responsavel = $protocolo->analista_atual_id;
        if ($responsavel === null || (int) $responsavel === (int) $user->id) {
            return null;
        }

        $nome = $protocolo->loadMissing('analistaAtual:id,name')->analistaAtual?->name ?? 'outro analista';

        return "Protocolo com {$nome}: só essa pessoa altera. A gestão pode reatribuir.";
    }

    /**
     * O mesmo para os atos de gestao (PERMISSOES_DE_GESTAO): alem do analista, a
     * gestao age em qualquer protocolo. Outro analista continua de fora.
     */
    public static function bloqueioParaGerir(User $user, PaeProtocolo $protocolo): ?string
    {
        return self::ehGestao($user) ? null : self::bloqueio($user, $protocolo);
    }

    /** O motivo, para a tela: quem nunca edita o PAE nao precisa dele. */
    public static function aviso(?User $user, PaeProtocolo $protocolo): ?string
    {
        return $user?->can('pae.protocolos.edit') ? self::bloqueio($user, $protocolo) : null;
    }
}
