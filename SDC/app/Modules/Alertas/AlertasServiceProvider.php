<?php

declare(strict_types=1);

namespace App\Modules\Alertas;

use App\Modules\Alertas\Services\AreaDoAlerta;
use App\Modules\Alertas\Services\ProvedoresDeDisparo;
use Illuminate\Support\ServiceProvider;

class AlertasServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AreaDoAlerta::class);

        /*
         * Costura do disparo. A interface Contracts\ProvedorDeDisparo NAO tem
         * binding direto: cada canal tem o seu fornecedor, escolhido em
         * config('alertas.disparo'). Quem precisa disparar pede o resolvedor
         * e chama ->para($canal). Sem integracao, todo canal cai no
         * ProvedorNaoConfigurado, que recusa com mensagem clara.
         *
         * Singleton e seguro sob Octane: o resolvedor nao guarda estado e le
         * a config a cada chamada.
         */
        $this->app->singleton(ProvedoresDeDisparo::class);
    }
}
