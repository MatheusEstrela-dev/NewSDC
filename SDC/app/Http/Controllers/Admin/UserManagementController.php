<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\HierarchyServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Municipio;
use App\Models\PermissionAuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Modules\Plantao\Services\PlantonistaService;
use App\Models\UserStatusHistory;
use App\Modules\Compdec\Models\Orgao;
use App\Services\Auth\EmailChangeService;
use App\Services\Auth\OnboardingService;
use App\Services\Auth\SessionVersionService;
use App\Support\Database\OperadorLike;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\PermissionRegistrar;

class UserManagementController extends Controller
{
    use Concerns\ResolveNivelDeCargo;

    public function __construct(
        private readonly OnboardingService $onboarding,
    ) {
        $this->middleware('can:users.view')->only(['index', 'show']);
        $this->middleware('can:users.create')->only(['create', 'store']);
        $this->middleware('can:users.edit')->only(['edit', 'update', 'syncRoles', 'syncPermissions']);
        $this->middleware('can:users.delete')->only(['destroy', 'reactivate']);
    }

    public function index(Request $request): Response
    {
        // A listagem so exibe a CONTAGEM de permissoes diretas; withCount evita
        // serializar todos os objetos de permissao de cada usuario no payload.
        $query = User::query()
            ->with('roles')
            ->withCount('permissions')
            ->select(['id', 'name', 'email', 'cpf', 'active', 'status', 'email_verified_at', 'created_at']);

        if ($request->filled('search')) {
            $search = (string) $request->search;
            $like = OperadorLike::insensivel();
            $cpf = $this->termoDeCpf($search);
            $query->where(function ($q) use ($search, $like, $cpf) {
                $q->where('name', $like, "%{$search}%")
                    ->orWhere('email', $like, "%{$search}%");
                // CPF e guardado so com digitos; busca parcial a partir de 3 digitos.
                if ($cpf !== null) {
                    $q->orWhere('cpf', 'like', "%{$cpf}%");
                }
            });
        }

        if ($request->filled('role')) {
            $query->whereHas('roles', function ($q) use ($request) {
                $q->where('slug', $request->role);
            });
        }

        $users = $query->orderBy('name')->paginate(15)->withQueryString();
        $roles = Role::select(['id', 'name', 'slug'])->orderBy('hierarchy_level')->get();

        return Inertia::render('Admin/Permissions/Users/Index', [
            'users' => $users,
            'filters' => $request->only(['search', 'role']),
            'roles' => $roles,
        ]);
    }

    /**
     * Termo de busca como digitos de CPF (aceita mascara e espacos), ou null se
     * o termo tem letras ou menos de 3 digitos.
     */
    private function termoDeCpf(string $search): ?string
    {
        $limpo = str_replace(['.', '-', ' '], '', $search);

        return preg_match('/^\d{3,11}$/', $limpo) === 1 ? $limpo : null;
    }

    public function create(): Response
    {
        $roles = Role::select(['id', 'name', 'slug'])->orderBy('hierarchy_level')->get();

        return Inertia::render('Admin/Permissions/Users/Create', [
            'roles' => $roles,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'cpf' => 'required|string|size:11|unique:users,cpf',
            'roles' => 'required|array',
            'roles.*' => 'exists:roles,id',
            'orgao_principal_id' => 'nullable|integer|exists:compdec_orgaos,id',
            'plantonista' => 'sometimes|boolean',
            'plantonista_posto' => 'nullable|string|max:20',
        ]);

        $this->exigirCargosPermitidos(Role::whereIn('id', $validated['roles'])->get());

        // Cria usuario em status='pending' com senha provisoria + envia e-mail
        // de onboarding. O usuario sera ativado quando trocar a senha no primeiro
        // acesso (vide FirstAccessController). Se nao trocar em 24h o scheduler
        // 'users:deactivate-expired-pending' desativa a conta.
        $user = $this->onboarding->createPendingUser([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'cpf' => $validated['cpf'],
            'orgao_principal_id' => $validated['orgao_principal_id'] ?? null,
        ]);

        $roles = Role::whereIn('id', $validated['roles'])->get();
        $user->syncRoles($roles);

        $this->invalidarCachesDoUsuario($user);

        return redirect()
            ->route('admin.permissions.users.index')
            ->with('success', "Usuario criado. E-mail de boas-vindas enviado para {$user->email}.");
    }

