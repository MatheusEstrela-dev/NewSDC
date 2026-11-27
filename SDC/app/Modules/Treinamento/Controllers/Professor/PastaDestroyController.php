<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\ConteudoCursoService;
use App\Modules\Treinamento\Services\Gestao\AgendaDoItemService;
use App\Modules\Treinamento\Support\ConexaoTreinamento;
use Illuminate\Http\Request;

class PastaDestroyController extends Controller
{
    public function __construct(
        private readonly ConteudoCursoService $conteudo,
        private readonly AgendaDoItemService $agenda,
    ) {}

    public function __invoke(Request $request, Treinamento $treinamento, Modulo $modulo)
    {
        $this->conteudo->garantirDoCurso($treinamento, $modulo);

        // As datas dos itens da pasta saem do cronograma da Gestao junto com ela.
        ConexaoTreinamento::transacao(function () use ($request, $modulo) {
            $this->agenda->removerDosItens($modulo->itens()->pluck('id')->map(fn ($id) => (int) $id)->all(), $request->user());
            $this->conteudo->excluirPasta($modulo);
        });

        return back()->with('success', 'Pasta excluida.');
    }
}
