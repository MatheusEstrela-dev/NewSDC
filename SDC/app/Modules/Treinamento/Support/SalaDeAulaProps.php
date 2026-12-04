<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Treinamento\DTOs\EstadoTrilha;
use App\Modules\Treinamento\Enums\NotaAvaliacaoCurso;
use App\Modules\Treinamento\Enums\NotaRelevanciaCurso;
use App\Modules\Treinamento\Enums\SituacaoAvaliacaoCurso;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Resources\TurmaResource;
use App\Modules\Treinamento\Services\ConclusaoService;
use App\Modules\Treinamento\Services\TurmaService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

/**
 * Props da pagina da sala de aula, as mesmas nos dois escopos.
 */
final class SalaDeAulaProps
{
    /** Fuso das datas de aula (o mesmo do app); fixo para a contagem nao mudar com o servidor. */
    private const FUSO_DAS_AULAS = 'America/Sao_Paulo';

    /**
     * @return array<string, mixed>
     */
    public static function de(Treinamento $curso, EstadoTrilha $estado, string $escopo, ?Inscricao $inscricao = null): array
    {
        return [
            'curso' => [
                'id' => $curso->id,
                'slug' => $curso->link_publico_slug,
                'titulo' => $curso->titulo,
                'carga_horaria' => $curso->carga_horaria,
            ],
            'versao_rotulo' => VersoesDoCurso::rotuloDe($curso),
            'estado' => $estado->toArray(),
            'escopo' => $escopo,
            'turma' => $inscricao !== null ? self::turma($inscricao) : null,
            'avaliacao_final' => $inscricao !== null ? self::avaliacaoFinal($inscricao, $estado) : null,
            'notas_avaliacao' => NotaAvaliacaoCurso::toSelectArray(),
            'notas_relevancia' => NotaRelevanciaCurso::toSelectArray(),
        ];
    }

    /**
     * Turma da inscricao na sala: a sala so abre a partir do inicio das aulas
     * (aguardando_inicio) e o fim das aulas e so o prazo informado. Curso livre
     * nao tem calendario: nunca aguarda e nao mostra prazo. Turma pausada fica
     * fechada mesmo depois da data, e a data nao vale como contagem (pausada).
     *
     * @return array<string, mixed>
     */
    private static function turma(Inscricao $inscricao): array
    {
        $turma = app(TurmaService::class)->daInscricao($inscricao);
        $aguardando = ! $turma->aulasComecaram();
        $pausada = $turma->estaPausada();
        $comPrazo = $turma->temCalendario() && $turma->aulas_fim !== null;

        return [
            ...Arr::only(TurmaResource::doAluno($turma), ['nome', 'varias', 'aulas_inicio', 'aulas_fim']),
            'aguardando_inicio' => $aguardando,
            'pausada' => $pausada,
            'mensagem_inicio' => match (true) {
                $pausada => 'Turma pausada. A sala abre quando a turma for retomada.',
                $aguardando => 'As aulas começam em '.Turma::dataCurta($turma->aulas_inicio).'.',
                default => null,
            },
            'prazo_rotulo' => $comPrazo ? 'Prazo da turma: até '.Turma::dataCurta($turma->aulas_fim).'.' : null,
            // Pela data, nao por $aguardando: a sala tambem fecha por outros motivos (turma pausada)
            // e ai nao ha contagem. Aulas por comecar garantem aulas_inicio preenchido.
            ...(! $turma->aulasComecaram() ? self::contagemAteAsAulas($turma) : ['aulas_comecam_em' => null, 'segundos_para_inicio' => null]),
        ];
    }

    /**
     * Contagem regressiva da sala fechada (issue #88): ate 00:00 do dia de inicio das aulas em
     * Sao Paulo, o mesmo instante em que Turma::aulasComecaram passa a valer. Os segundos vem
     * do servidor para a contagem nao depender do relogio do aparelho do aluno.
     *
     * @return array{aulas_comecam_em: string, segundos_para_inicio: int}
     */
    private static function contagemAteAsAulas(Turma $turma): array
    {
        $inicio = CarbonImmutable::parse($turma->aulas_inicio->format('Y-m-d'), self::FUSO_DAS_AULAS)->startOfDay();

        return [
            'aulas_comecam_em' => $inicio->toIso8601String(),
            'segundos_para_inicio' => max(0, $inicio->getTimestamp() - now()->getTimestamp()),
        ];
    }

    /**
     * Etapa final da trilha, gerada pelo sistema depois da ultima pasta (o
     * professor nao cadastra nada): a avaliacao do curso. A situacao vem do
     * backend na carga; durante a visita a sala libera a etapa sozinha quando
     * a trilha fecha (estado.concluidos >= estado.total), e o envio recarrega
     * esta prop com a conclusao e o certificado.
     *
     * @return array<string, mixed>
     */
    private static function avaliacaoFinal(Inscricao $inscricao, EstadoTrilha $estado): array
    {
        // A reavaliacao feita ao abrir a sala ja atualizou concluido_em nesta
        // mesma instancia (ConclusaoService::registrar): sem refresh.
        $inscricao->load(['avaliacao', 'certificado']);
        $avaliacao = $inscricao->avaliacao;
        $certificado = $inscricao->certificado;
        // A regra de liberacao le a avaliacao pela inscricao: reaproveita a ja carregada.
        $certificado?->setRelation('inscricao', $inscricao);
        $requisitos = app(ConclusaoService::class)->requisitosCumpridos($inscricao, $estado);

        return [
            'situacao' => SituacaoAvaliacaoCurso::de($avaliacao !== null, $requisitos)->value,
            'concluido' => $inscricao->estaConcluida(),
            'concluido_em' => $inscricao->concluido_em?->toIso8601String(),
            'avaliacao' => $avaliacao === null ? null : [
                'nota' => $avaliacao->nota->value,
                'nota_label' => $avaliacao->nota->getLabel(),
                'nota_color' => $avaliacao->nota->getColor(),
                // NULL nas avaliacoes anteriores a pergunta de relevancia.
                'nota_relevancia' => $avaliacao->nota_relevancia?->value,
                'nota_relevancia_label' => $avaliacao->nota_relevancia?->getLabel(),
                'nota_relevancia_color' => $avaliacao->nota_relevancia?->getColor(),
                'comentario' => $avaliacao->comentario,
                'avaliado_em' => $avaliacao->created_at?->toIso8601String(),
            ],
            'certificado' => $certificado === null ? null : [
                'id' => $certificado->id,
                'disponivel' => $certificado->liberadoAoAluno(),
                'cancelado' => $certificado->estaCancelado(),
            ],
        ];
    }
}
