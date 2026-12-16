<?php

declare(strict_types=1);

namespace App\Modules\Pae\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pae\DTOs\PaeAnexoDTO;
use App\Modules\Pae\Enums\CategoriaAnexo;
use App\Modules\Pae\Models\PaeAnexo;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Requests\StorePaeAnexoRequest;
use App\Modules\Pae\Services\PaeAnexoService;
use App\Modules\Pae\Services\PaeLeituraPdfService;
use App\Modules\Pae\Support\AcessoProtocolo;
use App\Modules\Pae\Support\EdicaoAnexos;
use App\Modules\Pae\Support\PastaProtocolo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Anexos do protocolo. O vinculo anexo-protocolo e conferido pela rota (scopeBindings). */
final class PaeAnexoController extends Controller
{
    public function __construct(private readonly PaeAnexoService $anexos)
    {
    }

    public function index(Request $request, PaeProtocolo $paeProtocolo): Response
    {
        $deOutroAnalista = AcessoProtocolo::aviso($request->user(), $paeProtocolo);
        $bloqueioEnvio = $deOutroAnalista ?? EdicaoAnexos::bloqueioEnvio($paeProtocolo);
        $podeEditar = ($request->user()?->can('pae.protocolos.edit') ?? false) && ! $request->boolean('readonly');

        return Inertia::render('PaeAnexos', [
            'protocolo' => PastaProtocolo::props($paeProtocolo),
            ...$this->anexos->paraTela($paeProtocolo),
            'categorias' => CategoriaAnexo::opcoes(),
            'bloqueio' => $bloqueioEnvio,
            'pode_enviar' => $podeEditar && $bloqueioEnvio === null,
            'pode_remover' => $podeEditar && $deOutroAnalista === null && EdicaoAnexos::bloqueioRemocao($paeProtocolo) === null,
        ]);
    }

    public function store(StorePaeAnexoRequest $request, PaeProtocolo $paeProtocolo): RedirectResponse
    {
        $this->anexos->enviar($paeProtocolo, PaeAnexoDTO::fromArray($request->validated()), $request->user());

        return back()->with('success', 'Anexo salvo.');
    }

    public function destroy(Request $request, PaeProtocolo $paeProtocolo, PaeAnexo $paeAnexo): RedirectResponse
    {
        $this->anexos->remover($paeProtocolo, $paeAnexo, $request->user());

        return back()->with('success', 'Anexo removido.');
    }

    public function download(PaeProtocolo $paeProtocolo, PaeAnexo $paeAnexo): StreamedResponse
    {
        return $this->anexos->baixar($paeAnexo);
    }

    public function visualizar(PaeProtocolo $paeProtocolo, PaeAnexo $paeAnexo): StreamedResponse
    {
        return $this->anexos->visualizar($paeAnexo);
    }

    /** Sugestoes de identificacao lidas do PDF; nada e gravado. */
    public function leitura(PaeProtocolo $paeProtocolo, PaeAnexo $paeAnexo, PaeLeituraPdfService $leitura): JsonResponse
    {
        return response()->json($leitura->lerAnexo($paeAnexo));
    }
}
