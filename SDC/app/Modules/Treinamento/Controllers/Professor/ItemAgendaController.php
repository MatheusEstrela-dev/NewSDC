<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Requests\Professor\SalvarAgendaDoItemRequest;
use App\Modules\Treinamento\Services\ConteudoCursoService;
use App\Modules\Treinamento\Services\Gestao\AgendaDoItemService;

/**
 * So a data do item no cronograma da turma. Na versao publicada o conteudo trava
 * (TravaDoConteudo), mas as turmas criadas depois da publicacao ainda precisam de
 * datas: o modal do item abre so leitura e grava por aqui, sem passar pela trava.
 */
class ItemAgendaController extends Controller
{
    public function __construct(
        private readonly ConteudoCursoService $conteudo,
        private readonly AgendaDoItemService $agenda,
    ) {}

    public function __invoke(SalvarAgendaDoItemRequest $request, Treinamento $treinamento, ModuloItem $item)
    {
        $this->conteudo->garantirDoCurso($treinamento, $item);

        try {
            $this->agenda->aplicar($item, $treinamento, $request->agenda(), $request->user());
        } catch (\DomainException $e) {
            return back()->withErrors(['item' => $e->getMessage()]);
        }

        return back()->with('success', 'Data do item atualizada.');
    }
}
