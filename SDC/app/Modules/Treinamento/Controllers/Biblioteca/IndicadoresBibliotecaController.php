<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Biblioteca;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Enums\TipoMaterial;
use App\Modules\Treinamento\Models\MaterialBiblioteca;
use App\Modules\Treinamento\Requests\Biblioteca\IndicadoresBibliotecaRequest;
use App\Modules\Treinamento\Services\IndicadoresBibliotecaService;
use Inertia\Inertia;
use Inertia\Response;

/** Painel de indicadores da Biblioteca (permissao de gerenciar, na rota). */
class IndicadoresBibliotecaController extends Controller
{
    public function __construct(private readonly IndicadoresBibliotecaService $indicadores) {}

    public function __invoke(IndicadoresBibliotecaRequest $request): Response
    {
        $filtros = $request->filtros();

        return Inertia::render('Treinamento/Biblioteca/Indicadores', [
            'indicadores' => $this->indicadores->resumo($filtros),
            'filtros' => [
                'de' => $filtros['de'] ?? '',
                'ate' => $filtros['ate'] ?? '',
                'tipo' => $filtros['tipo'] ?? '',
                'material_id' => $filtros['material_id'] ?? null,
            ],
            'tipos' => TipoMaterial::toSelectArray(),
            // Inclui retirados: o historico deles continua nos indicadores.
            'materiais' => MaterialBiblioteca::withTrashed()->orderBy('titulo')->get(['id', 'titulo', 'deleted_at'])
                ->map(fn (MaterialBiblioteca $m) => [
                    'id' => $m->id,
                    'titulo' => $m->titulo.($m->trashed() ? ' (retirado)' : ''),
                ])->values()->all(),
            'url_csv' => route('treinamentos.biblioteca.indicadores.csv', $filtros),
        ]);
    }
}
