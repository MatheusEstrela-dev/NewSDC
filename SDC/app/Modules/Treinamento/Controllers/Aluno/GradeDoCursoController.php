<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Aluno;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Support\GradeDoCurso;
use App\Modules\Treinamento\Support\VisibilidadeDoCurso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Grade e cronograma do curso para quem ainda nao se inscreveu (so leitura). */
class GradeDoCursoController extends Controller
{
    public function __invoke(Request $request, Treinamento $treinamento): JsonResponse
    {
        // Curso nao publicado, fora do EAD ou invisivel para a pessoa: 404, sem revelar que existe.
        abort_unless($treinamento->isEad() && $treinamento->publicado_em !== null, 404);
        VisibilidadeDoCurso::exigir($treinamento, $request->user());

        return response()->json(GradeDoCurso::de($treinamento));
    }
}
