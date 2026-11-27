<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        \App\Models\User::class => \App\Policies\UserPolicy::class,
        \App\Models\Role::class => \App\Policies\RolePolicy::class,
        \App\Models\Permission::class => \App\Policies\PermissionPolicy::class,
        \App\Modules\Rat\Models\RatOcorrencia::class => \App\Policies\RatPolicy::class,
        \App\Models\Empreendimento::class => \App\Policies\EmpreendimentoPolicy::class,
        \App\Models\Protocolo::class => \App\Policies\ProtocoloPolicy::class,
        \App\Modules\Compdec\Models\Orgao::class => \App\Policies\OrgaoPolicy::class,
        \App\Modules\Compdec\Models\Prefeitura::class => \App\Policies\PrefeituraPolicy::class,
        \App\Modules\Compdec\Models\CompdecEquipe::class => \App\Policies\CompdecEquipePolicy::class,
        \App\Modules\Compdec\Models\CompdecAnexo::class => \App\Policies\CompdecAnexoPolicy::class,
        \App\Modules\Compdec\Models\CompdecPlanoContingencia::class => \App\Policies\CompdecPlanoContingenciaPolicy::class,
        \App\Modules\Treinamento\Models\Treinamento::class => \App\Policies\TreinamentoPolicy::class,
        \App\Modules\Treinamento\Models\Inscricao::class => \App\Policies\InscricaoPolicy::class,
        \App\Modules\Treinamento\Models\Certificado::class => \App\Policies\CertificadoPolicy::class,
        \App\Modules\AjudaHumanitaria\Models\PedidoAh::class => \App\Policies\PedidoAhPolicy::class,
        \App\Modules\Cisterna\Models\CisternaBeneficiario::class => \App\Policies\CisternaBeneficiarioPolicy::class,
        \App\Modules\Cisterna\Models\CisternaVistoria::class => \App\Policies\CisternaVistoriaPolicy::class,
        \App\Modules\Cisterna\Models\CisternaComunidade::class => \App\Policies\CisternaComunidadePolicy::class,
        \App\Modules\Cisterna\Models\CisternaLote::class => \App\Policies\CisternaLotePolicy::class,
        \App\Modules\Cisterna\Models\CisternaOrdemServico::class => \App\Policies\CisternaOrdemServicoPolicy::class,
        \App\Modules\Cisterna\Models\CisternaNotificacao::class => \App\Policies\CisternaNotificacaoPolicy::class,
        \App\Modules\Pmda\Models\PmdaPlano::class => \App\Policies\PmdaPlanoPolicy::class,
        \App\Modules\Demandas\Models\Demanda::class => \App\Policies\DemandaPolicy::class,
        \App\Modules\NotasTecnicas\Models\NotaTecnica::class => \App\Policies\NotaTecnicaPolicy::class,
    ];

    /**
     * Regras de cargo (hierarquia): so o cargo as satisfaz. Uma permissao com o mesmo nome
     * (ex.: "is-admin" vinda de carga antiga) nao pode transformar ninguem em admin.
     *
     * @var array<string, list<string>>
     */
    private const REGRAS_DE_CARGO = [
        'is-admin' => ['super-admin', 'admin'],
        'is-manager' => ['super-admin', 'admin', 'manager'],
        'is-analyst' => ['super-admin', 'admin', 'manager', 'analyst'],
        'is-operator' => ['super-admin', 'admin', 'manager', 'analyst', 'operator'],
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        // Ponto unico de checagem no Gate (a do Spatie esta desligada em config/permission.php):
        // 1) super-admin passa em tudo; 2) regra de cargo decide so pelo cargo, antes de olhar
        // permissoes; 3) o resto e a checagem de permissao do Spatie, igual a original. Checa
        // instanceof: guards como "cidadao" (Portal de Treinamentos) autenticam models sem cargo.
        Gate::before(function ($user, string $ability, array &$args = []) {
            if ($user instanceof User && $user->hasRole('super-admin')) {
                return true;
            }

            if (isset(self::REGRAS_DE_CARGO[$ability])) {
                return $user instanceof User && $user->hasAnyRole(self::REGRAS_DE_CARGO[$ability]);
            }

            if (is_string($args[0] ?? null) && ! class_exists($args[0])) {
                $guard = array_shift($args);
            }

            return method_exists($user, 'checkPermissionTo')
                ? ($user->checkPermissionTo($ability, $guard ?? null) ?: null)
                : null;
        });

        foreach (self::REGRAS_DE_CARGO as $regra => $cargos) {
            Gate::define($regra, fn ($user) => $user instanceof User && $user->hasAnyRole($cargos));
        }
    }
}
