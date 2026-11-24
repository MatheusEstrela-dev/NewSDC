<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Decretacoes\Services\RedecService;
use App\Modules\Treinamento\Enums\CategoriaTreinamento;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Resources\TreinamentoResource;
use App\Modules\Treinamento\Services\CatalogoService;
use App\Modules\Treinamento\Services\TreinamentoService;
use Inertia\Inertia;
use Inertia\Response;

class TreinamentoEditController extends Controller
{
    public function __construct(
        private readonly TreinamentoService $treinamentoService,
        private readonly CatalogoService $catalogo
    ) {
    }

    public function __invoke(int $id): Response
    {
        $treinamento = $this->treinamentoService->findById($id);

        if (!$treinamento) {
            abort(404, 'Treinamento nao encontrado');
        }

        return Inertia::render('Treinamento/TreinamentoEdit', [
            'treinamento' => (new TreinamentoResource($treinamento))->resolve(),
            'filterOptions' => [
                'tipos' => TipoTreinamento::toSelectArrayEscolhiveis($treinamento->tipo),
                'categorias' => CategoriaTreinamento::toSelectArray(),
            ],
            'publicos' => PublicoAlvo::toSelectArray(),
            'modoOptions' => ModoAcesso::toSelectArray(),
            'redecOptions' => RedecService::toSelectOptions(),
            'municipios' => $this->treinamentoService->municipiosDeMg(),
            'cursos' => $this->catalogo->opcoesAtivas($treinamento->curso_id),
            'lista_vip_total' => $treinamento->listaVip()->count(),
        ]);
    }
}
