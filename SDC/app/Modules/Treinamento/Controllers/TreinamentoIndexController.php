<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Resources\TreinamentoListResource;
use App\Modules\Treinamento\Services\TreinamentoService;
use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TreinamentoIndexController extends Controller
{
    public function __construct(
        private readonly TreinamentoService $treinamentoService
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $filters = $request->only(['search', 'status', 'modalidade', 'tipo']);
        $treinamentos = $this->treinamentoService->list($filters, 15, $request->user());
        $statistics = $this->treinamentoService->getStatistics($request->user());

        return Inertia::render('Treinamento/TreinamentoIndex', [
            'treinamentos' => TreinamentoListResource::collection($treinamentos->withPath($request->url())),
            'statistics' => $statistics,
            'filters' => $filters,
            'filterOptions' => [
                'status' => StatusTreinamento::toSelectArray(),
                'modalidades' => ModalidadeTreinamento::toSelectArray(),
                'tipos' => TipoTreinamento::toSelectArray(),
            ],
        ]);
    }
}
