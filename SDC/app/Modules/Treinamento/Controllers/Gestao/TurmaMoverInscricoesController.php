<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Controllers\Gestao\Concerns\EscopoDoCurso;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Requests\Gestao\MoverInscricoesRequest;
use App\Modules\Treinamento\Services\TurmaService;
use DomainException;

/**
 * Move todos os alunos moviveis de uma turma para outra da mesma versao (o
 * destino vem do corpo e so e resolvido dentro da versao: outra versao = 404).
 */
class TurmaMoverInscricoesController extends Controller
{
    use EscopoDoCurso;

    public function __construct(private readonly TurmaService $turmas)
    {
    }

    public function __invoke(MoverInscricoesRequest $request, Treinamento $treinamento, Turma $turma)
    {
        $this->garantirTurmaDoCurso($treinamento, $turma);

        $destino = Turma::query()->findOrFail((int) $request->validated('destino_id'));
        $this->garantirTurmaDoCurso($treinamento, $destino);

        try {
            $total = $this->turmas->moverInscricoes($turma, $destino, [], $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $total.' aluno(s) movido(s) para a '.$destino->nome.'.');
    }
}
