<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A conclusao preliminar (CP.1 a CP.5) sai do checklist GMG 83: o fluxo se decide
 * pelas respostas e por R.1 a R.3 (AvaliacaoChecklist). Com ela sai o tipo de item
 * "marcacao", que so ela usava.
 *
 * O catalogo (database/data/pae_checklist_gmg83.php) e a 2026_11_17_120000 ja nascem
 * sem ela; esta limpa o banco que a recebeu. Idempotente. Os retratos ja guardados
 * (decisao, notificacao e certificado) ficam como estao: sao historico.
 */
return new class extends Migration
{
    public function up(): void
    {
        $itens = DB::table('pae_checklist_itens')->where('tipo', 'marcacao')->pluck('id');
        if ($itens->isNotEmpty()) {
            DB::table('pae_checklist_respostas')->whereIn('item_id', $itens)->delete();
            DB::table('pae_checklist_itens')->whereIn('id', $itens)->delete();
        }

        DB::statement('ALTER TABLE pae_checklist_itens DROP CONSTRAINT IF EXISTS pae_checklist_item_tipo_check');
        DB::statement("ALTER TABLE pae_checklist_itens ADD CONSTRAINT pae_checklist_item_tipo_check CHECK (tipo IN ('resposta', 'texto'))");
    }

    /** Devolve so a regra do banco: as opcoes e o que foi marcado nelas nao voltam. */
    public function down(): void
    {
        DB::statement('ALTER TABLE pae_checklist_itens DROP CONSTRAINT IF EXISTS pae_checklist_item_tipo_check');
        DB::statement("ALTER TABLE pae_checklist_itens ADD CONSTRAINT pae_checklist_item_tipo_check CHECK (tipo IN ('resposta', 'marcacao', 'texto'))");
    }
};
