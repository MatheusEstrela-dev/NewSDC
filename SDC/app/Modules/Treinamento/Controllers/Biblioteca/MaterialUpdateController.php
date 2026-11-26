<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Biblioteca;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\MaterialBiblioteca;
use App\Modules\Treinamento\Requests\Biblioteca\MaterialUpdateRequest;
use App\Modules\Treinamento\Services\BibliotecaService;
use Illuminate\Http\RedirectResponse;

/** Edicao de material da Biblioteca (arquivo e capa opcionais). */
class MaterialUpdateController extends Controller
{
    public function __construct(private readonly BibliotecaService $biblioteca) {}

    public function __invoke(MaterialUpdateRequest $request, MaterialBiblioteca $material): RedirectResponse
    {
        $this->biblioteca->atualizar(
            $material,
            $request->safe()->except(['arquivo', 'capa', 'remover_capa']),
            $request->file('arquivo'),
            $request->file('capa'),
            $request->boolean('remover_capa'),
            (int) $request->user()->getKey(),
        );

        return back()->with('success', 'Material atualizado.');
    }
}
