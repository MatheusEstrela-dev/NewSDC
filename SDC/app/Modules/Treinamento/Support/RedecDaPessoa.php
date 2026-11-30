<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Models\User;
use App\Modules\Compdec\Enums\TipoOrgao;
use Illuminate\Database\Eloquent\Model;

/**
 * REDEC da pessoa: servidor de orgao REDEC pelo numero do proprio orgao, os demais
 * servidores pelo municipio da lotacao e cidadao pelo municipio do cadastro. A
 * ponte municipio -> REDEC e cedec_municipio.Codmundv = municipios.codigo_ibge
 * (so MG), ambos no banco sdc (ver LotacaoDaPessoa). A lotacao e resolvida uma vez
 * por requisicao e pessoa (LotacaoDasPessoas); aqui nao ha estado, seguro sob Octane.
 */
final class RedecDaPessoa
{
    /** REDEC da pessoa, ou null quando a lotacao ou o municipio nao levam a nenhuma. */
    public static function redecId(Model $pessoa): ?int
    {
        return self::lotacao($pessoa)->redecId();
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

        return self::lotacao($servidor)->tipo() === TipoOrgao::CEDEC;
    }

    /** Municipio da lotacao (servidor) ou do cadastro (cidadao); null sem um dos dois. */
    public static function municipioId(Model $pessoa): ?int
    {
        return self::lotacao($pessoa)->municipioId();
    }

    /** Lotacao da pessoa, resolvida uma vez por requisicao. */
    public static function lotacao(Model $pessoa): LotacaoDaPessoa
    {
        return app(LotacaoDasPessoas::class)->de($pessoa);
    }
}
