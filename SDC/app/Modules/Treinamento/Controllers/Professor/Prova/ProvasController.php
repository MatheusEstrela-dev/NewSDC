<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor\Prova;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\AcompanhamentoService;
use App\Modules\Treinamento\Services\ListaVip\ListaVipConsulta;
use App\Modules\Treinamento\Services\ProvasDoCursoService;
use App\Modules\Treinamento\Support\CursoDoMenu;
use App\Modules\Treinamento\Support\TravaDoConteudo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProvasController extends Controller
{
    public function __construct(
        private readonly ProvasDoCursoService $provas,
        private readonly AcompanhamentoService $acompanhamento,
        private readonly ListaVipConsulta $listaVip,
    ) {}

    public function __invoke(Request $request, Treinamento $treinamento): Response
    {
        return Inertia::render('Treinamento/Professor/Provas', [
            'curso' => CursoDoMenu::de($treinamento),
            'provas' => $this->provas->resumo($treinamento),
            'pendentes' => $this->acompanhamento->contarPendentes($treinamento),
            'lista_vip' => $this->listaVip->resumo($treinamento),
            // Prova e conteudo: na versao publicada ou substituida a tela fica so leitura.
            'trava' => TravaDoConteudo::paraTela($treinamento, $request->user()),
        ]);
    }
}
