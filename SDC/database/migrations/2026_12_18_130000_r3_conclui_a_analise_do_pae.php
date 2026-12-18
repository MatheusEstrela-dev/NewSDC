<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * R.3 ("Ha inconsistencia capaz de comprometer imediatamente a aprovacao?") deixa de
 * ser pendencia do empreendedor: e a conclusao do analista que leva ao 1o ciclo de
 * notificacao, como R.1 e R.2 resumem o checklist. A regra mora em AvaliacaoChecklist.
 *
 * A 2026_12_15_120000 ja nasce assim; esta corrige o banco que a rodou antes.
 * Idempotente: so mexe se o item ainda tem resposta desfavoravel.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('pae_checklist_itens')->where('codigo', 'R.3')->whereNotNull('resposta_desfavoravel')
            ->update(['resposta_desfavoravel' => null, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('pae_checklist_itens')->where('codigo', 'R.3')->whereNull('resposta_desfavoravel')
            ->update(['resposta_desfavoravel' => 'sim', 'updated_at' => now()]);
    }
};
