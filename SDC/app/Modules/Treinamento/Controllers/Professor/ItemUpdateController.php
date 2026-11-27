<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Requests\Professor\SalvarItemRequest;
use App\Modules\Treinamento\Services\ConteudoCursoService;
use App\Modules\Treinamento\Services\Gestao\AgendaDoItemService;

class ItemUpdateController extends Controller
{
    public function __construct(
        private readonly ConteudoCursoService $conteudo,
        private readonly AgendaDoItemService $agenda,
    ) {}

    public function __invoke(SalvarItemRequest $request, Treinamento $treinamento, ModuloItem $item)
    {
        $this->conteudo->garantirDoCurso($treinamento, $item);
        $tituloAnterior = (string) $item->titulo;

        // Sem transacao em volta: a troca de arquivo apaga o anterior no disco, e desfazer o banco
        // depois disso deixaria o item apontando para um arquivo que nao existe mais.
        try {
            $this->conteudo->atualizarItem($item, $request->dadosDoItem(), $request->file('arquivo'));
            $this->agenda->renomear($item, $tituloAnterior);
            $this->agenda->aplicar($item, $treinamento, $request->agenda(), $request->user());
        } catch (\DomainException $e) {
            return back()->withErrors(['item' => $e->getMessage()]);
        }

        return back()->with('success', 'Item atualizado.');
    }
}
