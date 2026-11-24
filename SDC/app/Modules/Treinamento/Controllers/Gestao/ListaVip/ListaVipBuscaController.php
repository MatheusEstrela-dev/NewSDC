<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Gestao\ListaVip;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Requests\Gestao\ListaVip\BuscarPessoasListaVipRequest;
use App\Modules\Treinamento\Services\ListaVip\ListaVipConsulta;
use Illuminate\Http\JsonResponse;

class ListaVipBuscaController extends Controller
{
    public function __construct(private readonly ListaVipConsulta $consulta) {}

    public function __invoke(BuscarPessoasListaVipRequest $request, Treinamento $treinamento): JsonResponse
    {
        return response()->json($this->consulta->buscarPessoas($treinamento, $request->termo()));
    }
}
