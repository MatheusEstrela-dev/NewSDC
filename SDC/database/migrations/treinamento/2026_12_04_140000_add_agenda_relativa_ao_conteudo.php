<?php

declare(strict_types=1);

use App\Support\Database\GuardaDeBancoDedicado;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Datas do conteudo relativas ao inicio de cada turma (issue #88, regra 8: as datas sao da
 * turma, o conteudo e o mesmo para todas). O item guarda "Dia N as HH:MM" (Dia 1 = primeiro
 * dia de aula) e, opcionalmente, ate quando; cada turma com inicio recebe no cronograma a data
 * calculada a partir do proprio inicio (CronogramaRelativoService).
 *
 * curso_cronogramas.ajustada marca a data que o gestor mudou so naquela turma, na Gestao: o
 * recalculo nao a toca. Entrada apagada na Gestao com ajustada = true fica como marca de que o
 * item nao tem data naquela turma.
 *
 * Dados antigos: o dia relativo sai da data do item na turma padrao (quando ela tem inicio e a
 * data nao e anterior a ele); a entrada que nao bate com o calculo fica ajustada, para nada
 * mudar de lugar sozinho.
 *
 * Roda so contra a conexao do Treinamento:
 *   php artisan migrate --database=pgsql_treinamento --path=database/migrations/treinamento
 */
return new class extends Migration
{
    protected $connection = 'pgsql_treinamento';

    public function up(): void
    {
        if ($this->conexao()->getDriverName() !== 'pgsql') {
            return;
        }

        GuardaDeBancoDedicado::validar($this->conexao(), 'treinamento');
        $db = $this->conexao();

        $db->statement('ALTER TABLE treinamento.modulo_itens ADD COLUMN IF NOT EXISTS agenda_dia smallint');
        $db->statement('ALTER TABLE treinamento.modulo_itens ADD COLUMN IF NOT EXISTS agenda_hora time');
        $db->statement('ALTER TABLE treinamento.modulo_itens ADD COLUMN IF NOT EXISTS agenda_dia_fim smallint');
        $db->statement('ALTER TABLE treinamento.modulo_itens ADD COLUMN IF NOT EXISTS agenda_hora_fim time');
        $db->statement('ALTER TABLE treinamento.modulo_itens DROP CONSTRAINT IF EXISTS modulo_itens_agenda_check');
        $db->statement(<<<'SQL'
            ALTER TABLE treinamento.modulo_itens ADD CONSTRAINT modulo_itens_agenda_check CHECK (
                (agenda_dia IS NULL AND agenda_hora IS NULL AND agenda_dia_fim IS NULL AND agenda_hora_fim IS NULL)
                OR (agenda_dia >= 1 AND agenda_hora IS NOT NULL
                    AND (agenda_dia_fim IS NULL) = (agenda_hora_fim IS NULL)
                    AND (agenda_dia_fim IS NULL OR agenda_dia_fim > agenda_dia
                         OR (agenda_dia_fim = agenda_dia AND agenda_hora_fim >= agenda_hora)))
            )
            SQL);
        $db->statement("COMMENT ON COLUMN treinamento.modulo_itens.agenda_dia IS 'Dia do item no cronograma, contado do inicio das aulas de cada turma (1 = primeiro dia); NULL = sem data'");
        $db->statement("COMMENT ON COLUMN treinamento.modulo_itens.agenda_dia_fim IS 'Dia do termino (opcional), contado do mesmo jeito'");

        $db->statement('ALTER TABLE treinamento.curso_cronogramas ADD COLUMN IF NOT EXISTS ajustada boolean NOT NULL DEFAULT false');
        $db->statement("COMMENT ON COLUMN treinamento.curso_cronogramas.ajustada IS 'Data mudada so nesta turma, na Gestao: o calculo pelo dia do conteudo nao a toca'");

        // Dia relativo dos itens a partir da data deles na turma padrao.
        $db->statement(<<<'SQL'
            UPDATE treinamento.modulo_itens i
               SET agenda_dia = (c.inicio::date - t.aulas_inicio) + 1,
                   agenda_hora = date_trunc('minute', c.inicio)::time,
                   agenda_dia_fim = CASE WHEN c.fim IS NOT NULL AND c.fim::date >= t.aulas_inicio THEN (c.fim::date - t.aulas_inicio) + 1 END,
                   agenda_hora_fim = CASE WHEN c.fim IS NOT NULL AND c.fim::date >= t.aulas_inicio THEN date_trunc('minute', c.fim)::time END
              FROM treinamento.curso_cronogramas c
              JOIN treinamento.turmas t ON t.id = c.turma_id AND t.padrao
             WHERE c.modulo_item_id = i.id
               AND c.deleted_at IS NULL
               AND i.agenda_dia IS NULL
               AND t.aulas_inicio IS NOT NULL
               AND c.inicio::date >= t.aulas_inicio
               AND (c.fim IS NULL OR c.fim >= c.inicio)
            SQL);

        // O que nao bate com o calculo fica como esta (ajustada na turma).
        $db->statement(<<<'SQL'
            UPDATE treinamento.curso_cronogramas c
               SET ajustada = true
              FROM treinamento.modulo_itens i, treinamento.turmas t
             WHERE c.modulo_item_id = i.id
               AND t.id = c.turma_id
               AND c.deleted_at IS NULL
               AND (
                    i.agenda_dia IS NULL
                    OR t.aulas_inicio IS NULL
                    OR c.inicio IS DISTINCT FROM (t.aulas_inicio + (i.agenda_dia - 1) + i.agenda_hora)
                    OR c.fim IS DISTINCT FROM (CASE WHEN i.agenda_dia_fim IS NOT NULL THEN t.aulas_inicio + (i.agenda_dia_fim - 1) + i.agenda_hora_fim END)
               )
            SQL);
    }

    public function down(): void
    {
        if ($this->conexao()->getDriverName() !== 'pgsql') {
            return;
        }

        GuardaDeBancoDedicado::validar($this->conexao(), 'treinamento');

        $this->conexao()->statement('ALTER TABLE treinamento.curso_cronogramas DROP COLUMN IF EXISTS ajustada');
        $this->conexao()->statement('ALTER TABLE treinamento.modulo_itens DROP CONSTRAINT IF EXISTS modulo_itens_agenda_check');
        foreach (['agenda_dia', 'agenda_hora', 'agenda_dia_fim', 'agenda_hora_fim'] as $coluna) {
            $this->conexao()->statement('ALTER TABLE treinamento.modulo_itens DROP COLUMN IF EXISTS '.$coluna);
        }
    }

    private function conexao(): Connection
    {
        return DB::connection($this->connection);
    }
};
