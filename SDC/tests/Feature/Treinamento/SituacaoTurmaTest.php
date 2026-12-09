<?php

declare(strict_types=1);

namespace Tests\Feature\Treinamento;

use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Enums\SituacaoTurma;
use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Fixa o significado atual da situacao da turma (issue #88: "o status ja esta certo,
 * so validar com teste"). Derivada das datas, com dois estados manuais no topo:
 * Cancelada, depois Pausada. "Agendada" e a turma cujas INSCRICOES ainda nao
 * abriram (inscricoes_inicio no futuro); turma com aulas no futuro e inscricao
 * aberta e "Inscricoes abertas" (inscricao antecipada). O fim das aulas vira
 * "Encerrada" (a "Concluida" da reuniao); o proprio ultimo dia ainda e "Em andamento".
 *
 * Sem banco: turma e curso em memoria, com o dia fixo em HOJE.
 */
class SituacaoTurmaTest extends TreinamentoGestorTestCase
{
    private const HOJE = '2026-12-10';

    /**
     * @return array<string, array{0: array<string, string|null>, 1: SituacaoTurma, 2?: array{livre?: bool, cancelada?: bool, pausada?: bool, padrao?: bool}}>
     */
    public static function cenarios(): array
    {
        return [
            'agendada: inscricoes abrem no futuro' => [['inscricoes_inicio' => '2026-12-15', 'aulas_inicio' => '2026-12-20', 'aulas_fim' => '2026-12-30'], SituacaoTurma::AGENDADA],
            'padrao agendada mesmo sem datas de aula' => [['inscricoes_inicio' => '2026-12-11'], SituacaoTurma::AGENDADA, ['padrao' => true]],
            'extra sem datas de aula espera fechada' => [['inscricoes_inicio' => '2026-12-11'], SituacaoTurma::SEM_DATAS],
            'extra so com o inicio das aulas ainda e sem datas' => [['aulas_inicio' => '2026-12-20'], SituacaoTurma::SEM_DATAS],
            'aulas no futuro e inscricao aberta nao e agendada' => [['aulas_inicio' => '2026-12-20', 'aulas_fim' => '2026-12-30'], SituacaoTurma::INSCRICOES_ABERTAS],
            'inscricoes abrem hoje' => [['inscricoes_inicio' => self::HOJE, 'aulas_inicio' => '2026-12-20', 'aulas_fim' => '2026-12-30'], SituacaoTurma::INSCRICOES_ABERTAS],
            'padrao sem nenhuma data: aberta desde a publicacao' => [[], SituacaoTurma::INSCRICOES_ABERTAS, ['padrao' => true]],
            'extra sem nenhuma data: sem datas' => [[], SituacaoTurma::SEM_DATAS],
            'sem tutoria, extra sem datas tambem espera' => [[], SituacaoTurma::SEM_DATAS, ['livre' => true]],
            'pausada vence sem datas' => [[], SituacaoTurma::PAUSADA, ['pausada' => true]],
            'inscricoes fecharam e aulas nao comecaram' => [['inscricoes_fim' => '2026-12-09', 'aulas_inicio' => '2026-12-20', 'aulas_fim' => '2026-12-30'], SituacaoTurma::INSCRICOES_ENCERRADAS],
            'ultimo dia de inscricao ainda e aberta' => [['inscricoes_fim' => self::HOJE, 'aulas_inicio' => '2026-12-20', 'aulas_fim' => '2026-12-30'], SituacaoTurma::INSCRICOES_ABERTAS],
            'aulas comecam hoje' => [['aulas_inicio' => self::HOJE, 'aulas_fim' => '2026-12-30'], SituacaoTurma::EM_ANDAMENTO],
            'em andamento vence inscricao aberta' => [['inscricoes_fim' => '2026-12-31', 'aulas_inicio' => '2026-12-01', 'aulas_fim' => '2026-12-30'], SituacaoTurma::EM_ANDAMENTO],
            'ultimo dia de aula ainda e em andamento' => [['aulas_inicio' => '2026-12-01', 'aulas_fim' => self::HOJE], SituacaoTurma::EM_ANDAMENTO],
            'aulas terminaram ontem' => [['aulas_inicio' => '2026-12-01', 'aulas_fim' => '2026-12-09'], SituacaoTurma::ENCERRADA],
            'sem tutoria tambem fica em andamento' => [['aulas_inicio' => '2026-12-01', 'aulas_fim' => '2026-12-30'], SituacaoTurma::EM_ANDAMENTO, ['livre' => true]],
            'sem tutoria encerra pela data' => [['aulas_inicio' => '2026-12-01', 'aulas_fim' => '2026-12-09'], SituacaoTurma::ENCERRADA, ['livre' => true]],
            'cancelada vence as datas' => [['aulas_inicio' => '2026-12-01', 'aulas_fim' => '2026-12-09'], SituacaoTurma::CANCELADA, ['cancelada' => true]],
            'cancelada vence a pausa' => [['aulas_inicio' => '2026-12-20', 'aulas_fim' => '2026-12-30'], SituacaoTurma::CANCELADA, ['cancelada' => true, 'pausada' => true]],
            'pausada antes do inicio' => [['aulas_inicio' => '2026-12-20', 'aulas_fim' => '2026-12-30'], SituacaoTurma::PAUSADA, ['pausada' => true]],
            'pausada vence agendada' => [['inscricoes_inicio' => '2026-12-15', 'aulas_inicio' => '2026-12-20', 'aulas_fim' => '2026-12-30'], SituacaoTurma::PAUSADA, ['pausada' => true]],
            'pausada continua pausada depois da data de inicio' => [['aulas_inicio' => '2026-12-01', 'aulas_fim' => '2026-12-30'], SituacaoTurma::PAUSADA, ['pausada' => true]],
            'pausada vence encerrada' => [['aulas_inicio' => '2026-12-01', 'aulas_fim' => '2026-12-09'], SituacaoTurma::PAUSADA, ['pausada' => true]],
        ];
    }

    /**
     * @param  array<string, string|null>  $datas
     * @param  array{livre?: bool, cancelada?: bool, pausada?: bool, padrao?: bool}  $opcoes
     */
    #[DataProvider('cenarios')]
    public function test_situacao_da_turma(array $datas, SituacaoTurma $esperada, array $opcoes = []): void
    {
        $turma = $this->turma($datas, $opcoes);

        $this->assertSame($esperada, SituacaoTurma::de($turma, CarbonImmutable::parse(self::HOJE)->setTime(15, 30)));
    }

    public function test_rotulos_e_variantes_do_badge(): void
    {
        $esperado = [
            'SEM_DATAS' => ['Sem datas', 'neutral'],
            'AGENDADA' => ['Agendada', 'neutral'],
            'INSCRICOES_ABERTAS' => ['Inscrições abertas', 'success'],
            'INSCRICOES_ENCERRADAS' => ['Inscrições encerradas', 'warning'],
            'EM_ANDAMENTO' => ['Em andamento', 'info'],
            'ENCERRADA' => ['Encerrada', 'neutral'],
            'CANCELADA' => ['Cancelada', 'danger'],
            'PAUSADA' => ['Pausada', 'warning'],
        ];

        $atual = [];
        foreach (SituacaoTurma::cases() as $situacao) {
            $atual[$situacao->value] = [$situacao->getLabel(), $situacao->getVariant()];
        }

        $this->assertSame($esperado, $atual);
        $this->assertSame(array_keys($esperado), array_column(SituacaoTurma::toSelectArray(), 'value'));
    }

    public function test_pausada_fecha_inscricao_e_sala_mas_so_pausa_antes_do_inicio(): void
    {
        $hoje = CarbonImmutable::parse(self::HOJE);
        $futura = $this->turma(['aulas_inicio' => '2026-12-20', 'aulas_fim' => '2026-12-30']);
        $this->assertTrue($futura->podeSerPausada($hoje));
        $this->assertTrue($futura->recebeInscricao($hoje));

        $pausada = $this->turma(['aulas_inicio' => '2026-12-01', 'aulas_fim' => '2026-12-30'], ['pausada' => true]);
        $this->assertFalse($pausada->inscricoesAbertas($hoje));
        $this->assertFalse($pausada->aulasComecaram($hoje), 'A sala segue fechada depois da data.');
        $this->assertTrue($pausada->chegouOInicioDasAulas($hoje));
        $this->assertFalse($pausada->podeSerPausada($hoje));

        $comecou = $this->turma(['aulas_inicio' => self::HOJE, 'aulas_fim' => '2026-12-30']);
        $this->assertFalse($comecou->podeSerPausada($hoje));
    }

    /**
     * @param  array<string, string|null>  $datas
     * @param  array{livre?: bool, cancelada?: bool, pausada?: bool, padrao?: bool}  $opcoes
     */
    private function turma(array $datas, array $opcoes = []): Turma
    {
        $curso = new Treinamento([
            'tipo' => TipoTreinamento::CURSO->value,
            'modalidade' => ModalidadeTreinamento::EAD->value,
            'com_tutoria' => ! ($opcoes['livre'] ?? false),
        ]);

        $turma = new Turma(array_merge(['nome' => 'Turma de teste', 'padrao' => $opcoes['padrao'] ?? false], $datas));
        $turma->forceFill([
            'cancelada_em' => ($opcoes['cancelada'] ?? false) ? '2026-12-05 10:00:00' : null,
            'pausada_em' => ($opcoes['pausada'] ?? false) ? '2026-12-05 09:00:00' : null,
        ]);

        return $turma->setRelation('treinamento', $curso);
    }
}
