<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\Gestao\GestaoCursoConsulta;
use App\Modules\Treinamento\Services\ListaVip\ListaVipConsulta;
use App\Modules\Treinamento\Services\ProfessorService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gestao do curso avulsa, para quem tem treinamento.gestor.acessar sem abrir a area do curso
 * (Lista VIP e links antigos tambem chegam aqui). Quem abre a area usa a aba Gestao de la
 * (Professor\GestaoController), com o mesmo painel; aqui o menu leva ao Conteudo dele.
 * Cronograma/cancelamento sao escritos pelas rotas de comando (ver GestaoCursoComandos);
 * esta tela so le.
 */
class ShowController extends Controller
{
    public function __construct(
        private readonly GestaoCursoConsulta $consulta,
        private readonly ListaVipConsulta $listaVip,
        private readonly ProfessorService $professores,
    ) {
    }

    public function __invoke(Request $request, Treinamento $treinamento): Response
    {
        $abreArea = $this->professores->abreAreaDe($request->user(), $treinamento);

        return Inertia::render('Treinamento/Gestao/Show', [
            ...$this->consulta->pagina($treinamento, (int) $request->query('historico_pagina', 1), $abreArea),
            'lista_vip' => $this->listaVip->resumo($treinamento),
            'links' => [
                'inscricoes' => route('treinamentos.inscricoes.index', $treinamento->id),
                'detalhes' => route('treinamentos.show', $treinamento->id),
                'lista_vip' => route('treinamentos.gestor.lista-vip', $treinamento->id),
            ],
        ]);
    }
}
