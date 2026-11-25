<?php

declare(strict_types=1);

namespace App\Modules\Pae\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Requests\SalvarChecklistRequest;
use App\Modules\Pae\Services\PaeChecklistService;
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
        return Inertia::render('PaeChecklist', [
            'protocolo' => PastaProtocolo::props($paeProtocolo),
            'checklist' => $this->checklist->pasta($paeProtocolo, $pasta),
            'can_edit' => ($request->user()?->can('pae.protocolos.edit') ?? false)
                && ! $paeProtocolo->arquivado && ! $request->boolean('readonly'),
        ]);
    }

    public function salvar(SalvarChecklistRequest $request, PaeProtocolo $paeProtocolo, PaeChecklistPasta $pasta): RedirectResponse
    {
        $this->checklist->salvar($paeProtocolo, $pasta, $request->validated('respostas'), $request->user());

        return redirect()->route('pae.protocolo.checklist.show', [$paeProtocolo, $pasta])
            ->with('success', 'Checklist salvo.');
    }
}
