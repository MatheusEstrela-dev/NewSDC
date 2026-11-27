<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Models\User;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\CertificadoInstrutorService;
use App\Modules\Treinamento\Services\ProfessorService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/** Monta os cartoes da grade de Capacitacoes (CursoEadCard no modo gestor) para os cursos de uma pagina. */
class CartoesDaGestao
{
    public function __construct(
        private readonly ProfessorService $professores,
        private readonly CertificadoInstrutorService $certificadosInstrutor,
    ) {}

    /**
     * @param  Collection<int, Treinamento>  $treinamentos
     * @return array<int, array<string, mixed>> treinamento_id => cartao
     */
    public function paraLista(Collection $treinamentos, User $usuario): array
    {
        $designados = array_flip($this->professores->idsDesignados($usuario));
        $this->garantirContagemDeAlunos($treinamentos);
        // Mesmo selo de acesso e rotulo de versao do card do aluno (CursoEadCard le os dois).
        $rotulos = VersoesDoCurso::rotulos($treinamentos);

        return $treinamentos
            ->mapWithKeys(function (Treinamento $t) use ($designados, $rotulos, $usuario) {
                $designado = isset($designados[(int) $t->id]);
                $gerencia = $this->professores->abreAreaDoCurso($usuario, $t, $designado);

                return [(int) $t->id => $this->cartao($t, $designado, $gerencia, $rotulos[$t->id] ?? null)];
            })
            ->all();
    }

    /** @return array<string, mixed> */
    private function cartao(Treinamento $t, bool $designado, bool $gerencia, ?string $versaoRotulo): array
    {
        return [
            'id' => $t->id,
            'numero' => '#'.$t->id,
            'criado_em' => $t->created_at?->format('d/m/Y'),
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
            'versao_rotulo' => $versaoRotulo,
            'alunos' => (int) $t->inscricoes_aprovadas_count,
            // Presencial, semipresencial, online e evento nao tem Area do Gestor propria: o card abre o detalhe e os inscritos.
            'eh_ead' => $t->isEad(),
            'modalidade_label' => $t->modalidade->getLabel(),
            'data_inicio' => $t->data_inicio?->toDateString(),
            'data_fim' => $t->data_fim?->toDateString(),
            'local' => $t->local,
            'url_visualizar' => route('treinamentos.show', $t->id),
            'url_abrir' => route('treinamentos.show', $t->id),
            'url_inscritos' => route('treinamentos.inscricoes.index', $t->id),
            'url_gestao' => route('treinamentos.gestor.show', $t->id),
            'designado' => $designado,
            // Conteudo e capa ficam na area do professor: so para quem abre a deste curso (quem so ve cursos nao).
            'gerencia' => $gerencia,
            'url_conteudo' => $gerencia ? route('treinamentos.professor.conteudo', $t->id) : null,
            // Certificado de instrutor: so de quem ministrou, depois que o curso termina.
            'certificado_instrutor_url' => $designado && $this->certificadosInstrutor->cursoEncerrado($t)
                ? route('treinamentos.certificados-instrutor.meu', $t->id)
                : null,
        ];
    }

    /** A lista ja traz o count; quem chama com modelos crus ganha uma consulta so. */
    private function garantirContagemDeAlunos(Collection $treinamentos): void
    {
        $faltam = $treinamentos->filter(fn (Treinamento $t) => !array_key_exists('inscricoes_aprovadas_count', $t->getAttributes()));

        if ($faltam->isNotEmpty()) {
            (new EloquentCollection($faltam->all()))->loadCount('inscricoesAprovadas');
        }
    }
}
