<?php

use App\Modules\Pae\Controllers\PaeAdmissibilidadeController;
use App\Modules\Pae\Controllers\PaeAnexoController;
use App\Modules\Pae\Controllers\PaeChecklistController;
use App\Modules\Pae\Controllers\PaeComunicacaoController;
use App\Modules\Pae\Controllers\PaeInformacoesController;
use App\Modules\Pae\Controllers\PaeNotificacaoController;
use App\Modules\Pae\Controllers\PaeProtocoloController;
use App\Modules\Pae\Http\Middleware\SoResponsavelAltera;

Route::prefix('pae')->name('pae.')->middleware(SoResponsavelAltera::class)->group(function () {

    // Lista de protocolos — pagina principal do modulo PAE
    Route::get('/', [PaeProtocoloController::class, 'index'])
        ->name('protocolos.index')
        ->middleware('can:pae.protocolos.view');

    // Abre a pasta do protocolo; sem protocolo_id volta para a lista. O endereco
    // esta gravado nos avisos ja entregues no sino.
    Route::get('/protocolo', [PaeProtocoloController::class, 'abrirPasta'])
        ->name('index')
        ->middleware('can:pae.protocolos.view');

    Route::get('/protocolo/proximo-numero', [PaeProtocoloController::class, 'proximoNumero'])
        ->name('protocolos.proximo-numero')
        ->middleware('can:pae.protocolos.create');

    Route::post('/protocolo', [PaeProtocoloController::class, 'store'])
        ->name('protocolos.store')
        ->middleware('can:pae.protocolos.create');

    Route::get('/protocolo/{paeProtocolo}/historico', [PaeProtocoloController::class, 'historico'])
        ->name('protocolos.historico')
        ->middleware('can:pae.protocolos.view');

    Route::scopeBindings()->prefix('/protocolo/{paeProtocolo}/anexos')->name('protocolo.anexos.')->group(function () {
        Route::get('/', [PaeAnexoController::class, 'index'])
            ->name('index')
            ->middleware('can:pae.protocolos.view');

        Route::post('/', [PaeAnexoController::class, 'store'])
            ->name('store')
            ->middleware('can:pae.protocolos.edit');

        Route::delete('/{paeAnexo}', [PaeAnexoController::class, 'destroy'])
            ->name('destroy')
            ->middleware('can:pae.protocolos.edit');

        Route::get('/{paeAnexo}/download', [PaeAnexoController::class, 'download'])
            ->name('download')
            ->middleware('can:pae.protocolos.view');

        Route::get('/{paeAnexo}/visualizar', [PaeAnexoController::class, 'visualizar'])
            ->name('view')
            ->middleware('can:pae.protocolos.view');

        Route::get('/{paeAnexo}/leitura', [PaeAnexoController::class, 'leitura'])
            ->name('leitura')
            ->middleware('can:pae.protocolos.view');
    });

    Route::get('/protocolo/{paeProtocolo}/checklist/{pasta:slug}', [PaeChecklistController::class, 'show'])
        ->withoutScopedBindings()
        ->name('protocolo.checklist.show')
        ->middleware('can:pae.protocolos.view');

    Route::put('/protocolo/{paeProtocolo}/checklist/{pasta:slug}', [PaeChecklistController::class, 'salvar'])
        ->withoutScopedBindings()
        ->name('protocolo.checklist.salvar')
        ->middleware('can:pae.protocolos.edit');

    Route::get('/protocolo/{paeProtocolo}/informacoes', PaeInformacoesController::class)
        ->name('protocolo.informacoes')
        ->middleware('can:pae.protocolos.view');

    Route::put('/protocolo/{paeProtocolo}/identificacao', [PaeAdmissibilidadeController::class, 'identificar'])
        ->name('protocolo.identificacao')
        ->middleware('can:pae.protocolos.edit');

    Route::put('/protocolo/{paeProtocolo}/identificacao/completar', [PaeAdmissibilidadeController::class, 'completarIdentificacao'])
        ->name('protocolo.identificacao.completar')
        ->middleware('can:pae.protocolos.edit');

    Route::get('/protocolo/{paeProtocolo}/admissibilidade', [PaeAdmissibilidadeController::class, 'show'])
        ->name('protocolo.admissibilidade.show')
        ->middleware('can:pae.protocolos.view');

    Route::put('/protocolo/{paeProtocolo}/admissibilidade', [PaeAdmissibilidadeController::class, 'salvar'])
        ->name('protocolo.admissibilidade.salvar')
        ->middleware('can:pae.protocolos.edit');

    Route::put('/protocolo/{paeProtocolo}/municipios-zas-zss', [PaeAdmissibilidadeController::class, 'salvarMunicipiosLegados'])
        ->name('protocolo.admissibilidade.municipios')
        ->middleware('can:pae.protocolos.edit');

    Route::post('/protocolo/{paeProtocolo}/admissibilidade/decisoes', [PaeAdmissibilidadeController::class, 'decidir'])
        ->name('protocolo.admissibilidade.decidir')
        ->middleware('can:pae.protocolos.validar');

    Route::post('/comunicacoes/{paeComunicacao}/registro', [PaeComunicacaoController::class, 'registrar'])
        ->name('comunicacoes.registrar')
        ->middleware('can:pae.protocolos.edit');

    Route::get('/comunicacoes/{paeComunicacao}/comprovante', [PaeComunicacaoController::class, 'comprovante'])
        ->name('comunicacoes.comprovante')
        ->middleware('can:pae.protocolos.view');

    Route::post('/protocolo/{paeProtocolo}/status', [PaeProtocoloController::class, 'changeStatus'])
        ->name('protocolos.status')
        ->middleware('can:pae.protocolos.edit');

    Route::post('/protocolo/{paeProtocolo}/encerrar-espera', [PaeNotificacaoController::class, 'encerrarEspera'])
        ->name('protocolo.encerrar-espera')
        ->middleware('can:pae.protocolos.validar');

    Route::post('/protocolo/{paeProtocolo}/reabrir-analise', [PaeProtocoloController::class, 'reabrirAnalise'])
        ->name('protocolo.reabrir-analise')
        ->middleware('can:pae.protocolos.validar');

    // Abre outro protocolo, de quem relaciona: o de origem nao muda.
    Route::post('/protocolo/{paeProtocolo}/relacionar', [PaeProtocoloController::class, 'relacionar'])
        ->withoutMiddleware(SoResponsavelAltera::class)
        ->name('protocolo.relacionar')
        ->middleware('can:pae.protocolos.create');

    Route::put('/protocolo/{paeProtocolo}/assign', [PaeProtocoloController::class, 'assign'])
        ->name('protocolo.assign')
        ->middleware('can:pae.protocolos.atribuir');

    Route::put('/protocolo/{paeProtocolo}/notificacao-feam', [PaeProtocoloController::class, 'atualizarNotificacaoFeam'])
        ->name('protocolo.notificacao-feam')
        ->middleware('can:pae.protocolos.edit');

    Route::post('/protocolo/{paeProtocolo}/ccpae', [PaeProtocoloController::class, 'emitirCcpae'])
        ->name('protocolo.ccpae.store')
        ->middleware('can:pae.protocolos.edit');

    Route::post('/protocolo/{paeProtocolo}/notificacoes', [PaeNotificacaoController::class, 'store'])
        ->name('protocolo.notificacoes.store')
        ->middleware('can:pae.protocolos.edit');

    Route::post('/notificacoes/{paeNotificacao}/devolutiva', [PaeNotificacaoController::class, 'devolutiva'])
        ->name('notificacoes.devolutiva')
        ->middleware('can:pae.protocolos.edit');

    Route::post('/notificacoes/{paeNotificacao}/dilacoes', [PaeNotificacaoController::class, 'dilacao'])
        ->name('notificacoes.dilacoes.store')
        ->middleware('can:pae.protocolos.edit');

    Route::delete('/protocolos/{paeProtocolo}', [PaeProtocoloController::class, 'destroy'])
        ->name('protocolos.destroy')
        ->middleware('can:pae.protocolos.delete');

    Route::patch('/protocolos/{paeProtocolo}/arquivar', [PaeProtocoloController::class, 'arquivar'])
        ->name('protocolos.arquivar')
        ->middleware('can:pae.protocolos.arquivar');

    Route::patch('/protocolos/{paeProtocolo}/desarquivar', [PaeProtocoloController::class, 'desarquivar'])
        ->name('protocolos.desarquivar')
        ->middleware('can:pae.protocolos.arquivar');

    Route::get('/export', [PaeProtocoloController::class, 'export'])
        ->name('export')
        ->middleware('can:pae.protocolos.export');
});
