<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\ConteudoCursoService;
use App\Modules\Treinamento\Services\Gestao\AgendaDoItemService;
use App\Modules\Treinamento\Support\ConexaoTreinamento;
use App\Modules\Treinamento\Support\TravaDoConteudo;
use Illuminate\Http\Request;

class ItemDestroyController extends Controller
{
    public function __construct(
        private readonly ConteudoCursoService $conteudo,
        private readonly AgendaDoItemService $agenda,
    ) {}

    public function __invoke(Request $request, Treinamento $treinamento, ModuloItem $item)
    {
        $this->conteudo->garantirDoCurso($treinamento, $item);
        // Antes de mexer no cronograma: a recusa nao pode deixar historico de data removida.
        TravaDoConteudo::garantirEditavel($treinamento);

        // O item sai do cronograma da Gestao junto (todas as turmas).
        ConexaoTreinamento::transacao(function () use ($request, $item) {
            $this->agenda->removerDosItens([(int) $item->id], $request->user());
            $this->conteudo->excluirItem($item);
        });

        return back()->with('success', 'Item excluido.');
    }
}
