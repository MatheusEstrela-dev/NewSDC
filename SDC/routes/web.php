<?php



use App\Http\Controllers\Auth\EmailChangeVerificationController;
use App\Http\Controllers\ProfileController;
use App\Modules\Rat\Presentation\Http\Controllers\RatIndexController;
use App\Http\Controllers\GlobalSearchController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Rota local para gerar logs propositais durante desenvolvimento.
if (app()->environment(['local', 'development'])) {
    Route::get('/debug/test-log-error', function () {
    $logger = app(\App\Services\Logging\ActivityLogger::class);

    // Log de evento comum
    $logger->logEvent('system', 'test_event', ['info' => 'Isso é um teste'], 1, 'info');

    // Log de erro crítico proposital
    try {
        throw new \Exception("ERRO PROPOSITAL PARA TESTE DE INTERFACE");
    } catch (\Exception $e) {
        $logger->logCriticalError("Falha crítica detectada no teste", $e, [
            'user_id' => 1,
            'test_mode' => true
        ]);
    }

    return "Logs gerados! Verifique o Log Viewer em /log-viewer. Certifique-se de que o LOG_CHANNEL está correto (ex: stack ou daily).";
    })->name('debug.test-log-error');
}

Route::get('/', function () {
    return redirect()->route('login');
});

// Portal de Treinamentos (cidadaos externos, guard "cidadao") - fica FORA do
// grupo Route::middleware('auth') abaixo, que usa o guard "web" (servidores
// internos). Continua dentro do grupo de middleware "web" global (sessao/CSRF).
require __DIR__ . '/modules/treinamento-portal.php';

// Validacao publica de certificado (sem login, com throttle).
require __DIR__ . '/modules/treinamento-validacao.php';

// RF02 - imagem de divulgacao: publica de proposito (pensada pra ser
// compartilhada/postada), so exige que o treinamento esteja publicado.
Route::get('/treinamentos/{treinamento}/divulgacao.png', \App\Modules\Treinamento\Controllers\TreinamentoDivulgacaoImagemController::class)
    ->middleware('throttle:60,1')
    ->name('treinamentos.divulgacao');

// Capa das pastas de categoria da vitrine de cursos: foto de divulgacao, sem
// dado pessoal; publica para servir as telas internas e o portal do cidadao.
// E so imagem: sai da pilha de sessao/cookies/Inertia do grupo web (nao cria
// sessao por visitante nem monta pagina de erro). Envio e remocao ficam em
// routes/modules/treinamento.php (com permissao).
Route::get('/treinamentos/categorias/{pasta:chave}/capa', \App\Modules\Treinamento\Controllers\Categoria\CapaDeCategoriaController::class)
    ->withoutMiddleware([
        \App\Http\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \App\Http\Middleware\VerifyCsrfToken::class,
        \App\Http\Middleware\HandleInertiaRequests::class,
        \App\Http\Middleware\LogSystemActivity::class,
        \App\Http\Middleware\CheckUserActive::class,
        \App\Http\Middleware\EnsurePasswordChanged::class,
    ])
    ->middleware('throttle:120,1')
    ->name('treinamentos.categorias.capa');

