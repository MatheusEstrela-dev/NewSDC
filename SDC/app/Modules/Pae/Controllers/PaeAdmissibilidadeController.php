<?php

declare(strict_types=1);

namespace App\Modules\Pae\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pae\DTOs\IdentificacaoPaeDTO;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Requests\DecidirAdmissibilidadeRequest;
use App\Modules\Pae\Requests\IdentificarPaeRequest;
use App\Modules\Pae\Services\PaeAdmissibilidadeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

final class PaeAdmissibilidadeController extends Controller
{
    public function __construct(private readonly PaeAdmissibilidadeService $admissibilidade)
    {
    }

    public function show(PaeProtocolo $paeProtocolo): JsonResponse
    {
        return response()->json(['admissibilidade' => $this->admissibilidade->resumo($paeProtocolo)]);
    }

    public function identificar(IdentificarPaeRequest $request, PaeProtocolo $paeProtocolo): RedirectResponse
    {
        $dados = $request->safe()->except('municipios');
        $this->admissibilidade->identificar(
            $paeProtocolo, $dados === [] ? null : IdentificacaoPaeDTO::fromArray($dados), $request->user(), $request->validated('municipios'),
        );

        return back()->with('success', 'Informações básicas salvas.');
    }

    public function completarIdentificacao(IdentificarPaeRequest $request, PaeProtocolo $paeProtocolo): RedirectResponse
    {
        $preencheu = $this->admissibilidade->completarIdentificacao($paeProtocolo, IdentificacaoPaeDTO::fromArray($request->validated()), $request->user());

        return $preencheu
            ? back()->with('success', 'Informações básicas completadas com os dados do PDF. O que já estava preenchido não mudou.')
            : back()->with('info', 'As informações básicas já estavam preenchidas: nada mudou.');
    }

    public function decidir(DecidirAdmissibilidadeRequest $request, PaeProtocolo $paeProtocolo): RedirectResponse
    {
        $decisao = $this->admissibilidade->decidir($paeProtocolo, $request->validated(), $request->user());
        $analista = $paeProtocolo->fresh()->analistaAtual?->name;

        return back()->with('success', match ($decisao->tipo) {
            'admitido' => $analista ? "Protocolo admitido e atribuído a {$analista}." : 'Protocolo admitido.',
            'correcao_solicitada' => 'Correção solicitada.',
            default => 'Protocolo reprovado sumariamente.',
        });
    }
}
