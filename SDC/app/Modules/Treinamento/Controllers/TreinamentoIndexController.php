<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Resources\TreinamentoListResource;
use App\Modules\Treinamento\Services\BibliotecaService;
use App\Modules\Treinamento\Services\PastaService;
use App\Modules\Treinamento\Services\TreinamentoService;
use App\Modules\Treinamento\Support\CartoesDaGestao;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TreinamentoIndexController extends Controller
{
    public function __construct(
        private readonly TreinamentoService $treinamentoService,
        private readonly PastaService $pastas,
        private readonly BibliotecaService $biblioteca,
        private readonly CartoesDaGestao $cartoes,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $usuario = $request->user();
        $filters = $request->only(['search', 'status', 'modalidade', 'tipo']);
        $pasta = $this->pastas->daRequisicao($request->query('pasta'));

        $treinamentos = $this->treinamentoService->list([...$filters, 'pasta_id' => $pasta?->id], 15, $usuario);
        // Antes do Resource: a colecao do paginador vira resources quando ele e embrulhado.
        $cartoes = $this->cartoes->paraLista($treinamentos->getCollection(), $usuario);
        $statistics = $this->treinamentoService->getStatistics($usuario, $pasta?->id);

        // Totais dos chips: no escopo da pessoa, sem o filtro de pasta (cada chip conta a sua).
        $totais = $this->pastas->comBiblioteca(
            $this->pastas->totais($this->treinamentoService->escopo($usuario)),
            $this->biblioteca->totalNaPastaPara($usuario),
        );

        return Inertia::render('Treinamento/TreinamentoIndex', [
            'treinamentos' => TreinamentoListResource::collection($treinamentos->withPath($request->url())),
            'cartoes' => (object) $cartoes,
            'pastas' => $this->pastas->chips($totais, $pasta),
            'statistics' => $statistics,
            'filters' => [...$filters, 'pasta' => $pasta?->chave],
            'filterOptions' => [
                'status' => StatusTreinamento::toSelectArray(),
                'modalidades' => ModalidadeTreinamento::toSelectArray(),
                'tipos' => TipoTreinamento::toSelectArray(),
            ],
            // Abrir curso e so de quem ja cria treinamento (admin); o backend recusa os demais.
            'pode_abrir' => (bool) $usuario->can('treinamento.cursos.create'),
            // Gestao do curso e a troca da capa sao de quem administra cursos.
            'pode_gestao' => (bool) $usuario->can('treinamento.gestor.acessar'),
            'pode_editar_capa' => (bool) $usuario->can('treinamento.cursos.edit'),
        ]);
    }
}