Route::middleware('auth')->group(function () {

    require __DIR__ . '/modules/ranking.php';

    Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard');





    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Email change verification (magic code flow)
    Route::post('/profile/email/verify', [EmailChangeVerificationController::class, 'verify'])
        ->name('profile.email.verify')
        ->middleware('throttle:10,1');

    Route::post('/profile/email/resend', [EmailChangeVerificationController::class, 'resend'])
        ->name('profile.email.resend')
        ->middleware('throttle:6,1');

    Route::post('/profile/email/cancel', [EmailChangeVerificationController::class, 'cancel'])
        ->name('profile.email.cancel');

    // Log Viewer - Sistema Avançado de Visualização de Logs
    Route::get('/log-viewer', function (Illuminate\Http\Request $request) {
        $logReader = app(\App\Services\Logging\LogFileReaderService::class);

        $filters = $request->only(['level', 'layer', 'search', 'date_from', 'date_to', 'errors_only', 'limit']);
        $filters['limit'] = $filters['limit'] ?? 100;

        $logs = $logReader->readLogs($filters);
        $statistics = $logReader->getStatistics($filters);

        return Inertia::render('LogViewer/Index', [
            'initialLogs' => $logs->toArray(),
            'initialStats' => $statistics,
            'availableLayers' => ['api', 'backend', 'frontend', 'system', 'security', 'database', 'queue', 'integration'],
            'availableLevels' => ['debug', 'info', 'warning', 'error', 'critical']
        ]);
    })->middleware('can:system.logs.view')->name('log-viewer.index');

    // Rota de Teste para Gerar Logs Propositais
    Route::get('/test-log-error', function (Illuminate\Http\Request $request) {
        $logger = app(\App\Services\Logging\ActivityLogger::class);
        /** @var \App\Models\User|null $user */
        $user = $request->user();
        $userId = $user?->id;

        // Log de evento comum
        $logger->logEvent('system', 'test_event', ['info' => 'Isso é um teste'], $userId, 'info');

        // Log de erro crítico proposital
        try {
            throw new \Exception("ERRO PROPOSITAL PARA TESTE DE INTERFACE");
        } catch (\Exception $e) {
            $logger->logCriticalError("Falha crítica detectada no teste", $e, [
                'user_id' => $userId,
                'test_mode' => true
            ]);
        }

        return "Logs gerados! Verifique o Log Viewer em /log-viewer.";
    })->name('test.log.error');

    // Redirect Legacy Log Viewer to New Premium Viewer
    Route::get('logs', function () {
        return redirect()->route('log-viewer.index');
    })->name('logs.index');

    // Health Check Dashboard - Visualizador de Saúde do Sistema
    Route::get('health-dashboard', function () {
        return view('health-dashboard');
    })->name('health.dashboard');

    // Global Search
    Route::get('/global-search', [GlobalSearchController::class, 'search'])
        ->middleware('throttle:30,1')
        ->name('global.search');

    // Consulta de municipios (tabela local, fonte resiliente para os selects)
    Route::get('/municipios', [\App\Http\Controllers\MunicipioController::class, 'index'])
        ->name('municipios.index');

    // Permissionamento (Admin)
    require __DIR__ . '/modules/permissions.php';

    // Inbox de notificações (sino da TopBar + histórico)
    require __DIR__ . '/modules/notificacoes.php';

    // ========================================================================
    // MÓDULOS DE NEGÓCIO
    // ========================================================================

    // Módulo: Decretações
    require __DIR__ . '/modules/decretacoes.php';

    // Módulo: Ajuda Humanitária
    require __DIR__ . '/modules/ajuda-humanitaria.php';

    // Módulo: TDAP (Gestão de Depósito)
    require __DIR__ . '/modules/tdap.php';

    // Modulo: Inventario
    require __DIR__ . '/modules/inventario.php';
    require __DIR__ . '/modules/acessos.php';

    // Modulo: Estoque
    require __DIR__ . '/modules/estoque.php';

    // Modulo: Cisterna
    require __DIR__ . '/modules/cisterna.php';

    // Módulo: Compdec (Órgãos e Competências)
    require __DIR__ . '/modules/compdec.php';

    // Módulo: CEDEC (cadastro estadual de prefeituras)
    require __DIR__ . '/modules/cedec.php';

    // Módulo: Notas Técnicas (repositório de notas técnicas e POPs em PDF)
    require __DIR__ . '/modules/notas-tecnicas.php';

    // Módulo: Demandas
    require __DIR__ . '/modules/demandas.php';

    // Módulo: PAE
    require __DIR__ . '/modules/pae.php';

    // Módulo: PMDA
    require __DIR__ . '/modules/pmda.php';

    // Módulo: Treinamento
    require __DIR__ . '/modules/treinamento.php';
    // Área do Gestor (issue #86, bloco 2): arquivo proprio porque
    // routes/modules/treinamento.php e de outro bloco. URL em segmento
    // proprio ("treinamentos-gestor") para nao colidir com o wildcard
    // /{id} que treinamento.php ja registrou acima - ver comentario no
    // topo do arquivo.
    require __DIR__ . '/modules/treinamento-gestor.php';

    // Módulo: Suporte
    require __DIR__ . '/modules/suporte.php';

    // Modulo: IA
    require __DIR__ . '/modules/ia.php';

    // Módulo: Plantão Diário
    require __DIR__ . '/modules/plantao.php';

    // Modulo: Alertas a populacao (SMS e DCA)
    require __DIR__ . '/modules/alertas.php';

    // Modulos operacionais
    require __DIR__ . '/modules/rat.php';
    require __DIR__ . '/modules/plancon.php';
    require __DIR__ . '/modules/inmet.php';
    require __DIR__ . '/modules/geoespacial.php';
    require __DIR__ . '/modules/sismos.php';
});

require __DIR__ . '/auth.php';

// Health check - sem middleware para evitar dependencia de DB/session.
// Controller (nao closure) para manter as rotas cacheaveis via route:cache.
Route::get('/health', [\App\Http\Controllers\Api\HealthCheckController::class, 'ping'])->withoutMiddleware('web');
