<?php

use App\Modules\Alertas\Controllers\AlertaAreaController;
use App\Modules\Alertas\Controllers\AlertaController;
use Illuminate\Support\Facades\Route;

Route::prefix('alertas')->name('alertas.')->group(function () {
    Route::get('/', [AlertaController::class, 'index'])
        ->middleware('can:alertas.disparos.view')
        ->name('index');

    // Salva o RASCUNHO. Nao envia nada: o disparo tera rota propria, com
    // can:alertas.disparos.enviar, quando o contrato da API chegar.
    Route::post('/', [AlertaController::class, 'store'])
        ->middleware('can:alertas.disparos.create')
        ->name('store');

    Route::get('/novo', [AlertaController::class, 'novo'])
        ->middleware('can:alertas.disparos.create')
        ->name('novo');

    // POST porque sobe arquivo; nao muda estado nenhum.
    Route::post('/area/previa', [AlertaAreaController::class, 'previa'])
        ->middleware('can:alertas.disparos.create')
        ->name('area.previa');

    /*
     * Rotas de UM alerta: sempre DEPOIS das fixas e com whereNumber. Sem as
     * duas coisas, `/alertas/novo` casaria com `/alertas/{alerta}` e a tela de
     * criacao viraria "alerta 'novo' nao encontrado" (ver geoespacial.php).
     */
    Route::get('/{alerta}', [AlertaController::class, 'show'])
        ->middleware('can:alertas.disparos.view')
        ->whereNumber('alerta')
        ->name('show');
});
