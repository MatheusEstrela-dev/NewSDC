<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Models\User;
use App\Modules\Compdec\Enums\TipoOrgao;
use App\Support\Perfil\OrgaoDeLotacao;
use Illuminate\Database\Eloquent\Model;

/**
 * Municipio da COMPDEC da pessoa: servidor lotado em orgao do tipo COMPDEC pelo
 * municipio da lotacao, cidadao pelo municipio do cadastro. Servidor de REDEC ou
 * CEDEC nao tem COMPDEC (a sede num municipio nao o torna da COMPDEC). A busca
 * do municipio e a de RedecDaPessoa (DRY). Sem estado, seguro sob Octane.
 */
final class CompdecDaPessoa
{
    public static function municipioId(Model $pessoa): ?int
    {
        if ($pessoa instanceof User && OrgaoDeLotacao::resolver($pessoa)?->tipo !== TipoOrgao::COMPDEC) {
            return null;
        }

        return RedecDaPessoa::municipioId($pessoa);
    }
}
