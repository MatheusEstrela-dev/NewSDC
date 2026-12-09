<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Resources;

use App\Modules\Treinamento\Models\Turma;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Turma para a tela. Sem URL nenhuma: as rotas sao montadas pelo front. Para
 * listas, carregue as turmas com a contagem (Treinamento::comTurmas ou
 * TurmaService::daVersao): "ocupadas" usa o withCount quando veio.
 *
 * @mixin Turma
 */
class TurmaResource extends JsonResource
{
    /** Visao do gestor. */
    public function toArray(Request $request): array
    {
        $turma = $this->resource;
        $situacao = $turma->situacao();
        $ocupadas = $turma->totalDeAprovadas();

        return [
            'id' => $turma->id,
            'nome' => $turma->nome,
            'padrao' => (bool) $turma->padrao,
            'situacao' => $situacao->value,
            'situacao_label' => $situacao->getLabel(),
            'situacao_variant' => $situacao->getVariant(),
            'inscricoes_inicio' => $turma->inscricoes_inicio?->toDateString(),
            'inscricoes_fim' => $turma->inscricoes_fim?->toDateString(),
            'aulas_inicio' => $turma->aulas_inicio?->toDateString(),
            'aulas_fim' => $turma->aulas_fim?->toDateString(),
            'vagas' => $turma->vagas,
            'ocupadas' => $ocupadas,
            'vagas_restantes' => $turma->vagasRestantes(),
            'recebe_inscricao' => $turma->recebeInscricao(),
            'cancelada' => $turma->estaCancelada(),
            'cancelada_em' => $turma->cancelada_em?->toIso8601String(),
            'cancelamento_motivo' => $turma->cancelamento_motivo,
            'pode_cancelar' => ! $turma->padrao && ! $turma->estaCancelada() && ! $turma->temInscritosAtivos(),
            'pausada' => $turma->estaPausada(),
            'pausada_em' => $turma->pausada_em?->toIso8601String(),
            'pode_pausar' => $turma->podeSerPausada(),
            'pode_retomar' => $turma->estaPausada() && ! $turma->estaCancelada(),
            'rotulo_aulas' => self::rotuloDasAulas($turma),
            'rotulo_inscricoes' => self::rotuloDasInscricoes($turma),
            'rotulo_vagas' => self::rotuloDasVagas($turma),
        ];
    }

    /**
     * Escolha do aluno na inscricao.
     *
     * @param  Collection<int, Turma>  $turmas
     * @return list<array{id: int, nome: string, rotulo_aulas: string, rotulo_inscricoes: ?string, vagas_restantes: ?int, rotulo_vagas: string}>
     */
    public static function opcoes(Collection $turmas): array
    {
        return $turmas->map(fn (Turma $turma) => [
            'id' => $turma->id,
            'nome' => $turma->nome,
            'rotulo_aulas' => self::rotuloDasAulas($turma),
            'rotulo_inscricoes' => self::rotuloDasInscricoes($turma),
            'vagas_restantes' => $turma->vagasRestantes(),
            'rotulo_vagas' => self::rotuloDasVagas($turma),
        ])->values()->all();
    }

    /**
     * Turma na aba Turmas dos detalhes do curso: situacao, datas e vagas, sem os
     * controles do gestor (pausar, cancelar, motivo).
     *
     * @return array{id: int, nome: string, situacao: string, situacao_label: string, situacao_variant: string, rotulo_aulas: string, rotulo_inscricoes: ?string, rotulo_vagas: string, cancelada: bool}
     */
    public static function resumo(Turma $turma): array
    {
        $situacao = $turma->situacao();

        return [
            'id' => $turma->id,
            'nome' => $turma->nome,
            'situacao' => $situacao->value,
            'situacao_label' => $situacao->getLabel(),
            'situacao_variant' => $situacao->getVariant(),
            'rotulo_aulas' => self::rotuloDasAulas($turma),
            'rotulo_inscricoes' => self::rotuloDasInscricoes($turma),
            'rotulo_vagas' => self::rotuloDasVagas($turma),
            'cancelada' => $turma->estaCancelada(),
        ];
    }

    /**
     * A turma do aluno: minha inscricao e sala.
     *
     * @return array{id: int, nome: string, varias: bool, aulas_inicio: ?string, aulas_fim: ?string, rotulo_aulas: string}
     */
    public static function doAluno(Turma $turma): array
    {
        return [
            'id' => $turma->id,
            'nome' => $turma->nome,
            'varias' => (bool) $turma->treinamento?->admiteVariasTurmas(),
            'aulas_inicio' => $turma->aulas_inicio?->toDateString(),
            'aulas_fim' => $turma->aulas_fim?->toDateString(),
            'rotulo_aulas' => self::rotuloDasAulas($turma),
        ];
    }

    private static function rotuloDasAulas(Turma $turma): string
    {
        $inicio = Turma::dataCurta($turma->aulas_inicio);
        $fim = Turma::dataCurta($turma->aulas_fim);

        return match (true) {
            $inicio !== null && $fim !== null => "Aulas de {$inicio} a {$fim}",
            $inicio !== null => "Aulas a partir de {$inicio}",
            $fim !== null => "Aulas até {$fim}",
            default => 'Sem datas definidas',
        };
    }

    private static function rotuloDasInscricoes(Turma $turma): ?string
    {
        $inicio = Turma::dataCurta($turma->inscricoes_inicio);
        $fim = Turma::dataCurta($turma->inscricoes_fim);

        return match (true) {
            $inicio !== null && $fim !== null => "Inscrições de {$inicio} a {$fim}",
            $fim !== null => "Inscrições até {$fim}",
            $inicio !== null => "Inscrições a partir de {$inicio}",
            default => null,
        };
    }

    private static function rotuloDasVagas(Turma $turma): string
    {
        $restantes = $turma->vagasRestantes();

        return match (true) {
            $restantes === null => 'Vagas ilimitadas',
            $restantes === 0 => 'Sem vagas',
            $restantes === 1 => '1 vaga',
            default => "{$restantes} vagas",
        };
    }
}
