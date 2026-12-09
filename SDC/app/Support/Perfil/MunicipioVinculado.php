<?php

declare(strict_types=1);

namespace App\Support\Perfil;

use App\Models\User;
use App\Modules\Compdec\Enums\TipoOrgao;
use App\Modules\Compdec\Models\Orgao;

/**
 * Municipio vinculado do usuario (users.municipio_id): onde a pessoa atua, para gravar o que e
 * municipal (ex.: abrir PMDA). Nao e escopo de leitura: o que a pessoa enxerga continua
 * decidido pelo orgao de lotacao (OrgaoDeLotacao), entao um servidor de REDEC com municipio
 * vinculado segue vendo o estado inteiro.
 *
 * Em COMPDEC o municipio e sempre o do orgao: sincronizar() o impoe em toda gravacao do
 * usuario (UserObserver), venha da tela, de importacao ou de servico. Em REDEC e CEDEC,
 * que nao tem municipio, e o escolhido na edicao do usuario (opcional).
 */
final class MunicipioVinculado
{
    /** Municipio onde o usuario grava; null quando nao ha nenhum. */
    public static function id(User $user): ?int
    {
        $orgao = OrgaoDeLotacao::resolver($user);

        if (self::ehCompdec($orgao) && $orgao->municipio_id !== null) {
            return (int) $orgao->municipio_id;
        }

        return $user->municipio_id !== null ? (int) $user->municipio_id : null;
    }

    /**
     * Antes de gravar o usuario: lotado em COMPDEC (com municipio), o vinculado e o do orgao,
     * qualquer que seja o valor pedido. So consulta o orgao quando lotacao ou municipio mudam.
     */
    public static function sincronizar(User $user): void
    {
        if ($user->exists && ! $user->isDirty(['orgao_principal_id', 'municipio_id'])) {
            return;
        }

        if ($user->orgao_principal_id === null) {
            return;
        }

        $orgao = Orgao::query()->find($user->orgao_principal_id, ['id', 'tipo', 'municipio_id']);

        if (self::ehCompdec($orgao) && $orgao->municipio_id !== null) {
            $user->municipio_id = (int) $orgao->municipio_id;
        }
    }

    /** Orgao municipal: o municipio do usuario e o dele, sem escolha. */
    public static function ehCompdec(?Orgao $orgao): bool
    {
        if ($orgao === null || $orgao->tipo === null) {
            return false;
        }

        $tipo = $orgao->tipo instanceof TipoOrgao ? $orgao->tipo : TipoOrgao::tryFrom((string) $orgao->tipo);

        return $tipo === TipoOrgao::COMPDEC;
    }
}
