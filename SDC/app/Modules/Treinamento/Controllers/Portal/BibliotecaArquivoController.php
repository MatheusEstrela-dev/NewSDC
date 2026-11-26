<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Enums\AcaoAcessoBiblioteca;
use App\Modules\Treinamento\Services\BibliotecaService;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BibliotecaArquivoController extends Controller
{
    public function __construct(private readonly BibliotecaService $biblioteca) {}

    public function visualizar(int $material): StreamedResponse
    {
        return $this->biblioteca->responderArquivo(Auth::guard('cidadao')->user(), $material, AcaoAcessoBiblioteca::VISUALIZACAO);
    }

    public function baixar(int $material): StreamedResponse
    {
        return $this->biblioteca->responderArquivo(Auth::guard('cidadao')->user(), $material, AcaoAcessoBiblioteca::DOWNLOAD);
    }

    public function capa(int $material): StreamedResponse
    {
        return $this->biblioteca->responderCapa(Auth::guard('cidadao')->user(), $material);
    }
}
