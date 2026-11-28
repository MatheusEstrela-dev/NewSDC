<?php

declare(strict_types=1);

namespace App\Modules\Treinamento;

use App\Modules\Treinamento\Console\CopiarParaBancoCommand;
use App\Modules\Treinamento\Console\EncerrarCursosVencidosCommand;
use App\Modules\Treinamento\Console\GerarCodigosCertificadosCommand;
use App\Modules\Treinamento\Console\ImportarBibliotecaCommand;
use App\Modules\Treinamento\Console\PreencherMunicipioInscritoCommand;
use App\Modules\Treinamento\Console\ReavaliarConclusoesCommand;
use App\Modules\Treinamento\Console\VincularCatalogoCommand;
use App\Modules\Treinamento\Http\Middleware\GerenciaCicloDoCurso;
use App\Modules\Treinamento\Http\Middleware\GerenciaVideo;
use App\Modules\Treinamento\Http\Middleware\LecionaCurso;
use App\Modules\Treinamento\Http\Middleware\TransicaoDeStatusAutorizada;
use App\Modules\Treinamento\Models\AvaliacaoCurso;
use App\Modules\Treinamento\Models\Certificado;
use App\Modules\Treinamento\Models\Curso;
use App\Modules\Treinamento\Models\CursoCronograma;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Observers\CursoTempoRealObserver;
use App\Modules\Treinamento\Observers\IndicadoresTempoRealObserver;
use App\Modules\Treinamento\Support\LotacaoDasPessoas;
use Illuminate\Support\ServiceProvider;

class TreinamentoServiceProvider extends ServiceProvider
{
    /**
     * Register services
     */
    public function register(): void
    {
        // scoped(), nao singleton(): a lotacao em cache vale so para a requisicao (Octane).
        $this->app->scoped(LotacaoDasPessoas::class);
    }

    /**
     * Bootstrap services
     *
     * NOTA: As rotas do módulo são carregadas via routes/web.php dentro do
     * middleware group 'auth' (que inclui 'web'). NÃO usar loadRoutesFrom()
     * aqui, pois isso registra rotas SEM os middlewares web/auth, causando
     * 403 para todos os usuários. Padrão: mesmo que RatServiceProvider.
     */
    public function boot(): void
    {
        // Rotas carregadas via routes/web.php -> routes/modules/treinamento.php

        $this->app['router']->aliasMiddleware('leciona.curso', LecionaCurso::class);
        $this->app['router']->aliasMiddleware('gerencia.video', GerenciaVideo::class);
        $this->app['router']->aliasMiddleware('gerencia.ciclo.curso', GerenciaCicloDoCurso::class);
        $this->app['router']->aliasMiddleware('transicao.status.curso', TransicaoDeStatusAutorizada::class);

        Treinamento::observe(CursoTempoRealObserver::class);
        Inscricao::observe(CursoTempoRealObserver::class);

        // Dado que so o painel de indicadores conta.
        foreach ([AvaliacaoCurso::class, Certificado::class, Curso::class, CursoCronograma::class] as $modelo) {
            $modelo::observe(IndicadoresTempoRealObserver::class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                CopiarParaBancoCommand::class,
                GerarCodigosCertificadosCommand::class,
                ReavaliarConclusoesCommand::class,
                VincularCatalogoCommand::class,
                PreencherMunicipioInscritoCommand::class,
                ImportarBibliotecaCommand::class,
                EncerrarCursosVencidosCommand::class,
            ]);
        }
    }
}
