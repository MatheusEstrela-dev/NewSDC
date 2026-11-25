<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Resources\InscricaoResource;
use App\Modules\Treinamento\Services\InscricaoService;
use App\Modules\Treinamento\Support\VisibilidadeDoCurso;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InscricaoIndexController extends Controller
{
    public function __construct(
        private readonly InscricaoService $inscricaoService
    ) {
    }

    public function __invoke(Request $request, Treinamento $treinamento): Response
    {
        VisibilidadeDoCurso::exigir($treinamento, $request->user());

        $filters = $request->only(['status']);
        $inscricoes = $this->inscricaoService->listPorTreinamento($treinamento->id, $filters, 15);

        // Frequencia da pagina em lote (2 consultas), em vez de 3 por inscricao.
        Inscricao::precarregarFrequencia($inscricoes->getCollection(), $treinamento);
        $modulos = $treinamento->modulos;

        return Inertia::render('Treinamento/Inscricoes/Index', [
            'treinamento' => [
                'id' => $treinamento->id,
                'titulo' => $treinamento->titulo,
                'curso_id' => $treinamento->curso_id,
                'presenca_liberada' => (bool) $treinamento->presenca_liberada,
                'usa_controle_presenca' => $treinamento->usaControleDePresenca(),
                'modulos' => $modulos->map(fn ($m) => [
                    'id' => $m->id,
                    'titulo' => $m->titulo,
                ]),
            ],
            'inscricoes' => InscricaoResource::collection($inscricoes->withPath($request->url())),
            'filters' => $filters,
            'filterOptions' => [
                'status' => StatusInscricao::toSelectArray(),
            ],
        ]);
    }
}
