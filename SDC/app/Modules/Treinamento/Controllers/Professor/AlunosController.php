<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\AcompanhamentoService;
use App\Modules\Treinamento\Services\ListaVip\ListaVipConsulta;
use App\Modules\Treinamento\Support\CursoDoMenu;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Inertia\Inertia;
use Inertia\Response;

class AlunosController extends Controller
{
    public function __construct(
        private readonly AcompanhamentoService $acompanhamento,
        private readonly ListaVipConsulta $listaVip,
    ) {}

    public function __invoke(Request $request, Treinamento $treinamento): Response
    {
        $soTravados = $request->boolean('travados');
        $busca = trim((string) $request->query('busca', ''));

        return Inertia::render('Treinamento/Professor/Alunos', [
            'curso' => CursoDoMenu::de($treinamento),
            'alunos' => JsonResource::collection($this->acompanhamento->alunos($treinamento, $soTravados, $busca, (int) $request->query('page', 1))),
            'busca' => $busca,
            'travados' => $soTravados,
            'pendentes' => $this->acompanhamento->contarPendentes($treinamento),
            'lista_vip' => $this->listaVip->resumo($treinamento),
        ]);
    }
}
