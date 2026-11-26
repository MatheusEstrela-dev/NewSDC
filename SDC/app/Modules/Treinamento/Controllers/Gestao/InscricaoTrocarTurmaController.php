<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Controllers\Gestao\Concerns\EscopoDoCurso;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Requests\Gestao\TrocarTurmaRequest;
use App\Modules\Treinamento\Services\TurmaService;
use DomainException;

/**
 * Troca de turma de uma inscricao, feita pelo gestor. Inscricao e turma
 * precisam ser da versao da URL (senao 404).
 */
class InscricaoTrocarTurmaController extends Controller
{
    use EscopoDoCurso;

    public function __construct(private readonly TurmaService $turmas)
    {
    }

    public function __invoke(TrocarTurmaRequest $request, Treinamento $treinamento, Inscricao $inscricao)
    {
        $this->garantirInscricaoDoCurso($treinamento, $inscricao);

        $destino = Turma::query()->findOrFail((int) $request->validated('turma_id'));
        $this->garantirTurmaDoCurso($treinamento, $destino);

        try {
            $this->turmas->trocarDeTurma($inscricao, $destino, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Inscrição trocada de turma.');
    }
}
