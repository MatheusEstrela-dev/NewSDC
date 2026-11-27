<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Models\User;
use App\Modules\Compdec\Enums\TipoOrgao;
use App\Modules\Treinamento\Models\Cidadao;
use App\Support\Perfil\OrgaoDeLotacao;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * REDEC da pessoa: servidor de orgao REDEC pelo numero do proprio orgao, os demais
 * servidores pelo municipio da lotacao e cidadao pelo municipio do cadastro. A
 * ponte municipio -> REDEC e cedec_municipio.Codmundv = municipios.codigo_ibge
 * (so MG), ambos no banco sdc: uma consulta de uma linha, sem JOIN com o
 * banco do treinamento. Sem estado, seguro sob Octane.
 */
final class RedecDaPessoa
{
    /** Codigo das REDECs de MG em compdec_orgaos: o numero e o mesmo de dec_redecs.id. */
    private const CODIGO_REDEC = '/^REDEC-MG-(\d{2})$/';

    /** REDEC da pessoa, ou null quando a lotacao ou o municipio nao levam a nenhuma. */
    public static function redecId(Model $pessoa): ?int
    {
        $orgao = $pessoa instanceof User ? OrgaoDeLotacao::resolver($pessoa) : null;

        if ($orgao?->tipo === TipoOrgao::REDEC) {
            return preg_match(self::CODIGO_REDEC, (string) $orgao->codigo, $partes) === 1 ? (int) $partes[1] : null;
        }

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
     * Central e so quem esta lotado em orgao do tipo CEDEC: sem lotacao, ou com
     * cadastro incompleto, a pessoa nao e central (e nao tem REDEC). Quem chama
     * garante que e servidor; cargo citizen nunca e central.
     */
    public static function ehCedecCentral(User $servidor): bool
    {
        if ($servidor->hasRole('citizen')) {
            return false;
        }

        return OrgaoDeLotacao::resolver($servidor)?->tipo === TipoOrgao::CEDEC;
    }

    /** Municipio da lotacao (servidor) ou do cadastro (cidadao); null sem um dos dois. */
    public static function municipioId(Model $pessoa): ?int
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
