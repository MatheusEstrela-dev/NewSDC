<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Requests\UpdateTreinamentoRequest;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\Acesso\AcessoDoCursoService;
use App\Modules\Treinamento\Services\TreinamentoService;
use App\Modules\Treinamento\Support\ConexaoTreinamento;

class TreinamentoUpdateController extends Controller
{
    public function __construct(
        private readonly TreinamentoService $treinamentoService,
        private readonly AcessoDoCursoService $acesso
    ) {
    }

    public function __invoke(UpdateTreinamentoRequest $request, int $id)
    {
        $acesso = $request->acessoDoCurso();
        $aviso = null;

        try {
            ConexaoTreinamento::transacao(function () use ($request, $id, $acesso, &$aviso): void {
                $this->treinamentoService->update($id, $request->dadosDoCurso());

                $curso = $acesso === null ? null : Treinamento::query()->find($id);
                if ($curso !== null) {
                    $resultado = $this->acesso->definir($curso, $acesso['modo'], $acesso['redecs'], $acesso['cpfs'], $request->user(), $acesso['compdecs']);
                    $aviso = $this->acesso->avisoDaLista($acesso['modo'], $acesso['cpfs'], $resultado);
                }
            });
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $redirect = redirect()->route('treinamentos.show', $id)
            ->with('success', 'Treinamento atualizado com sucesso!');

        return $aviso === null ? $redirect : $redirect->with('info', $aviso);
    }
}
