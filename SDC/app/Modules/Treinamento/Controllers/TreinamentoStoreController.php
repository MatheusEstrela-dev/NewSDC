<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Requests\StoreTreinamentoRequest;
use App\Modules\Treinamento\Services\Acesso\AcessoDoCursoService;
use App\Modules\Treinamento\Services\TreinamentoService;
use App\Modules\Treinamento\Support\ConexaoTreinamento;

class TreinamentoStoreController extends Controller
{
    public function __construct(
        private readonly TreinamentoService $treinamentoService,
        private readonly AcessoDoCursoService $acesso
    ) {
    }

    public function __invoke(StoreTreinamentoRequest $request)
    {
        $acesso = $request->acessoDoCurso();
        $aviso = null;

        try {
            $treinamento = ConexaoTreinamento::transacao(function () use ($request, $acesso, &$aviso) {
                $treinamento = $this->treinamentoService->create($request->dadosDoCurso(), (int) $request->user()->getKey());

                if ($acesso !== null) {
                    $resultado = $this->acesso->definir($treinamento, $acesso['modo'], $acesso['redecs'], $acesso['cpfs'], $request->user(), $acesso['compdecs']);
                    $aviso = $this->acesso->avisoDaLista($acesso['modo'], $acesso['cpfs'], $resultado);
                }

                return $treinamento;
            });
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $redirect = redirect()->route('treinamentos.show', $treinamento->id)
            ->with('success', 'Treinamento cadastrado com sucesso!');

        return $aviso === null ? $redirect : $redirect->with('info', $aviso);
    }
}
