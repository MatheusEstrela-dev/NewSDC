<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Biblioteca;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Requests\Biblioteca\MaterialStoreRequest;
use App\Modules\Treinamento\Services\BibliotecaService;
use Illuminate\Http\RedirectResponse;

/** Cadastro de material da Biblioteca. */
class MaterialStoreController extends Controller
{
    public function __construct(private readonly BibliotecaService $biblioteca) {}

    public function __invoke(MaterialStoreRequest $request): RedirectResponse
    {
        $this->biblioteca->criar(
            $request->safe()->except(['arquivo', 'capa']),
            $request->file('arquivo'),
            $request->file('capa'),
            (int) $request->user()->getKey(),
        );

        return back()->with('success', 'Material cadastrado na Biblioteca.');
    }
}
