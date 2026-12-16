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
use App\Modules\Pae\Support\AcompanhamentoProtocolo;
use App\Modules\Pae\Support\EdicaoInformacoes;
use App\Modules\Pae\Support\PastaProtocolo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Informacoes basicas do protocolo: empreendedor, barragem, contatos e municipios da
 * ZAS e da ZSS. Quem grava e PaeAdmissibilidadeController.
 */
final class PaeInformacoesController extends Controller
{
    public function __invoke(Request $request, PaeProtocolo $paeProtocolo): Response
    {
        $acesso = AcessoProtocolo::aviso($request->user(), $paeProtocolo);
        $bloqueio = $acesso ?? EdicaoInformacoes::bloqueio($paeProtocolo);
        $podeAlterar = ($request->user()?->can('pae.protocolos.edit') ?? false)
            && $acesso === null && ! $request->boolean('readonly');

        return Inertia::render('PaeInformacoes', [
            'protocolo' => PastaProtocolo::props($paeProtocolo),
            'informacoes' => $paeProtocolo->only(IdentificacaoPaeDTO::campos()),
            'opcoes' => [
                'municipio_id' => Municipio::catalogo()->map(static fn (array $m): array => ['value' => $m['id'], 'label' => "{$m['nome']} / {$m['uf']}"]),
                'metodo_construtivo' => MetodoConstrutivo::opcoes(),
                'nivel_emergencia' => NivelEmergencia::opcoes(),
            ],
            'bloqueio' => $bloqueio,
            'can_edit' => $podeAlterar && $bloqueio === null,
            'municipios' => [
                'lista' => $paeProtocolo->municipiosImpactados()->get(['municipio_id', 'na_zas', 'na_zss']),
                'pode_editar' => $podeAlterar && EdicaoInformacoes::aceitaMunicipios($paeProtocolo),
                'regulariza' => ! $paeProtocolo->status->emTriagem(),
            ],
            'acompanhamento' => $paeProtocolo->status->ehEntrada()
                ? AcompanhamentoProtocolo::de($paeProtocolo, $request->boolean('readonly') ? null : $request->user())
                : null,
        ]);
    }
}
