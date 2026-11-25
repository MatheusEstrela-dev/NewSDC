<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\Curso\ListasDoCurso;
use App\Modules\Treinamento\Support\VisibilidadeDoCurso;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CertificadoIndexController extends Controller
{
    public function __construct(
        private readonly ListasDoCurso $listas
    ) {
    }

    public function __invoke(Request $request, Treinamento $treinamento): Response
    {
        VisibilidadeDoCurso::exigir($treinamento, $request->user());

        return Inertia::render('Treinamento/Certificados/Index', [
            'treinamento' => [
                'id' => $treinamento->id,
                'titulo' => $treinamento->titulo,
            ],
            'certificados' => $this->listas->certificados($treinamento),
        ]);
    }
}
