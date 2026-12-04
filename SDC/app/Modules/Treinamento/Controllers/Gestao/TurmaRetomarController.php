<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Controllers\Gestao\Concerns\EscopoDoCurso;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\TurmaService;
use DomainException;
use Illuminate\Http\Request;

/** Desfaz a pausa da turma. Mesma permissao do cancelar, na rota. */
class TurmaRetomarController extends Controller
{
    use EscopoDoCurso;

    public function __construct(private readonly TurmaService $turmas)
    {
    }

    public function __invoke(Request $request, Treinamento $treinamento, Turma $turma)
    {
        $this->garantirTurmaDoCurso($treinamento, $turma);

        try {
            $this->turmas->retomar($turma, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Turma retomada.');
    }
}