    public function show(User $user): Response
    {
        $user->load(['roles.permissions', 'permissions', 'orgaoPrincipal.municipio', 'municipio:id,nome']);

        $user->direct_permissions = $user->permissions;
        $user->roles->each(function ($role) {
            $role->permissions_count = $role->permissions->count();
        });

        $tokens = $user->tokens->map(fn ($t) => [
            'id'           => $t->id,
            'name'         => $t->name,
            // A lista de abilities NAO vai para o frontend. Um token emitido
            // com escopo total carrega ~200 slugs, e manda-los pintava uma
            // parede de badges no card e, pior, deixava o inventario inteiro
            // do escopo do token legivel no data-page do Inertia (view-source).
            // Só o que a tela precisa: se o escopo e curinga, para o aviso.
            'escopo_total' => in_array('*', (array) $t->abilities, true),
            'last_used_at' => $t->last_used_at,
            'expires_at'   => $t->expires_at,
            'created_at'   => $t->created_at,
        ]);

        return Inertia::render('Admin/Permissions/Users/Show', [
            'user'         => $user,
            'tokens'       => $tokens,
            // Escopo possivel de um token: nunca mais que as permissoes
            // efetivas do dono. Alimenta o seletor de escopo da emissao.
            'tokenAbilities' => $user->getAllPermissions()
                ->pluck('name')
                ->sort()
                ->values()
                ->all(),
            'newToken'     => session('new_token'),
            'newTokenName' => session('new_token_name'),
            'history'      => $this->buildHistory($user),
        ]);
    }

