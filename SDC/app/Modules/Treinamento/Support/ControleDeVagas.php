<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\TurmaService;
use DomainException;
use Illuminate\Database\Connection;
use LogicException;

/**
 * Vaga so e segura com a linha travada.
 *
 * Contar inscricoes aprovadas e depois inserir, sem lock, deixa duas requests
 * simultaneas passarem pela mesma ultima vaga (a contagem de uma nao ve a
 * insercao da outra). Aqui a linha do treinamento e travada com SELECT ... FOR
 * UPDATE e, depois dela, a da turma (que guarda o limite): a segunda request
 * espera e enxerga a inscricao da primeira.
 *
 * A ordem treinamento -> turmas (por id) e a MESMA que o codigo antigo comecou a
 * usar (ele trava so o treinamento): assim o codigo antigo e o novo se
 * serializam durante o deploy rolling, e dois comandos que travam turmas nao
 * se enroscam.
 *
 * Exige transacao aberta na conexao do Treinamento: fora dela o FOR UPDATE
 * solta o lock no fim da propria instrucao e nao protege nada.
 *
 * Sob Swoole o lock vale so para a conexao que o obteve, e a Connection e
 * resolvida a cada uso (ConexaoTreinamento): nada fica em propriedade estatica,
 * para nao vazar entre coroutines.
 */
final class ControleDeVagas
{
    /** Motivo unico de turma sem vaga: inscrever, aprovar e a escolha da turma dizem o mesmo. */
    public const SEM_VAGA = 'Não há mais vagas nesta turma.';

    /**
     * Trava o limite de vagas da turma e devolve o que ele diz hoje.
     *
     * @return array{limite: int|null, ocupadas: int, restantes: int|null}
     *         limite/restantes null = ilimitado (vagas NULL)
     */
    public static function contagemDaTurmaComTrava(Turma $turma): array
    {
        $id = (int) $turma->getKey();
        $limites = self::travarTurmas((int) $turma->treinamento_id, [$id]);

        if (! array_key_exists($id, $limites)) {
            throw new DomainException('Esta turma não está mais disponível.');
        }

        if ($limites[$id]['cancelada']) {
            throw new DomainException('Esta turma foi cancelada.');
        }

        $ocupadas = Inscricao::query()
            ->where('turma_id', $id)
            ->where('status', StatusInscricao::APROVADA->value)
            ->count();

        $limite = $limites[$id]['vagas'];

        return [
            'limite' => $limite,
            'ocupadas' => $ocupadas,
            'restantes' => $limite === null ? null : max(0, $limite - $ocupadas),
        ];
    }

    /**
     * Trava e recusa quando nao sobrou vaga. Mensagem unica para inscrever() e
     * aprovar(): o aluno e o gestor leem o mesmo motivo.
     */
    public static function exigirVagaNaTurmaComTrava(Turma $turma): void
    {
        $restantes = self::contagemDaTurmaComTrava($turma)['restantes'];

        if ($restantes === null || $restantes > 0) {
            return;
        }

        throw new DomainException(self::SEM_VAGA);
    }

    /**
     * Vagas da turma padrao, que espelha o numero_vagas do treinamento: quem
     * ainda pensa em vagas por curso (GestaoCursoComandos) segue certo.
     *
     * @return array{limite: int|null, ocupadas: int, restantes: int|null}
     */
    public static function contagemComTrava(Treinamento $curso): array
    {
        return self::contagemDaTurmaComTrava(app(TurmaService::class)->padraoDe($curso));
    }

    public static function exigirVagaComTrava(Treinamento $curso): void
    {
        self::exigirVagaNaTurmaComTrava(app(TurmaService::class)->padraoDe($curso));
    }

    /**
     * Trava o treinamento e depois as turmas, em ordem de id.
     *
     * @param  list<int>  $turmaIds
     * @return array<int, array{vagas: int|null, cancelada: bool}> id da turma => vagas lidas sob a trava
     *         (null = ilimitado) e se ja esta cancelada; turma que nao existe mais nao aparece
     */
    public static function travarTurmas(int $treinamentoId, array $turmaIds): array
    {
        $conexao = self::conexaoEmTransacao();

        $curso = $conexao->selectOne(
            'SELECT id FROM treinamento.treinamentos WHERE id = ? FOR UPDATE',
            [$treinamentoId],
            false,
        );

        if ($curso === null) {
            throw new DomainException('Este treinamento não está mais disponível.');
        }

        $turmaIds = array_values(array_unique(array_map('intval', $turmaIds)));
        sort($turmaIds);
        $marcadores = implode(', ', array_fill(0, count($turmaIds), '?'));

        $limites = [];
        foreach ($conexao->select(
            "SELECT id, vagas, cancelada_em FROM treinamento.turmas WHERE treinamento_id = ? AND id IN ({$marcadores}) ORDER BY id FOR UPDATE",
            [$treinamentoId, ...$turmaIds],
            false,
        ) as $linha) {
            $limites[(int) $linha->id] = [
                'vagas' => $linha->vagas === null ? null : (int) $linha->vagas,
                'cancelada' => $linha->cancelada_em !== null,
            ];
        }

        return $limites;
    }

    private static function conexaoEmTransacao(): Connection
    {
        $conexao = ConexaoTreinamento::conexao();

        if ($conexao->transactionLevel() < 1) {
            throw new LogicException('ControleDeVagas exige transacao aberta na conexao do Treinamento.');
        }

        return $conexao;
    }
}
