<?php

use App\Modules\Treinamento\Controllers\Biblioteca\BibliotecaArquivoController;
use App\Modules\Treinamento\Controllers\Biblioteca\BibliotecaIndexController;
use App\Modules\Treinamento\Controllers\Biblioteca\IndicadoresBibliotecaController;
use App\Modules\Treinamento\Controllers\Biblioteca\IndicadoresBibliotecaCsvController;
use App\Modules\Treinamento\Controllers\Biblioteca\MaterialDestroyController;
use App\Modules\Treinamento\Controllers\Biblioteca\MaterialStoreController;
use App\Modules\Treinamento\Controllers\Biblioteca\MaterialUpdateController;
use App\Modules\Treinamento\Models\MaterialBiblioteca;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas: Treinamento - Biblioteca (Integracao de Saberes), servidor
|--------------------------------------------------------------------------
| Incluido de dentro do grupo prefix('treinamentos')->name('treinamentos.')
| de routes/modules/treinamento.php, antes do wildcard /{id}. Ver e baixar:
| qualquer servidor com treinamento.biblioteca.view; gerir e indicadores:
| treinamento.biblioteca.manage. {material} so numerico: /indicadores nao
| colide com ele.
*/

Route::prefix('biblioteca')->name('biblioteca.')->group(function () {
    Route::middleware('can:'.MaterialBiblioteca::PERMISSAO_VER)->group(function () {
        Route::get('/', BibliotecaIndexController::class)->name('index');
        Route::get('/{material}/visualizar', [BibliotecaArquivoController::class, 'visualizar'])
            ->whereNumber('material')
            ->name('visualizar');
        Route::get('/{material}/baixar', [BibliotecaArquivoController::class, 'baixar'])
            ->whereNumber('material')
            ->middleware('throttle:60,1,biblioteca-baixar')
            ->name('baixar');
        Route::get('/{material}/capa', [BibliotecaArquivoController::class, 'capa'])
            ->whereNumber('material')
            ->name('capa');
    });

    Route::middleware('can:'.MaterialBiblioteca::PERMISSAO_GERENCIAR)->group(function () {
        Route::get('/indicadores', IndicadoresBibliotecaController::class)->name('indicadores');
        Route::get('/indicadores/csv', IndicadoresBibliotecaCsvController::class)->name('indicadores.csv');
        Route::post('/', MaterialStoreController::class)->name('store');
        // Multipart sem _method: o upload de arquivo nao chega por PUT/PATCH no PHP.
        Route::post('/{material}', MaterialUpdateController::class)
            ->whereNumber('material')
            ->name('update');
        Route::delete('/{material}', MaterialDestroyController::class)
            ->whereNumber('material')
            ->name('destroy');
    });
});
