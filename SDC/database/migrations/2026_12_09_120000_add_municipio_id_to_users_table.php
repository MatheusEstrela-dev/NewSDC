<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Municipio vinculado do usuario (o legado tinha users.municipio_id). O orgao principal diz a
 * LOTACAO; o municipio diz onde a pessoa atua. Em COMPDEC e sempre o municipio do orgao
 * (o UserObserver sincroniza); em REDEC e CEDEC, que nao tem municipio, e escolhido na edicao
 * do usuario e e nele que a pessoa grava o que e municipal (ex.: abrir PMDA).
 *
 * Historico: a coluna fica em users, entao cada troca entra na auditoria que ja existe
 * (log.audit_logs e log.permission_audit_log, pelo UserObserver) e na linha do tempo do usuario.
 *
 * Dados atuais: quem esta lotado em COMPDEC recebe o municipio do orgao.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('municipio_id')->nullable()->index()->constrained('municipios')->nullOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("COMMENT ON COLUMN users.municipio_id IS 'Municipio vinculado: em COMPDEC o do orgao principal; em REDEC/CEDEC escolhido na edicao do usuario'");
        }

        DB::statement(<<<'SQL'
            UPDATE users
               SET municipio_id = o.municipio_id
              FROM compdec_orgaos o
             WHERE o.id = users.orgao_principal_id
               AND o.tipo = 'compdec'
               AND o.municipio_id IS NOT NULL
            SQL);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('municipio_id');
        });
    }
};
