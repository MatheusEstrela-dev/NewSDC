<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\BibliotecaService;
use App\Modules\Treinamento\Services\CertificadoInstrutorService;
use App\Modules\Treinamento\Services\PastaService;
use App\Modules\Treinamento\Services\ProfessorService;
use App\Modules\Treinamento\Support\VersoesDoCurso;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MeusCursosController extends Controller
{
    public function __construct(
        private readonly ProfessorService $professores,
        private readonly CertificadoInstrutorService $certificadosInstrutor,
        private readonly PastaService $pastas,
        private readonly BibliotecaService $biblioteca,
    ) {}

    public function __invoke(Request $request): Response
    {
        $usuario = $request->user();
        $designados = array_flip($this->professores->idsDesignados($usuario));
        $pasta = $this->pastas->daRequisicao($request->query('categoria'));

        // A contagem das pastas vale para todos os cursos que a pessoa ve aqui;
        // na raiz (sem pasta) so as pastas aparecem, dentro de uma pasta so os cursos dela.
        $todos = $this->professores->cursosDe($usuario);

        $daPasta = $todos
            ->filter(fn (Treinamento $t) => $pasta !== null && $t->pasta_id === $pasta->id)
            ->loadCount('inscricoesAprovadas');
        // Mesmo selo de acesso e rotulo de versao do card do aluno (CursoEadCard le os dois).
        $rotulos = VersoesDoCurso::rotulos($daPasta);

        $cursos = $daPasta
            ->map(fn (Treinamento $t) => [
                'id' => $t->id,
                'titulo' => $t->titulo,
                'descricao' => $t->descricao,
                'carga_horaria' => $t->carga_horaria,
                'instrutor' => $t->instrutor,
                'capa_url' => $t->capaUrl(),
                'publico_alvo_label' => $t->publico_alvo?->getLabel(),
                'tipo_label' => $t->tipo?->getLabel(),
                'eh_evento' => $t->tipo?->ehEvento() ?? false,
                'status' => $t->status->value,
                'status_label' => $t->status->getLabel(),
                'publicado' => $t->estaPublicado(),
                'situacao' => $t->situacaoEfetiva()->value,
                'situacao_label' => $t->situacaoEfetiva()->getLabel(),
                'modo_acesso' => $t->modo_acesso->value,
                'versao_rotulo' => $rotulos[$t->id] ?? null,
                'alunos' => (int) $t->inscricoes_aprovadas_count,
                // Presencial, semipresencial, online e evento nao tem Area do Gestor propria: o card abre o detalhe e os inscritos.
                'eh_ead' => $t->isEad(),
                'modalidade_label' => $t->modalidade->getLabel(),
                'data_inicio' => $t->data_inicio?->toDateString(),
                'data_fim' => $t->data_fim?->toDateString(),
                'local' => $t->local,
                'url_abrir' => route('treinamentos.show', $t->id),
                'url_inscritos' => route('treinamentos.inscricoes.index', $t->id),
                'url_gestao' => route('treinamentos.gestor.show', $t->id),
                'designado' => isset($designados[(int) $t->id]),
                // Certificado de instrutor: so de quem ministrou, depois que o curso termina.
                'certificado_instrutor_url' => isset($designados[(int) $t->id]) && $this->certificadosInstrutor->cursoEncerrado($t)
                    ? route('treinamentos.certificados-instrutor.meu', $t->id)
                    : null,
            ])
            ->values();

        return Inertia::render('Treinamento/Professor/MeusCursos', [
            'cursos' => $cursos,
            'categorias' => $this->pastas->mosaico(
                $this->pastas->comBiblioteca($this->pastas->totaisDe($todos), $this->biblioteca->totalNaPastaPara($usuario)),
                $pasta,
            ),
            // Abrir curso e so de quem ja cria treinamento (admin); o backend recusa os demais.
            'pode_abrir' => (bool) $request->user()->can('treinamento.cursos.create'),
            // Trocar a foto das pastas de categoria e de quem administra cursos.
            'pode_gestao' => (bool) $request->user()->can('treinamento.gestor.acessar'),
            'pode_editar_capa' => (bool) $request->user()->can('treinamento.cursos.edit'),
        ]);
    }
}
