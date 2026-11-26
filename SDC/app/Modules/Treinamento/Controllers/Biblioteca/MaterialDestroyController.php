<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Biblioteca;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\MaterialBiblioteca;
use App\Modules\Treinamento\Services\BibliotecaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Retirada (exclusao logica) de material: o historico de acessos permanece. */
class MaterialDestroyController extends Controller
{
    public function __construct(private readonly BibliotecaService $biblioteca) {}

    public function __invoke(Request $request, MaterialBiblioteca $material): RedirectResponse
    {
        abort_unless($request->user()?->can(MaterialBiblioteca::PERMISSAO_GERENCIAR), 403);

        $this->biblioteca->retirar($material, (int) $request->user()->getKey());

        return back()->with('success', 'Material retirado da Biblioteca.');
    }
}
