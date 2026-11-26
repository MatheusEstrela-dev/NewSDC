<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Requests\Gestao\TurmaStoreRequest;
use App\Modules\Treinamento\Services\TurmaService;
use DomainException;

class TurmaStoreController extends Controller
{
    public function __construct(private readonly TurmaService $turmas)
    {
    }

    public function __invoke(TurmaStoreRequest $request, Treinamento $treinamento)
    {
        try {
            $this->turmas->criar($treinamento, $request->dadosDaTurma(), $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Turma criada.');
    }
}
