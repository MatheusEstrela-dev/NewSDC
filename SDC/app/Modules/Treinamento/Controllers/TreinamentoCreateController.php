<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Decretacoes\Services\RedecService;
use App\Modules\Treinamento\Enums\CategoriaTreinamento;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Services\CatalogoService;
use App\Modules\Treinamento\Services\TreinamentoService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TreinamentoCreateController extends Controller
{
    public function __construct(
        private readonly TreinamentoService $treinamentoService,
        private readonly CatalogoService $catalogo
    ) {
    }

    public function __invoke(Request $request): Response
    {
        return Inertia::render('Treinamento/TreinamentoCreate', [
            'filterOptions' => [
                'tipos' => TipoTreinamento::toSelectArrayEscolhiveis(),
                'categorias' => CategoriaTreinamento::toSelectArray(),
            ],
            'publicos' => PublicoAlvo::toSelectArray(),
            'modoOptions' => ModoAcesso::toSelectArray(),
            'redecOptions' => RedecService::toSelectOptions(),
            'municipios' => $this->treinamentoService->municipiosDeMg(),
            'cursos' => $this->catalogo->opcoesAtivas(),
            // "Abrir curso" chega aqui com ?categoria=CURSO&tipo=EAD; valor invalido e ignorado.
            'padroes' => (object) array_filter([
                'categoria' => CategoriaTreinamento::tryFrom((string) $request->query('categoria'))?->value,
                'tipo' => TipoTreinamento::tryFrom((string) $request->query('tipo'))?->value,
            ]),
        ]);
    }
}