    /**
     * Monta uma timeline enxuta dos ultimos eventos relevantes do usuario,
     * mesclando audit_logs, permission_audit_log e user_status_histories.
     */
    private function buildHistory(User $user): array
    {
        $audits = AuditLog::where('table_name', 'users')
            ->where('row_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        $permActions = PermissionAuditLog::where('entity_type', 'User')
            ->where('entity_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        $statuses = UserStatusHistory::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        $actorIds = $audits->pluck('user_id')
            ->merge($permActions->pluck('user_id'))
            ->merge($statuses->pluck('changed_by'))
            ->filter()
            ->unique()
            ->values();

        $actors = User::whereIn('id', $actorIds)->pluck('name', 'id');

        $items = collect();

        foreach ($audits as $a) {
            $entry = $this->mapAuditLog($a, $user, $actors);
            if ($entry) {
                $items->push($entry);
            }
        }

        foreach ($permActions as $p) {
            $entry = $this->mapPermissionAuditLog($p, $actors);
            if ($entry) {
                $items->push($entry);
            }
        }

        foreach ($statuses as $s) {
            $items->push([
                'id'          => 'status-' . $s->id,
                'kind'        => $s->new_status === 'active' ? 'activated' : 'deactivated',
                'summary'     => 'Status alterado para "' . $s->new_status . '"'
                                 . ($s->reason ? ' (' . $s->reason . ')' : ''),
                'actor_name'  => $actors[$s->changed_by] ?? 'Sistema',
                'occurred_at' => $s->created_at,
            ]);
        }

        return $items
            ->sortByDesc('occurred_at')
            ->take(10)
            ->values()
            ->all();
    }

    private function mapAuditLog(AuditLog $log, User $user, $actors): ?array
    {
        $actor = $log->user_id ? ($actors[$log->user_id] ?? 'Usuario #' . $log->user_id) : 'Sistema';
        $old = $log->old_values ?? [];
        $new = $log->new_values ?? [];

        if ($log->event === AuditLog::EVENT_INSERT) {
            return [
                'id'          => 'audit-' . $log->id,
                'kind'        => 'created',
                'summary'     => 'Usuario criado',
                'actor_name'  => $actor,
                'occurred_at' => $log->created_at,
            ];
        }

        if ($log->event === AuditLog::EVENT_DELETE) {
            return [
                'id'          => 'audit-' . $log->id,
                'kind'        => 'deleted',
                'summary'     => 'Usuario removido',
                'actor_name'  => $actor,
                'occurred_at' => $log->created_at,
            ];
        }

        if ($log->event !== AuditLog::EVENT_UPDATE) {
            return null;
        }

        $changed = [];
        foreach ($new as $field => $value) {
            if (!array_key_exists($field, $old) || $old[$field] !== $value) {
                $changed[$field] = ['from' => $old[$field] ?? null, 'to' => $value];
            }
        }

        if (isset($changed['password'])) {
            return [
                'id'          => 'audit-' . $log->id,
                'kind'        => 'password_reset',
                'summary'     => 'Senha redefinida',
                'actor_name'  => $actor,
                'occurred_at' => $log->created_at,
            ];
        }

        if (isset($changed['active'])) {
            $turnedOn = (bool) $changed['active']['to'];
            return [
                'id'          => 'audit-' . $log->id,
                'kind'        => $turnedOn ? 'activated' : 'deactivated',
                'summary'     => $turnedOn ? 'Usuario ativado' : 'Usuario desativado',
                'actor_name'  => $actor,
                'occurred_at' => $log->created_at,
            ];
        }

        // Municipio vinculado (users.municipio_id): em COMPDEC acompanha o orgao; em REDEC/CEDEC
        // e escolhido na edicao. Vira linha propria quando muda sozinho.
        $vinculo = isset($changed['municipio_id'])
            ? 'Município vinculado: ' . $this->municipioNome($changed['municipio_id']['from'])
                . ' -> ' . $this->municipioNome($changed['municipio_id']['to'])
            : null;

        if (isset($changed['orgao_principal_id'])) {
            $from = $this->orgaoInfo($changed['orgao_principal_id']['from']);
            $to = $this->orgaoInfo($changed['orgao_principal_id']['to']);

            $municipioChanged = $from['municipio_id'] !== $to['municipio_id']
                && !(is_null($from['municipio_id']) && is_null($to['municipio_id']));

            if ($municipioChanged) {
                $fromMun = $from['municipio'] ?? 'sem municipio';
                $toMun = $to['municipio'] ?? 'sem municipio';
                $summary = 'Remanejado de municipio: ' . $fromMun . ' -> ' . $toMun
                    . ' (orgao ' . $from['nome'] . ' -> ' . $to['nome'] . ')';
                $kind = 'municipio_changed';
            } else {
                $summary = 'Orgao principal alterado: ' . $from['nome'] . ' -> ' . $to['nome'];
                if (!empty($to['municipio'])) {
                    $summary .= ' (municipio: ' . $to['municipio'] . ')';
                }
                $kind = 'orgao_changed';
            }

            // O vinculado que nao e o do novo orgao (REDEC/CEDEC) entra junto na mesma linha.
            if ($vinculo !== null && (int) ($changed['municipio_id']['to'] ?? 0) !== (int) ($to['municipio_id'] ?? 0)) {
                $summary .= '; ' . $vinculo;
            }

            return [
                'id'          => 'audit-' . $log->id,
                'kind'        => $kind,
                'summary'     => $summary,
                'actor_name'  => $actor,
                'occurred_at' => $log->created_at,
            ];
        }

        if ($vinculo !== null) {
            return [
                'id'          => 'audit-' . $log->id,
                'kind'        => 'municipio_vinculado_changed',
                'summary'     => $vinculo,
                'actor_name'  => $actor,
                'occurred_at' => $log->created_at,
            ];
        }

        $fields = array_keys($changed);
        if (empty($fields)) {
            return null;
        }

        $labels = [
            'name'   => 'nome',
            'email'  => 'email',
            'cpf'    => 'CPF',
            'status' => 'status',
        ];
        $labeled = array_map(fn ($f) => $labels[$f] ?? $f, $fields);

        return [
            'id'          => 'audit-' . $log->id,
            'kind'        => 'profile_updated',
            'summary'     => 'Dados atualizados (' . implode(', ', $labeled) . ')',
            'actor_name'  => $actor,
            'occurred_at' => $log->created_at,
        ];
    }

    private function mapPermissionAuditLog(PermissionAuditLog $log, $actors): ?array
    {
        $actor = $actors[$log->user_id] ?? 'Usuario #' . $log->user_id;

        $roleName = function ($state) {
            if (!is_array($state)) {
                return null;
            }
            return $state['role_name'] ?? $state['name'] ?? ($state['role_id'] ?? null);
        };

        $permissionName = function ($state) {
            if (!is_array($state)) {
                return null;
            }
            return $state['permission_name'] ?? $state['name'] ?? ($state['permission_id'] ?? null);
        };

        switch ($log->action) {
            case PermissionAuditLog::ACTION_ROLE_ASSIGNED:
                $name = $roleName($log->after_state) ?? $roleName($log->before_state);
                return [
                    'id'          => 'perm-' . $log->id,
                    'kind'        => 'role_granted',
                    'summary'     => $name ? 'Cargo "' . $name . '" atribuido' : 'Cargo atribuido',
                    'actor_name'  => $actor,
                    'occurred_at' => $log->created_at,
                ];

            case PermissionAuditLog::ACTION_ROLE_REMOVED:
                $name = $roleName($log->before_state) ?? $roleName($log->after_state);
                return [
                    'id'          => 'perm-' . $log->id,
                    'kind'        => 'role_revoked',
                    'summary'     => $name ? 'Cargo "' . $name . '" removido' : 'Cargo removido',
                    'actor_name'  => $actor,
                    'occurred_at' => $log->created_at,
                ];

            case PermissionAuditLog::ACTION_PERMISSION_ASSIGNED:
                $name = $permissionName($log->after_state) ?? $permissionName($log->before_state);
                return [
                    'id'          => 'perm-' . $log->id,
                    'kind'        => 'permission_granted',
                    'summary'     => $name ? 'Permissao "' . $name . '" atribuida' : 'Permissao atribuida',
                    'actor_name'  => $actor,
                    'occurred_at' => $log->created_at,
                ];

            case PermissionAuditLog::ACTION_PERMISSION_REMOVED:
                $name = $permissionName($log->before_state) ?? $permissionName($log->after_state);
                return [
                    'id'          => 'perm-' . $log->id,
                    'kind'        => 'permission_revoked',
                    'summary'     => $name ? 'Permissao "' . $name . '" removida' : 'Permissao removida',
                    'actor_name'  => $actor,
                    'occurred_at' => $log->created_at,
                ];
        }

        return null;
    }

    private function municipioNome($id): string
    {
        if (empty($id)) {
            return 'nenhum';
        }

        return Municipio::query()->whereKey($id)->value('nome') ?? 'Município #' . $id;
    }

    private function orgaoInfo($id): array
    {
        if (empty($id)) {
            return ['nome' => 'nenhum', 'municipio' => null, 'municipio_id' => null];
        }
        $orgao = Orgao::query()->with('municipio:id,nome')->find($id);
        if (!$orgao) {
            return ['nome' => 'Orgao #' . $id, 'municipio' => null, 'municipio_id' => null];
        }
        return [
            'nome'         => $orgao->nome,
            'municipio'    => $orgao->municipio?->nome,
            'municipio_id' => $orgao->municipio_id,
        ];
    }

    /**
     * Editar usuario com suas permissoes.
     *
     * LOGICA ADITIVA:
     * - role_permissions: permissoes herdadas do cargo (role_has_permissions)
     * - direct_permissions: permissoes atribuidas diretamente (model_has_permissions)
     * - effective_permissions: MERGE de cargo + diretas (o que vale de fato)
     */
    public function edit(User $user): Response
    {
        $user->load(['roles.permissions', 'permissions', 'orgaoPrincipal.municipio', 'municipio:id,nome']);

        $directPermissions = $user->permissions->pluck('name')->toArray();
        $rolePermissions = $user->getPermissionsViaRoles()->pluck('name')->toArray();

        $effectivePermissions = array_values(array_unique(array_merge($rolePermissions, $directPermissions)));

        $user->direct_permissions = $user->permissions;
        $user->effective_permissions = $effectivePermissions;
        $user->role_permissions = $rolePermissions;

        $availableRoles = Role::withCount('permissions')->orderBy('hierarchy_level')->get();
        $availablePermissions = Permission::orderBy('name')->get();

        // Ordem que torna 893 opcoes navegaveis: primeiro a estadual, depois as 19
        // regionais na SEQUENCIA delas, e por fim os municipios em ordem alfabetica.
        // Com `orderBy('nome')` puro as regionais saiam alfabeticamente -- "Barbacena
        // (13a RPM)" antes de "Belo Horizonte (1a RPM)" --, o que nao e a ordem em que
        // ninguem pensa numa REDEC. Para elas o criterio e o `codigo`
        // (REDEC-MG-01..19), que ja carrega o numero.
        $availableOrgaos = Orgao::query()
            ->with('municipio:id,nome')
            ->orderByRaw("case tipo when 'cedec' then 0 when 'redec' then 1 else 2 end")
            ->orderByRaw("case when tipo = 'compdec' then nome else codigo end")
            ->get(['id', 'nome', 'tipo', 'codigo', 'municipio_id']);

        // Estado de plantonista lido pelo SERVICO do modulo Plantao, nao pela
        // tabela: a governanca nao deve conhecer plantao_plantonistas.
        $plantonista = app(PlantonistaService::class)->para($user);

        return Inertia::render('Admin/Permissions/Users/Edit', [
            'user' => $user,
            'availableRoles' => $availableRoles,
            'availablePermissions' => $availablePermissions,
            'availableOrgaos' => $availableOrgaos,
            // Municipio vinculado: os de MG (catalogo em cache de 24h), para quem e de REDEC/CEDEC.
            'availableMunicipios' => Municipio::catalogo()->where('uf', 'MG')->values(),
            'canEditSuperAdmin' => auth()->user()->hasRole('super-admin'),
            'canManageSensitive' => auth()->user()->hasAnyRole('super-admin', 'admin'),
            'plantonista' => [
                'marcado' => $plantonista !== null,
                'posto' => $plantonista?->posto,
                'ativo' => (bool) ($plantonista?->ativo ?? false),
            ],
            // Permissao PROPRIA do Plantao, e nao a de editar usuario: quem
            // administra contas nao necessariamente decide quem faz plantao.
            'canManagePlantonistas' => (bool) auth()->user()?->can('plantao.plantonistas.manage'),
        ]);
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'cpf' => 'required|string|size:11|unique:users,cpf,' . $user->id,
            'roles' => 'nullable|array',
            'roles.*' => 'exists:roles,id',
            'direct_permissions' => 'nullable|array',
            'direct_permissions.*' => 'exists:permissions,name',
            'password' => 'nullable|string|min:8|confirmed',
            'active' => 'sometimes|boolean',
            'orgao_principal_id' => 'nullable|integer|exists:compdec_orgaos,id',
            // Em COMPDEC o UserObserver impoe o municipio do orgao (MunicipioVinculado).
            'municipio_id' => 'nullable|integer|exists:municipios,id',
        ]);

        $this->exigirGestaoDe($user, permitirProprio: true);
        if (isset($validated['roles'])) {
            $this->exigirCargosPermitidos(Role::whereIn('id', $validated['roles'])->get(), $user);
        }
        if (array_key_exists('direct_permissions', $validated)) {
            $this->exigirPermissoesPermitidas($user, $validated['direct_permissions'] ?? []);
        }

        $canSensitive = auth()->user()->hasAnyRole('super-admin', 'admin');

        $payload = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'cpf' => $validated['cpf'],
        ];

