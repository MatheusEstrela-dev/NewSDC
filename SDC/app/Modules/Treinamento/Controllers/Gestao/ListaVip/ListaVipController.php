<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Gestao\ListaVip;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Resources\ListaVipResource;
use App\Modules\Treinamento\Services\AcompanhamentoService;
use App\Modules\Treinamento\Services\ListaVip\ListaVipConsulta;
use App\Modules\Treinamento\Services\ProfessorService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lista VIP do curso, fora da Area do professor: cuida dela quem abre a Gestao
 * (a rota exige treinamento.gestor.acessar). Vale para curso de qualquer modalidade.
 */
class ListaVipController extends Controller
{
    public function __construct(
        private readonly ListaVipConsulta $consulta,
        private readonly AcompanhamentoService $acompanhamento,
        private readonly ProfessorService $professores,
    ) {}

    public function __invoke(Request $request, Treinamento $treinamento): Response
    {
        $ead = $treinamento->isEad();

        return Inertia::render('Treinamento/Gestao/ListaVip', [
            'curso' => [
                'id' => $treinamento->id,
                'titulo' => $treinamento->titulo,
                'publicado' => $treinamento->estaPublicado(),
                'modalidade' => $treinamento->modalidade->value,
                'modalidade_label' => $treinamento->modalidade->getLabel(),
                'ead' => $ead,
            ],
            'lista_vip' => $this->consulta->resumo($treinamento),
            'pessoas' => ListaVipResource::collection(
                $this->consulta->pagina($treinamento, (int) $request->query('page', 1))->withPath($request->url())
            ),
            'pendentes' => $ead ? $this->acompanhamento->contarPendentes($treinamento) : null,
            'links' => [
                'editar' => route('treinamentos.edit', $treinamento->id),
                'gestao' => route($this->rotaDaGestao($request, $treinamento), $treinamento->id),
                'detalhes' => route('treinamentos.show', $treinamento->id),
            ],
        ]);
    }

    /**
     * A aba Gestao do EAD exige leciona.curso (professor designado ou cursos.edit);
     * quem so tem gestor.acessar volta pela gestao que o gestor sempre alcanca.
     */
    private function rotaDaGestao(Request $request, Treinamento $treinamento): string
    {
        $lecionaOCurso = $treinamento->isEad() && $this->professores->gerencia($request->user(), $treinamento);

        return $lecionaOCurso ? 'treinamentos.professor.gestao' : 'treinamentos.gestor.show';
    }
}
