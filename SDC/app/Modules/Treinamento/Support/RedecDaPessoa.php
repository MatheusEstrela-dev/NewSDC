<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Models\User;
use App\Modules\Treinamento\Models\Cidadao;
use App\Support\Perfil\OrgaoDeLotacao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * REDEC da pessoa: servidor pelo municipio da lotacao, cidadao pelo municipio
 * do cadastro. A ponte municipio -> REDEC e cedec_municipio.Codmundv = municipios.codigo_ibge
 * (so MG), ambos no banco sdc: uma consulta de uma linha, sem JOIN com o
 * banco do treinamento. Sem estado, seguro sob Octane.
 */
final class RedecDaPessoa
{
    /** REDEC da pessoa, ou null quando nao ha municipio ou o municipio nao tem REDEC. */
    public static function redecId(Model $pessoa): ?int
    {
        $municipioId = self::municipioId($pessoa);

        if ($municipioId === null) {
            return null;
        }

        $redecId = DB::table('municipios')
            ->join('cedec_municipio', 'cedec_municipio.Codmundv', '=', 'municipios.codigo_ibge')
            ->where('municipios.id', $municipioId)
            ->where('municipios.uf', 'MG')
            ->value('cedec_municipio.redec_id');

        return $redecId !== null ? (int) $redecId : null;
    }

    /**
     * Servidor sem lotacao municipal resolvida e do CEDEC central (ambito estadual).
     * Quem chama garante que e servidor; Cidadao nunca e central, e servidor com
     * cargo citizen tambem nao (sem lotacao, simplesmente nao tem REDEC).
     */
    public static function ehCedecCentral(User $servidor): bool
    {
        if ($servidor->hasRole('citizen')) {
            return false;
        }

        return OrgaoDeLotacao::municipioId($servidor) === null;
    }

    private static function municipioId(Model $pessoa): ?int
    {
        if ($pessoa instanceof Cidadao) {
            return $pessoa->municipio_id !== null ? (int) $pessoa->municipio_id : null;
        }

        if ($pessoa instanceof User) {
            return OrgaoDeLotacao::municipioId($pessoa);
        }

        return null;
    }
}
