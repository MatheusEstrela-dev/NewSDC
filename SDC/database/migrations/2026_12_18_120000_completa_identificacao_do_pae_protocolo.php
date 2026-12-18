<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Completa as Informacoes basicas do protocolo em bancos que rodaram a primeira
 * versao da 2026_12_15_120000_refatora_pae_checklist_anexos.
 *
 * Aquela migration foi editada depois de ja ter rodado (16/12, "Informacoes basicas
 * volta para a pasta do protocolo") e ganhou quatro colunas novas. Banco que ja a
 * tinha executado nao roda de novo, ficou sem elas e salvar as Informacoes basicas
 * dava "column coord_mun_def_civ does not exist" (500).
 *
 * Idempotente: so cria a coluna que falta. Banco que rodou a versao atual da
 * migration (todas as colunas ja existem) nao muda nada.
 *
 * Os valores vem do formulario antigo (pae_forms), pela mesma regra da migration
 * principal: o preenchido mais recente; a COMPDEC completa a Defesa Civil quando
 * ela falta. So preenche o que estiver vazio no protocolo.
 */
return new class extends Migration
{
    private const COLUNAS = ['coord_mun_def_civ', 'metodo_construtivo', 'num_zas', 'nivel_emergencia'];

    public function up(): void
    {
        $faltando = array_values(array_filter(
            self::COLUNAS,
            fn (string $coluna) => ! Schema::hasColumn('pae_protocolos', $coluna),
        ));

        if ($faltando === []) {
            return;
        }

        Schema::table('pae_protocolos', function (Blueprint $table) use ($faltando): void {
            if (in_array('coord_mun_def_civ', $faltando, true)) {
                $table->string('coord_mun_def_civ', 255)->nullable();
            }
            if (in_array('metodo_construtivo', $faltando, true)) {
                $table->string('metodo_construtivo', 100)->nullable();
            }
            if (in_array('num_zas', $faltando, true)) {
                $table->integer('num_zas')->nullable();
            }
            if (in_array('nivel_emergencia', $faltando, true)) {
                $table->smallInteger('nivel_emergencia')->nullable()->comment('0 sem emergencia, 1 alerta, 2 a 4 niveis 1 a 3');
            }
        });

        if (! $this->formularioAntigoTemOsCampos()) {
            return;
        }

        DB::statement(<<<'SQL'
            WITH ficha AS (
                SELECT f.pae_protocolo_id,
                    (ARRAY_AGG(TRIM(f.coord_mun_def_civ) ORDER BY f.id DESC) FILTER (WHERE TRIM(f.coord_mun_def_civ) <> ''))[1] AS def_civ,
                    (ARRAY_AGG(TRIM(f.coord_mun_compdec) ORDER BY f.id DESC) FILTER (WHERE TRIM(f.coord_mun_compdec) <> ''))[1] AS compdec,
                    (ARRAY_AGG(TRIM(f.metodo_construtivo) ORDER BY f.id DESC) FILTER (WHERE TRIM(f.metodo_construtivo) <> ''))[1] AS metodo,
                    (ARRAY_AGG(f.num_zas ORDER BY f.id DESC) FILTER (WHERE f.num_zas IS NOT NULL))[1] AS zas,
                    (ARRAY_AGG(f.nivel_emergencia ORDER BY f.id DESC) FILTER (WHERE f.nivel_emergencia IS NOT NULL))[1] AS nivel
                FROM pae_forms f
                WHERE f.deleted_at IS NULL AND f.pae_protocolo_id IS NOT NULL
                GROUP BY f.pae_protocolo_id
            )
            UPDATE pae_protocolos p
            SET coord_mun_def_civ = COALESCE(p.coord_mun_def_civ, LEFT(COALESCE(ficha.def_civ, ficha.compdec), 255)),
                metodo_construtivo = COALESCE(p.metodo_construtivo, LEFT(ficha.metodo, 100)),
                num_zas = COALESCE(p.num_zas, ficha.zas),
                nivel_emergencia = COALESCE(p.nivel_emergencia, ficha.nivel)
            FROM ficha
            WHERE ficha.pae_protocolo_id = p.id
            SQL);
    }

    /**
     * Nada a desfazer aqui: as colunas pertencem a 2026_12_15_120000, cujo down()
     * ja as remove. Apagar daqui tiraria dados de bancos que as tinham desde aquela.
     */
    public function down(): void
    {
    }

    private function formularioAntigoTemOsCampos(): bool
    {
        if (! Schema::hasTable('pae_forms')) {
            return false;
        }

        foreach (['pae_protocolo_id', 'deleted_at', 'coord_mun_def_civ', 'coord_mun_compdec', 'metodo_construtivo', 'num_zas', 'nivel_emergencia'] as $coluna) {
            if (! Schema::hasColumn('pae_forms', $coluna)) {
                return false;
            }
        }

        return true;
    }
};
