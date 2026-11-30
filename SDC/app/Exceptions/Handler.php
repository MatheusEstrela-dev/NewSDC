<?php

namespace App\Exceptions;

use App\Exceptions\CircuitBreakerOpenException;
use App\Services\Logging\ActivityLogger;
use Illuminate\Support\Facades\Log;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        // Capturar absolutamente TUDO: removido ValidationException
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        // Log TODAS as exceções não tratadas
        $this->reportable(function (Throwable $e) {
            $this->logDetailedException($e);
        });

        // Log específico para erros HTTP
        $this->reportable(function (HttpException $e) {
            ActivityLogger::logEvent(
                type: 'error',
                event: 'http_error',
                data: [
                    'status_code' => $e->getStatusCode(),
                    'message' => $e->getMessage(),
                    'headers' => $e->getHeaders(),
                ],
                level: 'error'
            );
        });

        // Log para erros de autenticação
        $this->reportable(function (AuthenticationException $e) {
            ActivityLogger::logSecurity(
                event: 'authentication_failed',
                data: [
                    'message' => $e->getMessage(),
                    'guards' => $e->guards(),
                ],
                severity: 'warning'
            );
        });

        // Log para Model Not Found
        $this->reportable(function (ModelNotFoundException $e) {
            ActivityLogger::logEvent(
                type: 'error',
                event: 'model_not_found',
                data: [
                    'model' => $e->getModel(),
                    'ids' => $e->getIds(),
                ],
                level: 'warning'
            );
        });

        // Log para Circuit Breaker Open
        $this->reportable(function (CircuitBreakerOpenException $e) {
            Log::channel('circuit_breaker')->warning('Circuit breaker exception thrown', [
                'service' => $e->getService(),
                'message' => $e->getMessage(),
                'url' => request()?->fullUrl(),
            ]);
        })->stop();

        // Log especifico para erros de SQL (QueryException)
        $this->reportable(function (QueryException $e) {
            $this->logQueryException($e);
        });
    }

    /**
     * Log detalhado de erros SQL com query e bindings
     */
    protected function logQueryException(QueryException $e): void
    {
        try {
            $userId = $this->resolveUserIdSafely();
            $sql = $e->getSql();
            $bindings = $e->getBindings();
            $errorInfo = $e->errorInfo ?? [];

            $sanitizedBindings = array_map(function ($binding) {
                if (is_string($binding) && mb_strlen($binding) > 100) {
                    return mb_substr($binding, 0, 100) . '...[truncated]';
                }
                if (is_object($binding)) {
                    return get_class($binding);
                }
                return $binding;
            }, $bindings);

            $context = [
                'sql_query' => mb_substr($sql, 0, 2000),
                'sql_bindings' => $sanitizedBindings,
                'sql_error_code' => $errorInfo[0] ?? null,
                'sql_driver_code' => $errorInfo[1] ?? null,
                'sql_driver_message' => $errorInfo[2] ?? null,
                'connection' => $e->getConnectionName() ?? 'default',
                'severity' => 'critical',
                'url' => request()?->fullUrl(),
                'method' => request()?->method(),
                'ip' => request()?->ip(),
                'user_id' => $userId,
            ];

            ActivityLogger::logEvent(
                type: 'error',
                event: 'sql_error',
                data: $context,
                level: 'critical'
            );

            Log::channel('critical')->critical('SQL Error: ' . $e->getMessage(), $context);
            Log::channel('queries')->error('Query Failed', $context);

        } catch (\Throwable $logError) {
            Log::channel('daily')->error('Falha ao logar QueryException: ' . $logError->getMessage());
        }
    }

    /**
     * Resolve o id do usuario autenticado sem nunca lancar.
     *
     * Durante o report de uma excecao o container pode estar degradado: sob
     * Octane/Swoole o sandbox do request pode ja ter sido esvaziado quando o
     * guard 'auth' e resolvido. Nesse estado, resolver 'auth' dispara
     * "Target class [config] does not exist" -- um fatal SECUNDARIO que sobe
     * pelo reportable, mascara a excecao original e entra em loop de 500.
     * Aqui qualquer falha de resolucao vira null, preservando o report do erro
     * de verdade.
     */
    protected function resolveUserIdSafely(): ?int
    {
        try {
            if (! app()->bound('auth')) {
                return null;
            }

            $id = auth()->id();

            return $id !== null ? (int) $id : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Log detalhado de exceções para sistema crítico 24/7
     */
    protected function logDetailedException(Throwable $e): void
    {
        // Determina severidade baseada no tipo de erro
        $severity = $this->determineSeverity($e);

        $userId = $this->resolveUserIdSafely();

        try {
            ActivityLogger::logCriticalError(
                message: $this->getExceptionMessage($e),
                exception: $e,
                context: [
                    'severity' => $severity,
                    'url' => request()?->fullUrl(),
                    'method' => request()?->method(),
                    'ip' => request()?->ip(),
                    'user_id' => $userId,
                    'user_agent' => request()?->userAgent(),
                    'input' => request()?->except(['password', 'password_confirmation']),
                    'session_id' => app()->bound('session') ? session()->getId() : null,
                    'previous_url' => app()->bound('router') ? url()->previous() : null,
                ]
            );
        } catch (\Throwable $logError) {
            // Fallback: Se ActivityLogger falhar, continue a execução
            error_log('ActivityLogger failed: ' . $logError->getMessage());
        }

        // Log em canal separado se for crítico
        if ($severity === 'critical') {
            try {
                Log::channel('critical')->critical($e->getMessage(), [
                    'exception' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                    'trace' => $e->getTraceAsString(),
                ]);
            } catch (\Throwable $logError) {
                // Fallback: Se o log falhar, use error_log como último recurso
                error_log('Log channel failed: ' . $logError->getMessage());
            }
        }
    }

    /**
     * Determina a severidade do erro
     */
    protected function determineSeverity(Throwable $e): string
    {
        // Erros críticos que podem derrubar o sistema
        if (
            $e instanceof \Error ||
            $e instanceof \ParseError ||
            $e instanceof \TypeError ||
            str_contains($e->getMessage(), 'SQLSTATE') ||
            str_contains($e->getMessage(), 'Connection refused')
        ) {
            return 'critical';
        }

        // Erros HTTP 5xx
        if ($e instanceof HttpException && $e->getStatusCode() >= 500) {
            return 'error';
        }

        // Erros HTTP 4xx
        if ($e instanceof HttpException && $e->getStatusCode() >= 400) {
            return 'warning';
        }

        return 'error';
    }

    /**
     * Mensagem amigável da exceção
     */
    protected function getExceptionMessage(Throwable $e): string
    {
        if ($e instanceof HttpException) {
            return "HTTP {$e->getStatusCode()}: {$e->getMessage()}";
        }

        if ($e instanceof ModelNotFoundException) {
            return "Model not found: {$e->getModel()}";
        }

        return get_class($e) . ': ' . $e->getMessage();
    }

    /**
     * Render an exception into an HTTP response.
     */
    public function render($request, Throwable $e)
    {
        // API retorna JSON estruturado
        if ($request->is('api/*') || $request->wantsJson()) {
            return $this->renderApiException($request, $e);
        }

        // Web (SPA/Inertia): sempre responder com páginas Inertia (sem redirect 302 / sem HTML "solto")
        // Assim o erro renderiza no mesmo layout, ao lado do sidebar.
        if ($e instanceof AuthenticationException) {
            return redirect()
                ->guest(route('login'))
                ->with('status', 'Sua sessao expirou. Faca login novamente.');
        }

        if ($e instanceof AuthorizationException || ($e instanceof HttpException && $e->getStatusCode() === 403)) {
            // FIX: Inertia shared props (auth, acl) are lost during exception handling
            // because the response bypasses the HandleInertiaRequests middleware pipeline.
            // We must explicitly re-share them so the layout renders correctly (sidebar, avatar).
            Inertia::share($this->getInertiaSharedData($request));

            return Inertia::render('Errors/Forbidden', [
                'title' => 'Acesso negado',
                'message' => $this->mensagemDeAcessoNegado($e),
            ])->toResponse($request)->setStatusCode(403);
        }

        if ($e instanceof ModelNotFoundException || ($e instanceof HttpException && $e->getStatusCode() === 404)) {
            // Seguranca: URL invalida nao pode revelar a aplicacao. Sem usuario
            // autenticado, NAO renderiza o shell Inertia (branding, estrutura de
            // navegacao, csrf) — devolve 404 generico (Symfony). Usuario logado
            // mantem o 404 dentro do layout (UX), pois ja tem acesso ao sistema.
            if (! $request->user()) {
                return parent::render($request, $e);
            }

            // FIX: Same issue - re-share auth/acl for error pages
            Inertia::share($this->getInertiaSharedData($request));

            return Inertia::render('Errors/NotFound', [
                'title' => 'Não encontrado',
                'message' => 'O recurso solicitado não foi encontrado.',
            ])->toResponse($request)->setStatusCode(404);
        }

        if ($e instanceof ThrottleRequestsException || ($e instanceof HttpException && $e->getStatusCode() === 429)) {
            // Mesma politica do 404 acima: visitante NAO recebe o shell Inertia.
            // Ele cai em resources/views/errors/429.blade.php (Blade puro, sem
            // branding e sem navegacao), que o parent resolve sozinho. Esse e o
            // caminho do login e do cadastro do Portal de Treinamentos.
            if (! $request->user()) {
                return parent::render($request, $e);
            }

            Inertia::share($this->getInertiaSharedData($request));

            return Inertia::render('Errors/TooManyRequests', [
                'title' => 'Muitas tentativas',
                'message' => 'Recebemos várias solicitações em pouco tempo e pausamos o acesso por segurança. Aguarde um instante e tente novamente.',
                'retryAfter' => (int) ($e->getHeaders()['Retry-After'] ?? 0),
            ])->toResponse($request)->setStatusCode(429);
        }

        return parent::render($request, $e);
    }

    /**
     * Reconstroi os shared props do Inertia para respostas de erro.
     *
     * Quando uma exceção é lançada (ex: 403 do middleware can:), a resposta
     * criada pelo Handler bypassa o pipeline do HandleInertiaRequests,
     * fazendo com que auth.user e acl fiquem ausentes no frontend.
     * Este método garante que o layout (sidebar, avatar) renderize corretamente.
     */
    /**
     * O motivo so vai para a tela quando veio de um abort(403, '...') do proprio
     * sistema. Subclasses (pacotes de permissao) e AuthorizationException trazem
     * texto padrao em ingles e ficam com a mensagem generica.
     */
    private function mensagemDeAcessoNegado(Throwable $e): string
    {
        if ($e::class === HttpException::class && $e->getMessage() !== '') {
            return $e->getMessage();
        }

        return 'Você não tem permissão para acessar esta página.';
    }

    protected function getInertiaSharedData(Request $request): array
    {
        $user = $request->user();

        return [
            'auth' => [
                'user' => $user ? $this->getInertiaUserData($user) : null,
            ],
            // Mesma protecao do HandleInertiaRequests: nao expor a arvore ACL
            // em paginas de erro renderizadas para usuario nao autenticado.
            'acl' => $user
                ? [
                    'levels' => config('permissions.levels', []),
                    'modules' => config('permissions.modules', []),
                    'protected_roles' => config('permissions.protected_roles', []),
                    'immutable_permissions' => config('permissions.immutable_permissions', []),
                    'default_level' => config('permissions.default_level', 99),
                ]
                : (object) [],
        ];
    }

    /**
     * Dados do usuario para o Inertia (espelha HandleInertiaRequests::getUserData).
     */
    protected function getInertiaUserData($user): array
    {
        $roles = [];
        if (method_exists($user, 'roles')) {
            $roles = $user->roles->map(fn($role) => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'hierarchy_level' => $role->hierarchy_level,
            ])->values()->toArray();
        }

        $permissions = [];
        if (method_exists($user, 'permissions') && method_exists($user, 'getPermissionsViaRoles')) {
            $rolePermissions = $user->getPermissionsViaRoles()->pluck('name')->values()->toArray();
            $directPermissions = $user->permissions->pluck('name')->values()->toArray();
            $permissions = array_values(array_unique(array_merge($rolePermissions, $directPermissions)));
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'cpf' => $user->cpf ?? null,
            'email' => $user->email ?? null,
            'is_super_admin' => method_exists($user, 'hasRole') ? $user->hasRole('super-admin') : false,
            'roles' => $roles,
            'role_names' => method_exists($user, 'getRoleNames') ? $user->getRoleNames()->values() : [],
            'permissions' => $permissions,
            'hierarchy_level' => method_exists($user, 'getHierarchyLevel')
                ? $user->getHierarchyLevel()
                : 99,
        ];
    }

    /**
     * Retorna resposta JSON para API
     */
    protected function renderApiException(Request $request, Throwable $e)
    {
        $statusCode = $this->getStatusCode($e);

        $payload = [
            'error' => true,
            'message' => $this->getErrorMessage($e),
            'code' => $e->getCode(),
            'status' => $statusCode,
            'timestamp' => now()->toIso8601String(),
            'path' => $request->path(),
        ];

        if ($e instanceof ValidationException) {
            $payload['errors'] = $e->errors();
        }

        if (config('app.debug')) {
            $payload['exception'] = get_class($e);
            $payload['file'] = $e->getFile();
            $payload['line'] = $e->getLine();
            $payload['trace'] = collect($e->getTrace())->take(5)->toArray();
        }

        return response()->json($payload, $statusCode);
    }

    /**
     * Obtém status code HTTP
     */
    protected function getStatusCode(Throwable $e): int
    {
        if ($e instanceof HttpException) {
            return $e->getStatusCode();
        }

        if ($e instanceof ModelNotFoundException) {
            return 404;
        }

        if ($e instanceof AuthenticationException) {
            return 401;
        }

        if ($e instanceof AuthorizationException) {
            return 403;
        }

        if ($e instanceof ValidationException) {
            return 422;
        }

        // CSRF expirado NAO e erro de servidor: o parent converte para 419 em
        // prepareException, mas este caminho de API recebe a exception crua —
        // sem este case, token velho vira um 500 enganoso (incidente POST /rat).
        if ($e instanceof TokenMismatchException) {
            return 419;
        }

        if ($e instanceof CircuitBreakerOpenException) {
            return 503;
        }

        return 500;
    }

    /**
     * Mensagem de erro para usuário
     */
    protected function getErrorMessage(Throwable $e): string
    {
        if ($e instanceof ValidationException) {
            return 'Validation failed';
        }

        if ($e instanceof ModelNotFoundException) {
            return 'Resource not found';
        }

        if ($e instanceof AuthenticationException) {
            return 'Unauthenticated';
        }

        // 403 com a mesma regra da tela: o motivo de um abort(403, '...') do sistema passa
        // (ex. "Curso pausado pelo professor." no player); o resto fica com a frase generica.
        if ($e instanceof AuthorizationException || ($e instanceof HttpException && $e->getStatusCode() === 403)) {
            return $this->mensagemDeAcessoNegado($e);
        }

        if ($e instanceof TokenMismatchException) {
            return 'Sessão expirada. Recarregue a página e tente novamente.';
        }

        if ($e instanceof CircuitBreakerOpenException) {
            return 'Service temporarily unavailable. Please try again later.';
        }

        if (config('app.debug')) {
            return $e->getMessage();
        }

        return 'An error occurred. Please contact support.';
    }
}
