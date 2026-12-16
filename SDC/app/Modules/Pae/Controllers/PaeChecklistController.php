<?php

declare(strict_types=1);

namespace App\Modules\Pae\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Requests\SalvarChecklistRequest;
use App\Modules\Pae\Services\PaeChecklistService;
use App\Modules\Pae\Support\AcessoProtocolo;
use App\Modules\Pae\Support\AcompanhamentoProtocolo;
use App\Modules\Pae\Support\Checklist\EdicaoChecklist;
use App\Modules\Pae\Support\PastaProtocolo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pastas do checklist GMG 83 na lista do protocolo. */
final class PaeChecklistController extends Controller
{
    public function __construct(private readonly PaeChecklistService $checklist)
    {
    }

    public function show(Request $request, PaeProtocolo $paeProtocolo, PaeChecklistPasta $pasta): Response
    {
        $bloqueio = AcessoProtocolo::aviso($request->user(), $paeProtocolo) ?? EdicaoChecklist::bloqueio($paeProtocolo, $pasta);

        return Inertia::render('PaeChecklist', [
            'protocolo' => PastaProtocolo::props($paeProtocolo),
            'checklist' => [...$this->checklist->pasta($paeProtocolo, $pasta), 'bloqueio' => $bloqueio],
            'can_edit' => ($request->user()?->can('pae.protocolos.edit') ?? false)
                && $bloqueio === null && ! $request->boolean('readonly'),
            // Nas pastas em que o protocolo anda: a triagem, na entrada, e a conclusao da analise.
            'acompanhamento' => $pasta->consolidaPendencias() || ($pasta->ehTriagem() && $paeProtocolo->status->ehEntrada())
                ? AcompanhamentoProtocolo::de($paeProtocolo, $request->boolean('readonly') ? null : $request->user())
                : null,
        ]);
    }

    public function salvar(SalvarChecklistRequest $request, PaeProtocolo $paeProtocolo, PaeChecklistPasta $pasta): RedirectResponse
    {
        $this->checklist->salvar($paeProtocolo, $pasta, $request->validated('respostas'), $request->user());

        // Volta ao endereco de origem: ele traz os itens indicados pela proxima etapa (?itens=).
        return back(fallback: route('pae.protocolo.checklist.show', [$paeProtocolo, $pasta]))
            ->with('success', 'Checklist salvo.');
    }
}
