<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor\Prova;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Prova;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Requests\Professor\Prova\SalvarQuestoesEmLoteRequest;
use App\Modules\Treinamento\Services\ProvaConteudoService;
use Illuminate\Http\JsonResponse;

/** Grava as questoes conferidas na previa do "Importar de PDF ou Word": todas ou nenhuma. */
class QuestoesEmLoteController extends Controller
{
    public function __construct(private readonly ProvaConteudoService $conteudo) {}

    public function __invoke(SalvarQuestoesEmLoteRequest $request, Treinamento $treinamento, Prova $prova): JsonResponse
    {
        $this->conteudo->garantirDoCurso($treinamento, $prova);

        return response()->json(['criadas' => $this->conteudo->criarQuestoes($prova, $request->validated('questoes'))], 201);
    }
}
