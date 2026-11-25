<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Decretacoes\Services\RedecService;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Resources\TreinamentoResource;
use App\Modules\Treinamento\Services\PastaService;
use App\Modules\Treinamento\Services\TreinamentoService;
use Inertia\Inertia;
use Inertia\Response;

class TreinamentoEditController extends Controller
{
    public function __construct(
        private readonly TreinamentoService $treinamentoService,
        private readonly PastaService $pastas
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
                'modalidades' => ModalidadeTreinamento::toSelectArrayEscolhiveis($treinamento->modalidade),
                'tipos' => TipoTreinamento::toSelectArray(),
            ],
            'publicos' => PublicoAlvo::toSelectArray(),
            'modoOptions' => ModoAcesso::toSelectArray(),
            'redecOptions' => RedecService::toSelectOptions(),
            'municipios' => $this->treinamentoService->municipiosDeMg(),
            'pastas' => $this->pastas->opcoes((int) $treinamento->pasta_id),
            'lista_vip_total' => $treinamento->listaVip()->count(),
        ]);
    }
}
