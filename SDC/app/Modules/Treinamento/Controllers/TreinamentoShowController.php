<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\CertificadoInstrutor;
use App\Modules\Treinamento\Resources\TreinamentoResource;
use App\Modules\Treinamento\Resources\TurmaResource;
use App\Modules\Treinamento\Services\CertificadoInstrutorService;
use App\Modules\Treinamento\Services\Curso\ListasDoCurso;
use App\Modules\Treinamento\Services\InscricaoService;
use App\Modules\Treinamento\Services\ProfessorService;
use App\Modules\Treinamento\Services\TreinamentoService;
use App\Modules\Treinamento\Support\AtalhoDeNovaVersao;
use App\Modules\Treinamento\Support\VersoesDoCurso;
use App\Modules\Treinamento\Support\VisibilidadeDoCurso;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TreinamentoShowController extends Controller
{
    public function __construct(
        private readonly TreinamentoService $treinamentoService,
        private readonly ProfessorService $professorService,
        private readonly InscricaoService $inscricaoService,
        private readonly AtalhoDeNovaVersao $atalhoDeVersao,
        private readonly CertificadoInstrutorService $certificadosInstrutor,
        private readonly ListasDoCurso $listas,
    ) {
    }

    public function __invoke(Request $request, int $id): Response
    {
        $treinamento = $this->treinamentoService->findById($id);

        if (!$treinamento) {
            abort(404, 'Treinamento nao encontrado');
        }

        $user = $request->user();

        // EAD ainda nao publicado so abre para quem o gerencia (gestao ou professor designado);
        // para os demais, 404 como na grade, sem revelar que o curso existe.
        if ($treinamento->isEad() && ! $treinamento->estaPublicado()
            && ! VisibilidadeDoCurso::gerenciaTudo($user)
            && ! $this->professorService->leciona((int) $user->getKey(), $treinamento)) {
            abort(404);
        }

        VisibilidadeDoCurso::exigir($treinamento, $user);

        // So a inscricao de quem esta logado: a lista de inscritos (nome/e-mail/CPF)
        // nao abre com esta tela, que basta cursos.view. As abas Inscritos e
        // Certificados a pedem por recarga parcial, com a permissao delas.
        $minhaInscricao = $treinamento->inscricoes()
            ->where('inscrito_type', $user->getMorphClass())
            ->where('inscrito_id', $user->getKey())
            ->with(['certificado', 'turma'])
            ->first();

        $atalho = $this->atalhoDeVersao->para($treinamento, $user);
        $motivoSemInscricao = $this->motivoSemInscricao($treinamento, $user);

        return Inertia::render('Treinamento/TreinamentoShow', [
            'treinamento' => (new TreinamentoResource($treinamento))->resolve(),
            'pode_se_inscrever' => $motivoSemInscricao === null,
            'motivo_sem_inscricao' => $motivoSemInscricao,
            'turmas_inscricao' => $treinamento->admiteVariasTurmas() ? TurmaResource::opcoes($treinamento->turmasParaInscricao()) : [],
            'sexoPadrao' => $this->inscricaoService->sexoDaUltimaInscricao($user)?->value,
            'dataNascimentoPadrao' => $this->inscricaoService->dataNascimentoDaUltimaInscricao($user),
            'professores' => $treinamento->isEad() ? $this->professorService->listar($treinamento) : [],
            'versoes' => $this->versoesDoCurso($treinamento),
            'rascunho_id' => $atalho['rascunho_id'],
            'certificados_instrutor' => $user->can('treinamento.certificados.download')
                ? $this->certificadosDeInstrutor($treinamento)
                : null,
            'pode_criar_versao' => $atalho['pode_criar_versao'],
            'minhaInscricao' => $minhaInscricao ? [
                'id' => $minhaInscricao->id,
                'status' => $minhaInscricao->status->value,
                'status_label' => $minhaInscricao->status->getLabel(),
                'certificado_disponivel' => (bool) $minhaInscricao->certificado?->liberadoAoAluno(),
                'certificado_id' => $minhaInscricao->certificado?->id,
                'turma' => $minhaInscricao->turma ? TurmaResource::doAluno($minhaInscricao->turma) : null,
            ] : null,
            'inscritos' => Inertia::lazy(fn () => $user->can('treinamento.inscricoes.view')
                ? $this->listas->inscritos($treinamento, ['busca' => $request->query('inscritos_busca')], 'inscritos_pagina', $request->url())
                : null),
            'certificados' => Inertia::lazy(fn () => $user->can('treinamento.certificados.view')
                ? $this->listas->certificados($treinamento, 'certificados_pagina', $request->url())
                : null),
        ]);
    }

    /**
     * Por que o usuario nao pode se inscrever; null quando pode. Mesma regra da
     * inscricao (InscricaoService): o botao nunca promete o que o envio recusa.
     */
    private function motivoSemInscricao(Treinamento $treinamento, User $user): ?string
    {
        return match (true) {
            $this->professorService->leciona((int) $user->getKey(), $treinamento) => 'Professor do curso não pode se inscrever como aluno.',
            ! VisibilidadeDoCurso::podeVer($treinamento, $user, PublicoAlvo::de($user)) => 'Este treinamento é destinado a outro público.',
            ! VisibilidadeDoCurso::listaPermiteInscricao($treinamento, $user) => 'Só quem está na lista VIP deste curso pode se inscrever.',
            $treinamento->admiteVariasTurmas() && $treinamento->turmasParaInscricao()->isEmpty() => 'Nenhuma turma com inscrições abertas no momento.',
            default => null,
        };
    }

    /**
     * Certificados de instrutor ja emitidos e se o curso ja permite emitir
     * (terminou). O nome sugerido e o campo Instrutor do curso (presencial).
     *
     * @return array<string, mixed>
     */
    private function certificadosDeInstrutor(Treinamento $treinamento): array
    {
        return [
            'pode_emitir' => $this->certificadosInstrutor->cursoEncerrado($treinamento),
            'nome_sugerido' => $treinamento->instrutor,
            'emitidos' => $this->certificadosInstrutor->doCurso($treinamento)
                ->map(fn (CertificadoInstrutor $c) => [
                    'id' => $c->id,
                    'nome' => $c->nome,
                    'user_id' => $c->user_id,
                    'codigo' => $c->codigo_verificacao,
                    'emitido_em' => $c->emitido_em?->format('d/m/Y'),
                    'imprimir_url' => route('treinamentos.certificados-instrutor.imprimir', $c->id),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Versoes do curso (mais nova primeiro) para a lista da tela; so existe para EAD
     * vinculado ao catalogo.
     *
     * @return list<array<string, mixed>>
     */
    private function versoesDoCurso(Treinamento $treinamento): array
    {
        if (! $treinamento->isEad() || ! $treinamento->curso_id) {
            return [];
        }

        $vigenteId = VersoesDoCurso::vigenteDe($treinamento->curso_id)?->id;

        return VersoesDoCurso::listar($treinamento->curso_id)
            ->map(fn (Treinamento $v) => [
                'id' => $v->id,
                'versao' => $v->versao,
                'rotulo' => $v->rotuloDeVersao(),
                'publicada' => $v->publicado_em !== null,
                'publicada_em' => $v->publicado_em?->toIso8601String(),
                'vigente' => $v->id === $vigenteId,
                'inscritos' => (int) $v->inscritos,
                'formados' => (int) $v->formados,
                'atual' => $v->id === $treinamento->id,
            ])
            ->values()
            ->all();
    }
}