        if ($canSensitive) {
            if (!empty($validated['password'])) {
                $payload['password'] = Hash::make($validated['password']);
            }
            if ($request->has('active')) {
                $active = $request->boolean('active');

                if (!$active && $user->id === auth()->id()) {
                    return back()->with('error', 'Voce nao pode desativar sua propria conta');
                }

                $payload['active'] = $active;
                $payload['status'] = $active ? 'active' : 'inactive';
            }
            if (array_key_exists('orgao_principal_id', $validated)) {
                $payload['orgao_principal_id'] = $validated['orgao_principal_id'];
            }
            if (array_key_exists('municipio_id', $validated)) {
                $payload['municipio_id'] = $validated['municipio_id'];
            }
        }

        // Marcacao de plantonista: acao de OUTRO modulo disparada daqui, entao
        // passa pelo servico dele e exige a permissao dele. Fica fora do
        // $payload de proposito -- nao e coluna de `users`.
        if ($request->has('plantonista') && auth()->user()?->can('plantao.plantonistas.manage')) {
            $plantonistaService = app(PlantonistaService::class);

            if ($request->boolean('plantonista')) {
                $plantonistaService->marcar($user, $validated['plantonista_posto'] ?? null);
            } else {
                $plantonistaService->remover($user);
            }
        }

