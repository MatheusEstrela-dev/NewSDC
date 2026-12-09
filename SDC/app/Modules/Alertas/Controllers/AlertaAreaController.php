<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Alertas\Requests\PreviaAreaRequest;
use App\Modules\Alertas\Services\AreaDoAlerta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use RuntimeException;

class AlertaAreaController extends Controller
{
    public function __construct(
        private readonly AreaDoAlerta $area,
    ) {
    }

    /**
     * Previa da area: o operador ve o contorno e os municipios antes de
     * escrever a mensagem. Nada e gravado; o arquivo morre com o request.
     */
    public function previa(PreviaAreaRequest $request): Response|JsonResponse
    {
        try {
            $previa = $this->area->previaDeArquivo($request->file('arquivo')->getRealPath());
        } catch (RuntimeException $e) {
            // Erro de conteudo (KML sem geometria, KMZ sem KML, acima do
            // limite): a mensagem do extrator ja e legivel para o operador.
            return response()->json(['errors' => ['arquivo' => [$e->getMessage()]]], 422);
        }

        // JSON ja montado pelo Postgres: repassar o texto evita decodificar e
        // reencodar centenas de contornos so para atravessar o PHP.
        return response($previa, 200, ['Content-Type' => 'application/json']);
    }
}
