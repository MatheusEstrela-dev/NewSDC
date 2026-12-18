<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support;

use App\Models\User;
use App\Modules\Pae\Models\PaeProtocolo;
use Illuminate\Validation\ValidationException;

/**
 * Primeira trava de toda escrita do PAE: sempre o protocolo, antes de
 * notificacao, anexo ou resposta. Ordem trocada entre dois servicos acaba em
 * deadlock, e conferir a etapa fora da trava decide sobre dado velho.
 *
 * Com $quem, confere tambem quem age, na linha ja travada: so o analista altera o
 * conteudo (AcessoProtocolo::bloqueio) e, com $gestao, a gestao tambem passa nos
 * seus atos (AcessoProtocolo::bloqueioParaGerir). Vale para a tela, a API e a
 * chamada direta ao servico, e a troca de analista com a tela aberta nao escapa.
 * Sem $quem ficam a maquina de estados e a rotina diaria, que nao agem por ninguem.
 */
final class TravaProtocolo
{
    public static function tomar(PaeProtocolo|int $protocolo, ?User $quem = null, bool $gestao = false): PaeProtocolo
    {
        $travado = PaeProtocolo::query()
            ->lockForUpdate()
            ->findOrFail($protocolo instanceof PaeProtocolo ? $protocolo->getKey() : $protocolo);

        $bloqueio = match (true) {
            $quem === null => null,
            $gestao => AcessoProtocolo::bloqueioParaGerir($quem, $travado),
            default => AcessoProtocolo::bloqueio($quem, $travado),
        };
        if ($bloqueio !== null) {
            throw ValidationException::withMessages(['protocolo' => $bloqueio]);
        }

        return $travado;
    }

    /** Para o que nao pode mudar em protocolo arquivado, que fica so para consulta. */
    public static function tomarAtivo(PaeProtocolo|int $protocolo, ?User $quem = null, bool $gestao = false): PaeProtocolo
    {
        $travado = self::tomar($protocolo, $quem, $gestao);
        if ($travado->arquivado) {
            throw ValidationException::withMessages([
                'protocolo' => ProcessoPae::avisoDeHistorico($travado) ?? 'Protocolo arquivado: desarquive antes de alterar.',
            ]);
        }

        return $travado;
    }
}
