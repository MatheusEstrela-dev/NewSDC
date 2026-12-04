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
            // Sem sala (presencial, semipresencial, online): o card tem Inscritos e nao tem capa nem ciclo.
            'eh_ead' => $t->isEad(),
            'modalidade_label' => $t->modalidade->getLabel(),
            'data_inicio' => $t->data_inicio?->toDateString(),
            'data_fim' => $t->data_fim?->toDateString(),
            'local' => $t->local,
            'url_visualizar' => route('treinamentos.show', $t->id),
            'url_abrir' => route('treinamentos.show', $t->id),
            'url_inscritos' => route('treinamentos.inscricoes.index', $t->id),
            'url_gestao' => $this->urlDaGestao($t, $gerencia),
            'designado' => $designado,
            // Conteudo (e a capa, no EAD) ficam na area do curso: so para quem abre a deste curso.
            'gerencia' => $gerencia,
            'url_conteudo' => $gerencia ? route('treinamentos.professor.conteudo', $t->id) : null,
            // Certificado de instrutor: so de quem ministrou, depois que o curso termina.
            'certificado_instrutor_url' => $designado && $this->certificadosInstrutor->cursoEncerrado($t)
                ? route('treinamentos.certificados-instrutor.meu', $t->id)
                : null,
        ];
    }

    /**
     * Gestao da area para quem a abre (EAD e presencial, como no menu do curso); sem ela, a avulsa
     * fora do EAD. EAD sem a area fica sem botao, como no atalho dos detalhes do curso. A tela ainda
     * esconde o botao de quem nao tem treinamento.gestor.acessar.
     */
    private function urlDaGestao(Treinamento $t, bool $gerencia): ?string
    {
        return match (true) {
            $gerencia => route('treinamentos.professor.gestao', $t->id),
            $t->isEad() => null,
            default => route('treinamentos.gestor.show', $t->id),
        };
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
