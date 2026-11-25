<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Decretacoes\Services\RedecService;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Services\PastaService;
use App\Modules\Treinamento\Services\TreinamentoService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TreinamentoCreateController extends Controller
{
    public function __construct(
        private readonly TreinamentoService $treinamentoService,
        private readonly PastaService $pastas
    ) {
    }

    public function __invoke(Request $request): Response
    {
        return Inertia::render('Treinamento/TreinamentoCreate', [
            'filterOptions' => [
                'modalidades' => ModalidadeTreinamento::toSelectArrayEscolhiveis(),
                'tipos' => TipoTreinamento::toSelectArray(),
            ],
            'publicos' => PublicoAlvo::toSelectArray(),
            'modoOptions' => ModoAcesso::toSelectArray(),
            'redecOptions' => RedecService::toSelectOptions(),
            'municipios' => $this->treinamentoService->municipiosDeMg(),
            'pastas' => $this->pastas->opcoes(),
            // "Abrir curso" chega aqui com ?tipo=CURSO&modalidade=EAD; valor invalido e ignorado.
            'padroes' => (object) array_filter([
                'tipo' => TipoTreinamento::tryFrom((string) $request->query('tipo'))?->value,
                'modalidade' => ModalidadeTreinamento::tryFrom((string) $request->query('modalidade'))?->value,
            ]),
        ]);
    }
}