        $oldStatus = $user->status ?? ($user->active ? 'active' : 'inactive');

        // Troca de e-mail pelo admin segue o MESMO fluxo de magic code
        // (sem bypass) — admin nao pode "forjar" posse de e-mail.
        if (isset($payload['email']) && $payload['email'] !== $user->email) {
            $newEmail = $payload['email'];
            unset($payload['email']);

            try {
                app(EmailChangeService::class)->requestChange(
                    $user, $newEmail, $request, byAdmin: auth()->user()
                );
                // Invalida cache para o user-alvo enxergar pending_email_change
                // assim que carregar a proxima pagina.
                Cache::forget("inertia_user_data_{$user->id}");
            } catch (\App\Exceptions\Auth\EmailChange\EmailAlreadyInUseException) {
                return back()->with('error', 'E-mail ja cadastrado em outro usuario.');
            } catch (\App\Exceptions\Auth\EmailChange\SameEmailException) {
                // silencioso
            }
        }

        $user->update($payload);

        if (array_key_exists('status', $payload) && $oldStatus !== $payload['status']) {
            UserStatusHistory::logStatusChange(
                $user,
                $oldStatus,
                $payload['status'],
                $payload['status'] === 'active'
                    ? 'Ativado via gerenciamento de usuarios'
                    : 'Desativado via gerenciamento de usuarios'
            );
        }

