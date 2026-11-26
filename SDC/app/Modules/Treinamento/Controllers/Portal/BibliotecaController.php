<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Resources\MaterialBibliotecaResource;
use App\Modules\Treinamento\Services\BibliotecaService;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class BibliotecaController extends Controller
{
    public function __construct(private readonly BibliotecaService $biblioteca) {}

    public function __invoke(): Response
    {
        $cidadao = Auth::guard('cidadao')->user();

        return Inertia::render('Treinamento/Portal/Biblioteca', [
            'biblioteca' => MaterialBibliotecaResource::pagina(
                $this->biblioteca->visiveisPara($cidadao)->get(),
                'portal',
                false,
            ),
        ]);
    }
}
