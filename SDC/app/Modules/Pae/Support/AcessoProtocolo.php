<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support;

use App\Models\User;
use App\Modules\Pae\Models\PaeProtocolo;

/**
 * Quem alcanca cada protocolo, alem da permissao da rota. A gestao alcanca todos.
 * O analista altera so o que esta com ele. Sem analista ainda nao ha responsavel:
 * a triagem vem antes da atribuicao e segue aberta a quem edita o PAE.
 */
final class AcessoProtocolo
{
    // Codigo e nome do cargo: hasAnyRole aceita os dois, e ha cargo antigo sem codigo.
    private const GESTAO = ['super-admin', 'Desenvolvedor', 'admin', 'Administrador', 'manager', 'Gestor'];

    private const CONSULTA_GERAL = ['viewer', 'Visualizador'];

    /** Cargo de gestao, ou quem recebeu a permissao de decidir pela CEDEC. */
    public static function ehGestao(User $user): bool
    {
        return $user->hasAnyRole(self::GESTAO) || $user->can('pae.protocolos.validar');
    }

    public static function veTodos(User $user): bool
    {
        return self::ehGestao($user) || $user->hasAnyRole(self::CONSULTA_GERAL);
    }

    /** Motivo pelo qual o usuario so consulta este protocolo; null quando pode alterar. */
    public static function bloqueio(User $user, PaeProtocolo $protocolo): ?string
    {
        $responsavel = $protocolo->analista_atual_id;
        if ($responsavel === null || (int) $responsavel === (int) $user->id || self::ehGestao($user)) {
            return null;
        }

        $nome = $protocolo->loadMissing('analistaAtual:id,name')->analistaAtual?->name ?? 'outro analista';

        return "Protocolo com {$nome}: só essa pessoa e a gestão podem alterar.";
    }

    /** O mesmo motivo, para a tela: quem nunca edita o PAE nao precisa dele. */
    public static function aviso(?User $user, PaeProtocolo $protocolo): ?string
    {
        return $user?->can('pae.protocolos.edit') ? self::bloqueio($user, $protocolo) : null;
    }
}
