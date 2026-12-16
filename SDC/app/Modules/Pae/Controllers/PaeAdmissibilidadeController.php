<?php

declare(strict_types=1);

namespace App\Modules\Pae\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Municipio;
use App\Modules\Pae\DTOs\IdentificacaoPaeDTO;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Requests\DecidirAdmissibilidadeRequest;
use App\Modules\Pae\Requests\IdentificarPaeRequest;
use App\Modules\Pae\Requests\SalvarMunicipiosRequest;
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
        return response()->json([
            'admissibilidade' => $this->admissibilidade->resumo($paeProtocolo),
            'municipios_disponiveis' => Municipio::catalogo(),
        ]);
    }

    public function identificar(IdentificarPaeRequest $request, PaeProtocolo $paeProtocolo): RedirectResponse
    {
        $this->admissibilidade->identificar($paeProtocolo, IdentificacaoPaeDTO::fromArray($request->validated()), $request->user());

        return back()->with('success', 'Informações básicas salvas.');
    }

    public function completarIdentificacao(IdentificarPaeRequest $request, PaeProtocolo $paeProtocolo): RedirectResponse
    {
        $preencheu = $this->admissibilidade->completarIdentificacao($paeProtocolo, IdentificacaoPaeDTO::fromArray($request->validated()), $request->user());

        return $preencheu
            ? back()->with('success', 'Informações básicas completadas com os dados do PDF. O que já estava preenchido não mudou.')
            : back()->with('info', 'As informações básicas já estavam preenchidas: nada mudou.');
    }

    public function salvar(SalvarMunicipiosRequest $request, PaeProtocolo $paeProtocolo): RedirectResponse
    {
        $this->admissibilidade->salvarTriagem($paeProtocolo, $request->validated('municipios'), $request->user());

        return back()->with('success', 'Municípios da ZAS e da ZSS atualizados.');
    }

    public function salvarMunicipiosLegados(SalvarMunicipiosRequest $request, PaeProtocolo $paeProtocolo): RedirectResponse
    {
        $this->admissibilidade->salvarMunicipiosLegados(
            $paeProtocolo, $request->validated('municipios'), $request->user(),
        );

        return back()->with('success', 'Municípios ZAS/ZSS confirmados e pendências conciliadas.');
    }

    public function decidir(DecidirAdmissibilidadeRequest $request, PaeProtocolo $paeProtocolo): RedirectResponse
    {
        $this->admissibilidade->decidir($paeProtocolo, $request->validated(), $request->user());

        return back()->with('success', 'Decisão de admissibilidade registrada.');
    }
}
