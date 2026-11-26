<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Biblioteca;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Enums\AcaoAcessoBiblioteca;
use App\Modules\Treinamento\Services\BibliotecaService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BibliotecaArquivoController extends Controller
{
    public function __construct(private readonly BibliotecaService $biblioteca) {}

    public function visualizar(Request $request, int $material): StreamedResponse
    {
        return $this->biblioteca->responderArquivo($request->user(), $material, AcaoAcessoBiblioteca::VISUALIZACAO);
    }

    public function baixar(Request $request, int $material): StreamedResponse
    {
        return $this->biblioteca->responderArquivo($request->user(), $material, AcaoAcessoBiblioteca::DOWNLOAD);
    }

    public function capa(Request $request, int $material): StreamedResponse
    {
        return $this->biblioteca->responderCapa($request->user(), $material);
    }
}