        if (isset($validated['roles'])) {
            $this->sincronizarCargos($user, Role::whereIn('id', $validated['roles'])->get());
        }

        if (array_key_exists('direct_permissions', $validated)) {
            $this->sincronizarPermissoes($user, $validated['direct_permissions'] ?? []);
        }

        $this->invalidarCachesDoUsuario($user);

        return redirect()
            ->route('admin.permissions.users.show', $user)
            ->with('success', 'Usuario atualizado com sucesso');
    }

    public function syncRoles(Request $request, User $user)
    {
        $validated = $request->validate([
            'roles' => 'required|array',
            'roles.*' => 'exists:roles,id',
        ]);

        $this->exigirGestaoDe($user);
        $roles = Role::whereIn('id', $validated['roles'])->get();
        $this->exigirCargosPermitidos($roles, $user);

        $this->sincronizarCargos($user, $roles);

        $this->invalidarCachesDoUsuario($user);

        return redirect()
            ->route('admin.permissions.users.show', $user)
            ->with('success', 'Cargos atualizados com sucesso');
    }

    public function syncPermissions(Request $request, User $user)
    {
        $validated = $request->validate([
            'permissions' => 'required|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        $permissionNames = Permission::whereIn('id', $validated['permissions'])->pluck('name')->toArray();
        $this->exigirGestaoDe($user);
        $this->exigirPermissoesPermitidas($user, $permissionNames);

        $this->sincronizarPermissoes($user, $permissionNames);

        $this->invalidarCachesDoUsuario($user);

        return redirect()
            ->route('admin.permissions.users.show', $user)
            ->with('success', 'Permissoes atualizadas com sucesso');
    }

    /** Super-admin passa por todas as regras de hierarquia. */
    private function atorEhSuperAdmin(): bool
    {
        return auth()->user()->getHierarchyLevel() === (int) config('permissions.levels.super-admin', 0);
    }

    /**
     * So mexe em usuario que esta ABAIXO de quem age na hierarquia (super-admin
     * exceto). O proprio usuario so passa quando $permitirProprio (edicao de perfil);
     * mudanca de cargo/permissao em si mesmo e barrada nos outros metodos.
     */
    private function exigirGestaoDe(User $alvo, bool $permitirProprio = false): void
    {
        $ator = auth()->user();

        if ($this->atorEhSuperAdmin() || ($permitirProprio && $ator->id === $alvo->id)) {
            return;
        }

        if (!app(HierarchyServiceInterface::class)->canUserManageTarget($ator, $alvo)) {
            abort(403, 'Você não pode alterar usuários de hierarquia igual ou superior à sua.');
        }
    }

    /**
     * Cargos NOVOS (que o alvo ainda nao tem) precisam ter nivel estritamente maior
     * que o de quem age; ninguem altera os proprios cargos. Reenviar o conjunto
     * atual nao conta como atribuicao.
     */
    private function exigirCargosPermitidos($roles, ?User $alvo = null): void
    {
        if ($this->atorEhSuperAdmin()) {
            return;
        }

        $ator = auth()->user();
        $atuais = $alvo ? $alvo->roles()->pluck('roles.id')->map(fn ($id) => (int) $id)->all() : [];
        $novos = collect($roles)->filter(fn ($r) => !in_array((int) $r->id, $atuais, true));
        $removidos = $alvo ? array_diff($atuais, collect($roles)->pluck('id')->map(fn ($id) => (int) $id)->all()) : [];

        if ($alvo && $alvo->id === $ator->id && ($novos->isNotEmpty() || !empty($removidos))) {
            abort(403, 'Você não pode alterar os seus próprios cargos.');
        }

        $nivelDoAtor = $ator->getHierarchyLevel();
        foreach ($novos as $role) {
            if ($nivelDoAtor >= $this->nivelDoCargo($role)) {
                abort(403, "Você não pode atribuir o cargo \"{$role->name}\": ele tem hierarquia igual ou superior à sua.");
            }
        }
    }

    /**
     * Permissao direta NOVA so e concedida por quem a tem (cargo ou direta), para
     * nao escalar privilegio por esse caminho; ninguem altera as proprias.
     *
     * @param  array<int, string>  $nomes
     */
    private function exigirPermissoesPermitidas(User $alvo, array $nomes): void
    {
        if ($this->atorEhSuperAdmin()) {
            return;
        }

        $ator = auth()->user();
        $atuais = $alvo->permissions()->pluck('name')->all();
        $novas = array_values(array_diff($nomes, $atuais));
        $removidas = array_diff($atuais, $nomes);

        if ($alvo->id === $ator->id && (!empty($novas) || !empty($removidas))) {
            abort(403, 'Você não pode alterar as suas próprias permissões.');
        }

        $dele = $ator->getAllPermissions()->pluck('name')->all();
        $faltam = array_diff($novas, $dele);
        if (!empty($faltam)) {
            abort(403, 'Você só pode conceder permissões que você mesmo possui: ' . implode(', ', $faltam) . '.');
        }
    }
    /**
     * Invalida os DOIS caches que decidem o que o usuario-alvo enxerga.
     *
     * O do Spatie e obvio; o `inertia_user_data_{id}` nao e, e era o que fazia
     * permissao recem-concedida levar ate 5 minutos para aparecer na sidebar:
     * o HandleInertiaRequests guarda ali roles+permissions por 300s, e nenhum
     * ponto que altera permissao o limpava (so o fluxo de troca de e-mail).
     *
     * Sem isso, o admin autoriza, o banco fica correto na hora, e a pessoa
     * continua sem ver o modulo. Em operacao de plantao, cinco minutos de
     * atraso para liberar acesso e inaceitavel.
     */
    private function invalidarCachesDoUsuario(User $user): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::forget("inertia_user_data_{$user->id}");
    }

    /**
     * Sincroniza cargos so quando o conjunto muda de fato (o Spatie desanexa e
     * reanexa tudo a cada sync, o que dispararia os eventos de derrubada de
     * sessao mesmo numa edicao sem mudanca de cargo). Se mudou, derruba as
     * sessoes e tokens do usuario, inclusive na remocao total.
     */
    private function sincronizarCargos(User $user, $roles): void
    {
        $atuais = $user->roles()->pluck('roles.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $novos = collect($roles)->pluck('id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();

        if ($atuais === $novos) {
            return;
        }

        $user->syncRoles($roles);
        app(SessionVersionService::class)->bumpUser($user);
    }

    /**
     * Idem para permissoes diretas (por nome).
     *
     * @param  array<int, string>  $nomes
     */
    private function sincronizarPermissoes(User $user, array $nomes): void
    {
        $atuais = $user->permissions()->pluck('name')->sort()->values()->all();
        $novos = collect($nomes)->unique()->sort()->values()->all();

        if ($atuais === $novos) {
            return;
        }

        $user->syncPermissions($nomes);
        app(SessionVersionService::class)->bumpUser($user);
    }

    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Voce nao pode excluir sua propria conta');
        }

        if ($user->hasRole('super-admin') && !auth()->user()->hasRole('super-admin')) {
            return back()->with('error', 'Apenas um Desenvolvedor pode excluir outro Desenvolvedor');
        }

        $user->delete();

        return redirect()
            ->route('admin.permissions.users.index')
            ->with('success', 'Usuario excluido com sucesso');
    }

    public function reactivate(User $user)
    {
        if (!auth()->user()->hasAnyRole('super-admin', 'admin') && !auth()->user()->can('users.delete')) {
            return back()->with('error', 'Voce nao tem permissao para reativar usuarios');
        }

        if ($user->trashed()) {
            $user->restore();
        } elseif ($user->active) {
            return back()->with('info', 'Usuario ja esta ativo');
        }

        $oldStatus = $user->status ?? 'inactive';

        $user->update([
            'active' => true,
            'status' => 'active',
        ]);

        UserStatusHistory::logStatusChange($user, $oldStatus, 'active', 'Reativado via gerenciamento de usuarios');

        return redirect()
            ->route('admin.permissions.users.index')
            ->with('success', 'Usuario reativado com sucesso');
    }
}
