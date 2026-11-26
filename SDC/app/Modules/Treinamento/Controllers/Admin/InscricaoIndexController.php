<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Resources\TurmaResource;
use App\Modules\Treinamento\Services\Curso\ListasDoCurso;
use App\Modules\Treinamento\Services\TurmaService;
use App\Modules\Treinamento\Support\VisibilidadeDoCurso;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InscricaoIndexController extends Controller
{
    public function __construct(
        private readonly ListasDoCurso $listas,
        private readonly TurmaService $turmas,
    ) {
    }

    public function __invoke(Request $request, Treinamento $treinamento): Response
    {
        VisibilidadeDoCurso::exigir($treinamento, $request->user());

        $filters = $request->only(['status', 'busca', 'turma_id']);
        $turmas = $this->turmas->daVersao($treinamento);
        $modulos = $treinamento->modulos;

        return Inertia::render('Treinamento/Inscricoes/Index', [
            'treinamento' => [
                'id' => $treinamento->id,
                'titulo' => $treinamento->titulo,
                'curso_id' => $treinamento->curso_id,
                'presenca_liberada' => (bool) $treinamento->presenca_liberada,
                'usa_controle_presenca' => $treinamento->usaControleDePresenca(),
                'admite_varias_turmas' => $treinamento->admiteVariasTurmas(),
                'modulos' => $modulos->map(fn ($m) => [
                    'id' => $m->id,
                    'titulo' => $m->titulo,
                ]),
            ],
            'inscricoes' => $this->listas->inscritos($treinamento, $filters, caminho: $request->url()),
            'filters' => $filters,
            'filterOptions' => [
                'status' => StatusInscricao::toSelectArray(),
                // Turma unica nao tem o que filtrar: a tela esconde o seletor.
                'turmas' => $turmas->count() > 1 ? TurmaResource::collection($turmas)->resolve() : [],
            ],
        ]);
    }
}
