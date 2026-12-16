<?php

declare(strict_types=1);

namespace App\Modules\Pae\Http\Middleware;

use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\AcessoProtocolo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protocolo com analista: so ele e a gestao gravam. Com so a permissao de rota, um
 * analista editava e aprovava o protocolo de outro trocando o id no endereco.
 *
 * Vale para toda escrita do grupo, entao rota nova ja nasce protegida. A API de
 * notificacoes fica fora: quem integra nao e o analista do protocolo.
 */
final class SoResponsavelAltera
{
    public function handle(Request $request, Closure $next): Response
    {
        $protocolo = $request->isMethodSafe() ? null : $this->protocoloDaRota($request);
        $bloqueio = $protocolo === null ? null : AcessoProtocolo::bloqueio($request->user(), $protocolo);

        if ($bloqueio === null) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(Response::HTTP_FORBIDDEN, $bloqueio);
        }

        return back()->withErrors(['protocolo' => $bloqueio]);
    }

    private function protocoloDaRota(Request $request): ?PaeProtocolo
    {
        return $request->route('paeProtocolo')
            ?? $request->route('paeNotificacao')?->analise?->protocolo
            ?? $request->route('paeComunicacao')?->protocolo;
    }
}
