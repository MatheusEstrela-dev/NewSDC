<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\CertificadoInstrutor;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Resources\TreinamentoResource;
use App\Modules\Treinamento\Resources\TurmaResource;
use App\Modules\Treinamento\Services\CertificadoInstrutorService;
use App\Modules\Treinamento\Services\Curso\ListasDoCurso;
use App\Modules\Treinamento\Services\InscricaoService;
use App\Modules\Treinamento\Services\ProfessorService;
use App\Modules\Treinamento\Services\TreinamentoService;
use App\Modules\Treinamento\Services\TurmaService;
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
        private readonly TurmaService $turmas,
    ) {
    }

    public function __invoke(Request $request, int $id): Response
    {
        $treinamento = $this->treinamentoService->findById($id);

        if (!$treinamento) {
            abort(404, 'Treinamento nao encontrado');
        }

        $user = $request->user();
        // Uma consulta so: a designacao decide a visibilidade do EAD nao publicado, o motivo
        // sem inscricao e os atalhos de planejamento.
        $leciona = $this->professorService->leciona((int) $user->getKey(), $treinamento);

        // EAD ainda nao publicado so abre para quem o gerencia (gestao ou professor designado);
        // para os demais, 404 como na grade, sem revelar que o curso existe.
        if ($treinamento->isEad() && ! $treinamento->estaPublicado()
            && ! VisibilidadeDoCurso::gerenciaTudo($user)
            && ! $leciona) {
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
        $motivoSemInscricao = $this->motivoSemInscricao($treinamento, $user, $leciona);

        return Inertia::render('Treinamento/TreinamentoShow', [
            'treinamento' => (new TreinamentoResource($treinamento))->resolve(),
            'pode_se_inscrever' => $motivoSemInscricao === null,
            'motivo_sem_inscricao' => $motivoSemInscricao,
            'turmas_inscricao' => $treinamento->admiteVariasTurmas() ? TurmaResource::opcoes($treinamento->turmasParaInscricao()) : [],
            'turmas' => $treinamento->admiteVariasTurmas() ? $this->turmasDoCurso($treinamento, $user) : [],
            'sexoPadrao' => $this->inscricaoService->sexoDaUltimaInscricao($user)?->value,
            'dataNascimentoPadrao' => $this->inscricaoService->dataNascimentoDaUltimaInscricao($user),
            'professores' => $treinamento->isEad() ? $this->professorService->listar($treinamento) : [],
            'versoes' => $this->versoesDoCurso($treinamento),
            'rascunho_id' => $atalho['rascunho_id'],
            'certificados_instrutor' => $user->can('treinamento.certificados.download')
                ? $this->certificadosDeInstrutor($treinamento)
                : null,
            'pode_criar_versao' => $atalho['pode_criar_versao'],
            'planejamento' => $this->atalhosDePlanejamento($treinamento, $user, $leciona),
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
     * Atalhos do cartao lateral para montar o curso a partir dos detalhes: a estrutura do
     * conteudo (pastas e itens; no presencial, as aulas da chamada) para quem abre a area do
     * curso, e o cronograma das turmas na Gestao (a da area, para quem a abre). Cada url so vem
     * para quem passa nas regras da rota de destino; null esconde o botao.
     *
     * @return array{conteudo_url: ?string, cronograma_url: ?string, turmas_url: ?string, conteudo_vazio: bool}
     */
    private function atalhosDePlanejamento(Treinamento $treinamento, User $user, bool $leciona): array
    {
        $abreArea = $this->professorService->abreAreaDoCurso($user, $treinamento, $leciona);

        // A ancora leva direto ao calendario. Sem cronograma no EAD para quem nao abre a area do
        // curso: a Gestao de EAD e a da area; fora do EAD, sem a area, vale a pagina avulsa.
        $gestao = match (true) {
            ! $user->can('treinamento.gestor.acessar') => null,
            $abreArea => route('treinamentos.professor.gestao', $treinamento->id),
            $treinamento->isEad() => null,
            default => route('treinamentos.gestor.show', $treinamento->id),
        };

        return [
            'conteudo_url' => $abreArea ? route('treinamentos.professor.conteudo', $treinamento->id) : null,
            'cronograma_url' => $gestao === null ? null : $gestao.'#cronograma',
            // "Gerenciar turmas" da aba Turmas: a mesma Gestao, aberta na secao das turmas.
            'turmas_url' => $gestao === null ? null : $gestao.'#turmas',
            'conteudo_vazio' => $abreArea && $this->conteudoVazio($treinamento),
        ];
    }

    /**
     * Aba Turmas dos detalhes: todas as turmas da versao com a situacao e as datas, para o
     * aluno ver antes de se inscrever e o gestor acompanhar (issue #88). Cancelada so
     * aparece para quem tem a Gestao; o aluno ve as demais, inclusive "Sem datas".
     *
     * @return list<array<string, mixed>>
     */
    private function turmasDoCurso(Treinamento $treinamento, User $user): array
    {
        $veCanceladas = $user->can('treinamento.gestor.acessar');

        return $this->turmas->daVersao($treinamento)
            ->reject(fn (Turma $turma) => $turma->estaCancelada() && ! $veCanceladas)
            ->map(fn (Turma $turma) => TurmaResource::resumo($turma))
            ->values()
            ->all();
    }

    /**
     * EAD ainda nao publicado e sem nenhum item: o cartao lateral troca "Estrutura do conteudo"
     * por "Criar conteudo" em destaque, o passo seguinte do fluxo (issue #88). Uma consulta so,
     * e so quando o botao pode aparecer.
     */
    private function conteudoVazio(Treinamento $treinamento): bool
    {
        if (! $treinamento->isEad() || $treinamento->estaPublicado()) {
            return false;
        }

        return ! ModuloItem::query()
            ->whereIn('modulo_id', Modulo::query()->select('id')->where('treinamento_id', $treinamento->id))
            ->exists();
    }

    /**
     * Por que o usuario nao pode se inscrever; null quando pode. Mesma regra da
     * inscricao (InscricaoService): o botao nunca promete o que o envio recusa.
     */
    private function motivoSemInscricao(Treinamento $treinamento, User $user, bool $leciona): ?string
    {
        return match (true) {
            $leciona => 'Professor do curso não pode se inscrever como aluno.',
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
