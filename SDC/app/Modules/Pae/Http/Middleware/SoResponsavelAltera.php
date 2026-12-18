<?php

declare(strict_types=1);

namespace App\Modules\Pae\Http\Middleware;

use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\AcessoProtocolo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protocolo com analista: so ele grava. Com so a permissao de rota, qualquer um
 * que edita o PAE, gestao inclusive, mudava e aprovava o protocolo de outro.
 *
 * Vale para toda escrita dos grupos da tela e da API, entao rota nova ja nasce
 * protegida. Rota que pede permissao de gestao (atribuir o analista, decisao da
 * CEDEC) segue AcessoProtocolo::bloqueioParaGerir. Recusa antes de validar ou de
 * guardar arquivo; os servicos conferem de novo sob a trava (TravaProtocolo).
 */
final class SoResponsavelAltera
{
    public function handle(Request $request, Closure $next): Response
    {
        $protocolo = $request->isMethodSafe() ? null : $this->protocoloDaRota($request);
        $bloqueio = match (true) {
            $protocolo === null => null,
            $this->atoDeGestao($request) => AcessoProtocolo::bloqueioParaGerir($request->user(), $protocolo),
            default => AcessoProtocolo::bloqueio($request->user(), $protocolo),
        };

        if ($bloqueio === null) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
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

    /** A permissao que a rota pede (can:) diz se o ato e de gestao. */
    private function atoDeGestao(Request $request): bool
    {
        foreach ($request->route()?->gatherMiddleware() ?? [] as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')
                && in_array(substr($middleware, 4), AcessoProtocolo::PERMISSOES_DE_GESTAO, true)) {
                return true;
            }
        }

        return false;
    }
}
