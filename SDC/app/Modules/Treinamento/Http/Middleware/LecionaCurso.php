<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Http\Middleware;

use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\ProfessorService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Area do curso: admin (treinamento.cursos.edit) ou professor designado (so no EAD).
 *
 * `leciona.curso` (parte "sala") cobre o que so existe no EAD: alunos, provas, correcoes,
 * previa, capa e o publicar do conteudo. `leciona.curso:grade` cobre a grade (Conteudo,
 * pastas, itens) e a Gestao da area, que abrem tambem nas modalidades com chamada.
 */
class LecionaCurso
{
    public const SALA = 'sala';

    public const GRADE = 'grade';

    public function __construct(private readonly ProfessorService $professorService)
    {
    }

    public function handle(Request $request, Closure $next, string $parte = self::SALA): Response
    {
        $treinamento = $request->route('treinamento');

        // Binding implicito so ocorre com parametro tipado no controller; sem ele
        // (ou se este middleware rodar antes do binding) chega o id cru.
        if (!$treinamento instanceof Treinamento && $treinamento !== null) {
            $treinamento = Treinamento::query()->find($treinamento);
        }

        $usuario = $request->user();

        // Fora da modalidade a tela nem existe: 404, nao 403.
        abort_unless($treinamento instanceof Treinamento && $this->existeNoCurso($treinamento, $parte), 404);

        abort_unless(
            $usuario !== null && $this->professorService->gerencia($usuario, $treinamento),
            403
        );

        return $next($request);
    }

    private function existeNoCurso(Treinamento $treinamento, string $parte): bool
    {
        return $parte === self::GRADE ? $treinamento->temAreaDoCurso() : $treinamento->isEad();
    }
}
