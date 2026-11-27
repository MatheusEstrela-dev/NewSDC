<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Requests\Professor\SalvarItemRequest;
use App\Modules\Treinamento\Services\ConteudoCursoService;
use App\Modules\Treinamento\Services\Gestao\AgendaDoItemService;
use App\Modules\Treinamento\Support\ConexaoTreinamento;

class ItemStoreController extends Controller
{
    public function __construct(
        private readonly ConteudoCursoService $conteudo,
        private readonly AgendaDoItemService $agenda,
    ) {}

    public function __invoke(SalvarItemRequest $request, Treinamento $treinamento, Modulo $modulo)
    {
        $this->conteudo->garantirDoCurso($treinamento, $modulo);

        try {
            // Item e data no cronograma juntos: se a data nao entra (turma errada), o item tambem nao.
            ConexaoTreinamento::transacao(function () use ($request, $treinamento, $modulo) {
                $item = $this->conteudo->criarItem($modulo, $request->dadosDoItem(), $request->file('arquivo'));
                $this->agenda->aplicar($item, $treinamento, $request->agenda(), $request->user());
            });
        } catch (\DomainException $e) {
            return back()->withErrors(['item' => $e->getMessage()]);
        }

        return back()->with('success', 'Item adicionado.');
    }
}
