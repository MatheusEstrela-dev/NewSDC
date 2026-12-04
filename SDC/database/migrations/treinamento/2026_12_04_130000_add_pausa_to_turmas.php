<?php

declare(strict_types=1);

use App\Support\Database\GuardaDeBancoDedicado;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pausa da turma (issue #88): pausada_em e pausada_por em treinamento.turmas.
 *
 * Pausar e reversivel: Retomar limpa as duas colunas. Enquanto pausada a turma
 * nao recebe inscricao nova e a sala nao abre (Turma::estaPausada).
 *
 * Colunas nullable e DDL idempotente: o codigo antigo, que nao as conhece, segue
 * gravando durante o deploy rolling. pausada_por sem FK, como cancelada_por:
 * users vive no sdc (outro banco).
 *
 * Roda so na conexao do Treinamento:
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

        $this->exec('ALTER TABLE treinamento.turmas ADD COLUMN IF NOT EXISTS pausada_em timestamp(0)');
        $this->exec('ALTER TABLE treinamento.turmas ADD COLUMN IF NOT EXISTS pausada_por bigint');
        $this->exec('CREATE INDEX IF NOT EXISTS turmas_pausada_por_fkidx ON treinamento.turmas (pausada_por)');
        $this->exec("COMMENT ON COLUMN treinamento.turmas.pausada_em IS 'Turma pausada: sem inscricao nova e com a sala fechada. NULL = nao pausada'");
    }

    public function down(): void
    {
        if ($this->conexao()->getDriverName() !== 'pgsql') {
            return;
        }

        GuardaDeBancoDedicado::validar($this->conexao(), 'treinamento');

        $this->exec('DROP INDEX IF EXISTS treinamento.turmas_pausada_por_fkidx');
        $this->exec('ALTER TABLE treinamento.turmas DROP COLUMN IF EXISTS pausada_por');
        $this->exec('ALTER TABLE treinamento.turmas DROP COLUMN IF EXISTS pausada_em');
    }

    private function conexao(): Connection
    {
        return DB::connection($this->connection);
    }

    private function exec(string $sql): void
    {
        $this->conexao()->statement($sql);
    }
};
