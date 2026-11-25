<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Requests\PastaStoreRequest;
use App\Modules\Treinamento\Services\PastaService;
use Illuminate\Http\JsonResponse;

/** Cadastro rapido de pasta, chamado por JSON pelo formulario da capacitacao. */
class PastaStoreController extends Controller
{
    public function __construct(private readonly PastaService $pastas) {}

    public function __invoke(PastaStoreRequest $request): JsonResponse
    {
        try {
            $pasta = $this->pastas->criar(
                $request->validated('nome'),
                $request->validated('descricao'),
                (int) $request->user()->getKey(),
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['nome' => [$e->getMessage()]]], 422);
        }

        return response()->json(['data' => PastaService::opcao($pasta)], 201);
    }
}
