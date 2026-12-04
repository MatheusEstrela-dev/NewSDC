<?php

declare(strict_types=1);

use App\Support\Database\GuardaDeBancoDedicado;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tempo de cada item do conteudo, em minutos (issue #88, regra 12). A soma vira a
 * carga da pasta e e comparada com a carga do curso.
 *
 * NULLABLE no banco: itens antigos nao tem tempo e os cursos ja publicados seguem
 * funcionando. A obrigatoriedade fica no request do item e na verificacao de
 * publicacao (so numa publicacao nova).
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

        $this->conexao()->statement('ALTER TABLE treinamento.modulo_itens ADD COLUMN IF NOT EXISTS carga_horaria_minutos integer');
        $this->conexao()->statement('ALTER TABLE treinamento.modulo_itens DROP CONSTRAINT IF EXISTS modulo_itens_carga_horaria_minutos_check');
        $this->conexao()->statement('ALTER TABLE treinamento.modulo_itens ADD CONSTRAINT modulo_itens_carga_horaria_minutos_check CHECK (carga_horaria_minutos IS NULL OR carga_horaria_minutos > 0)');
        $this->conexao()->statement("COMMENT ON COLUMN treinamento.modulo_itens.carga_horaria_minutos IS 'Tempo do item em minutos; NULL = item antigo, ainda sem tempo'");
    }

    public function down(): void
    {
        if ($this->conexao()->getDriverName() !== 'pgsql') {
            return;
        }

        GuardaDeBancoDedicado::validar($this->conexao(), 'treinamento');

        $this->conexao()->statement('ALTER TABLE treinamento.modulo_itens DROP COLUMN IF EXISTS carga_horaria_minutos');
    }

    private function conexao(): Connection
    {
        return DB::connection($this->connection);
    }
};
