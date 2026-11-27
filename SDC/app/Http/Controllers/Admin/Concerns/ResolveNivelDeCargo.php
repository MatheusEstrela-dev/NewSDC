<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\Role;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Nivel de hierarquia de cargo: a escala em config/permissions.php e a fonte de
 * verdade para os cargos do sistema; cargo fora dela so existe abaixo de quem cria.
 */
trait ResolveNivelDeCargo
{
    /** Nivel efetivo de um cargo: o do config quando o slug esta nele, senao o gravado. */
    protected function nivelDoCargo(Role $role): int
    {
        return (int) (config("permissions.levels.{$role->slug}") ?? $role->hierarchy_level);
    }

    /**
     * Nivel a gravar para um cargo. Slug do config usa o nivel do config (ignora o
     * enviado); fora dele exige nivel >= 1 e estritamente maior que o de quem age
     * (super-admin pode qualquer nivel >= 1).
     */
    protected function nivelPermitidoParaCargo(User $ator, string $slug, int $enviado): int
    {
        $doConfig = config("permissions.levels.{$slug}");
        if ($doConfig !== null) {
            return (int) $doConfig;
        }

        $nivelDoAtor = $ator->getHierarchyLevel();
        $superAdmin = (int) config('permissions.levels.super-admin', 0);

        if ($enviado < 1) {
            $this->recusarNivel('O nível do cargo deve ser no mínimo 1.');
        }

        if ($nivelDoAtor !== $superAdmin && $enviado <= $nivelDoAtor) {
            $this->recusarNivel('O nível do cargo deve ser maior que o seu (menos privilegiado).');
        }

        return $enviado;
    }

    private function recusarNivel(string $mensagem): never
    {
        throw ValidationException::withMessages(['hierarchy_level' => $mensagem]);
    }
}
