<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support;

use App\Modules\Pae\Models\PaeProtocolo;
use Illuminate\Validation\ValidationException;

/**
 * Primeira trava de toda escrita do PAE: sempre o protocolo, antes de
 * notificacao, anexo ou resposta. Ordem trocada entre dois servicos acaba em
 * deadlock, e conferir a etapa fora da trava decide sobre dado velho.
 */
final class TravaProtocolo
{
    public static function tomar(PaeProtocolo|int $protocolo): PaeProtocolo
    {
        return PaeProtocolo::query()
            ->lockForUpdate()
            ->findOrFail($protocolo instanceof PaeProtocolo ? $protocolo->getKey() : $protocolo);
    }

    /** Para o que nao pode mudar em protocolo arquivado, que fica so para consulta. */
    public static function tomarAtivo(PaeProtocolo|int $protocolo): PaeProtocolo
    {
        $travado = self::tomar($protocolo);
        if ($travado->arquivado) {
            throw ValidationException::withMessages([
                'protocolo' => ProcessoPae::avisoDeHistorico($travado) ?? 'Protocolo arquivado: desarquive antes de alterar.',
            ]);
        }

        return $travado;
    }
}
