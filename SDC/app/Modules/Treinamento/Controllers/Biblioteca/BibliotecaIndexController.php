<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Biblioteca;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\MaterialBiblioteca;
use App\Modules\Treinamento\Resources\MaterialBibliotecaResource;
use App\Modules\Treinamento\Services\BibliotecaService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BibliotecaIndexController extends Controller
{
    public function __construct(private readonly BibliotecaService $biblioteca) {}

    public function __invoke(Request $request): Response
    {
        $usuario = $request->user();

        return Inertia::render('Treinamento/Biblioteca/Index', [
            'biblioteca' => MaterialBibliotecaResource::pagina(
                $this->biblioteca->visiveisPara($usuario)->get(),
                'sdc',
                $usuario->can(MaterialBiblioteca::PERMISSAO_GERENCIAR),
                $usuario->can('treinamento.indicadores.view') ? route('treinamentos.indicadores').'#biblioteca' : null,
            ),
        ]);
    }
}
