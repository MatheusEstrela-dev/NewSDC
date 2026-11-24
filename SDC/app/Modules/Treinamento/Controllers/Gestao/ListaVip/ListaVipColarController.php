<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Gestao\ListaVip;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Requests\Gestao\ListaVip\ColarCpfsListaVipRequest;
use App\Modules\Treinamento\Services\ListaVip\ListaVipComandos;
use Illuminate\Http\JsonResponse;

class ListaVipColarController extends Controller
{
    public function __construct(private readonly ListaVipComandos $comandos) {}

    public function __invoke(ColarCpfsListaVipRequest $request, Treinamento $treinamento): JsonResponse
    {
        return response()->json(
            $this->comandos->colarCpfs($treinamento, (string) $request->validated('cpfs'), $request->user())
        );
    }
}
