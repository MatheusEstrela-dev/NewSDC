<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Resources\TurmaResource;
use App\Modules\Treinamento\Services\Curso\ListasDoCurso;
use App\Modules\Treinamento\Services\ProfessorService;
use App\Modules\Treinamento\Services\TurmaService;
use App\Modules\Treinamento\Support\VisibilidadeDoCurso;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InscricaoIndexController extends Controller
{
    /** Telas que abrem as inscricoes de uma turma ("Ver inscritos") e para onde o Voltar devolve. */
    private const ORIGENS = ['treinamentos.professor.gestao', 'treinamentos.gestor.show'];

    public function __construct(
        private readonly ListasDoCurso $listas,
        private readonly TurmaService $turmas,
        private readonly ProfessorService $professores,
    ) {
    }

    public function __invoke(Request $request, Treinamento $treinamento): Response
    {
        VisibilidadeDoCurso::exigir($treinamento, $request->user());

        $filters = $request->only(['status', 'busca', 'turma_id']);
        // Vinda de uma Gestao (so as conhecidas): a trilha poe a Gestao como pai e o Voltar devolve a
        // ela. Vai tambem nos filtros, que a tela reenvia ao filtrar e paginar.
        $origem = in_array($request->query('origem'), self::ORIGENS, true) ? (string) $request->query('origem') : null;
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
                // Aulas da chamada: as pastas da grade do curso, na ordem do Conteudo.
                'modulos' => $modulos->map(fn ($m) => [
                    'id' => $m->id,
                    'titulo' => $m->titulo,
                ]),
                // Sem aula nao ha o que registrar: quem abre a area do curso vai ao Conteudo criar as pastas.
                'conteudo_url' => $treinamento->usaControleDePresenca() && $this->professores->abreAreaDe($request->user(), $treinamento)
                    ? route('treinamentos.professor.conteudo', $treinamento->id)
                    : null,
            ],
            'inscricoes' => $this->listas->inscritos($treinamento, $filters, caminho: $request->url()),
            'filters' => $origem === null ? $filters : $filters + ['origem' => $origem],
            'filterOptions' => [
                'status' => StatusInscricao::toSelectArray(),
                // Turma unica nao tem o que filtrar: a tela esconde o seletor.
                'turmas' => $turmas->count() > 1 ? TurmaResource::collection($turmas)->resolve() : [],
            ],
            'origem' => $origem === null ? null : ['rota' => $origem],
        ]);
    }
}
