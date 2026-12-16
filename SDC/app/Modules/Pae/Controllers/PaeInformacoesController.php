<?php

declare(strict_types=1);

namespace App\Modules\Pae\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Municipio;
use App\Modules\Pae\DTOs\IdentificacaoPaeDTO;
use App\Modules\Pae\Enums\MetodoConstrutivo;
use App\Modules\Pae\Enums\NivelEmergencia;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\AcessoProtocolo;
use App\Modules\Pae\Support\EdicaoInformacoes;
use App\Modules\Pae\Support\PastaProtocolo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Informacoes basicas do protocolo (empreendedor, barragem e contatos). Quem grava e PaeAdmissibilidadeController. */
final class PaeInformacoesController extends Controller
{
    public function __invoke(Request $request, PaeProtocolo $paeProtocolo): Response
    {
        $bloqueio = AcessoProtocolo::aviso($request->user(), $paeProtocolo) ?? EdicaoInformacoes::bloqueio($paeProtocolo);

        return Inertia::render('PaeInformacoes', [
            'protocolo' => PastaProtocolo::props($paeProtocolo),
            'informacoes' => $paeProtocolo->only(IdentificacaoPaeDTO::campos()),
            'opcoes' => [
                'municipio_id' => Municipio::catalogo()->map(static fn (array $m): array => ['value' => $m['id'], 'label' => "{$m['nome']} / {$m['uf']}"]),
                'metodo_construtivo' => MetodoConstrutivo::opcoes(),
                'nivel_emergencia' => NivelEmergencia::opcoes(),
            ],
            'bloqueio' => $bloqueio,
            'can_edit' => ($request->user()?->can('pae.protocolos.edit') ?? false)
                && $bloqueio === null && ! $request->boolean('readonly'),
        ]);
    }
}
