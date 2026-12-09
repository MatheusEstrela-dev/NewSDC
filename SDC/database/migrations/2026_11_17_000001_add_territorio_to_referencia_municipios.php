<?php

declare(strict_types=1);

use App\Modules\Medalhao\Support\TabelasGeo;
use App\Support\Database\ConexaoGeo;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;

/*
 * Territorio municipal (malha do IBGE) na copia de municipios que o PostGIS
 * le. O cruzamento por sede subconta: municipio cortado pela area com a sede
 * fora ficava de fora do alerta.
 *
 * Vai em referencia.municipios, e nao em public.municipios, porque e ela que
 * as consultas geo leem pela ConexaoGeo: no sdc com o geo desligado, no
 * sdc_geoespacial com ele ligado. O nome nao e `geom` porque essa coluna ja
 * existe ali e e a SEDE (ponto gerado de latitude/longitude).
 *
 * O SincronizadorReferencia so reescreve as colunas que copia do sdc, entao a
 * malha carregada sobrevive as sincronizacoes. Quem carrega o dado e o comando
 * municipios:importar-malha.
 */
return new class extends Migration
{
    public function up(): void
    {
        $db = ConexaoGeo::conexao();

        if (! $this->temReferencia($db)) {
            return;
        }

        $tabela = TabelasGeo::municipios();

        $db->statement("ALTER TABLE {$tabela} ADD COLUMN IF NOT EXISTS territorio geometry(MultiPolygon, 4326) NULL");
        $db->statement("CREATE INDEX IF NOT EXISTS idx_referencia_municipios_territorio ON {$tabela} USING GIST (territorio)");
    }

    public function down(): void
    {
        $db = ConexaoGeo::conexao();

        if (! $this->temReferencia($db)) {
            return;
        }

        // O indice GIST cai junto com a coluna.
        $db->statement('ALTER TABLE '.TabelasGeo::municipios().' DROP COLUMN IF EXISTS territorio');
    }

    /**
     * Fora do Postgres (sqlite dos testes) nao ha PostGIS; e um banco geo
     * recem-criado ainda nao tem a tabela quando o migrate do sdc roda.
     */
    private function temReferencia(Connection $db): bool
    {
        return $db->getDriverName() === 'pgsql'
            && $db->scalar('SELECT to_regclass(?) IS NOT NULL', [TabelasGeo::municipios()]);
    }
};
