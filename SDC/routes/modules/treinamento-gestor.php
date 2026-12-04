<?php

use App\Modules\Treinamento\Controllers\Gestao\CancelarController;
use App\Modules\Treinamento\Controllers\Gestao\CronogramaDestroyController;
use App\Modules\Treinamento\Controllers\Gestao\CronogramaIndexController;
use App\Modules\Treinamento\Controllers\Gestao\CronogramaStoreController;
use App\Modules\Treinamento\Controllers\Gestao\CronogramaUpdateController;
use App\Modules\Treinamento\Controllers\Gestao\InscricaoTrocarTurmaController;
use App\Modules\Treinamento\Controllers\Gestao\ListaVip\ListaVipBuscaController;
use App\Modules\Treinamento\Controllers\Gestao\ListaVip\ListaVipColarController;
use App\Modules\Treinamento\Controllers\Gestao\ListaVip\ListaVipController;
use App\Modules\Treinamento\Controllers\Gestao\ListaVip\ListaVipPessoaDestroyController;
use App\Modules\Treinamento\Controllers\Gestao\ListaVip\ListaVipPessoaStoreController;
use App\Modules\Treinamento\Controllers\Gestao\PeriodoUpdateController;
use App\Modules\Treinamento\Controllers\Gestao\ShowController;
use App\Modules\Treinamento\Controllers\Gestao\TurmaCancelarController;
use App\Modules\Treinamento\Controllers\Gestao\TurmaMoverInscricoesController;
use App\Modules\Treinamento\Controllers\Gestao\TurmaPausarController;
use App\Modules\Treinamento\Controllers\Gestao\TurmaRetomarController;
use App\Modules\Treinamento\Controllers\Gestao\TurmaStoreController;
use App\Modules\Treinamento\Controllers\Gestao\TurmaUpdateController;
use App\Modules\Treinamento\Controllers\Gestao\VagasUpdateController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas: gestao do curso (vagas, periodo, cronograma, historico e
| cancelamento). Issue #86, bloco 2. Sem listagem propria: o curso EAD e
| gerido pela aba Gestao da Area do Gestor (treinamentos.professor.gestao)
| e as demais modalidades pelo botao do detalhe do curso (show).
|--------------------------------------------------------------------------
|
| Incluido direto em routes/web.php, dentro do grupo auth, logo apos
| routes/modules/treinamento.php: aquele arquivo e de outro bloco (seguranca)
| e nao ganha um novo require.
|
| O prefixo de URL e "treinamentos-gestor" (segmento proprio, com hifen) de
| PROPOSITO, nao "treinamentos/gestor": routes/modules/treinamento.php tem um
| wildcard aberto `/{id}` sem whereNumber (TreinamentoShowController, so com
| treinamento.cursos.view) registrado ANTES deste arquivo na ordem de
| inclusao. Qualquer rota em /treinamentos/<algo-nao-numerico> cairia nesse
| wildcard primeiro, trocando a permissao exigida sem aviso. Um primeiro
| segmento proprio elimina a colisao de vez, sem depender da ordem de
| inclusao nem exigir tocar em treinamento.php.
|
| Nomes de rota continuam "treinamentos.gestor.*" (Sidebar.vue e
| config/permissions.php ja esperam esse nome, independente da URL).
|
| Leitura: treinamento.gestor.acessar. Escrita estrutural (vagas,
| periodo, cronograma): treinamento.cursos.configurar. Cancelar (curso ou
| turma) e pausar/retomar turma: treinamento.cursos.cancelar.
*/
Route::prefix('treinamentos-gestor')
    ->name('treinamentos.gestor.')
    ->middleware('can:treinamento.gestor.acessar')
    ->group(function () {
        Route::get('/{treinamento}', ShowController::class)->whereNumber('treinamento')->name('show');
        Route::get('/{treinamento}/cronograma', CronogramaIndexController::class)->whereNumber('treinamento')->name('cronograma.index');

        Route::middleware('can:treinamento.cursos.configurar')->group(function () {
            Route::put('/{treinamento}/vagas', VagasUpdateController::class)->whereNumber('treinamento')->name('vagas.update');
            Route::put('/{treinamento}/periodo', PeriodoUpdateController::class)->whereNumber('treinamento')->name('periodo.update');
            Route::post('/{treinamento}/cronograma', CronogramaStoreController::class)->whereNumber('treinamento')->name('cronograma.store');
            Route::put('/{treinamento}/cronograma/{item}', CronogramaUpdateController::class)->whereNumber(['treinamento', 'item'])->name('cronograma.update');
            Route::delete('/{treinamento}/cronograma/{item}', CronogramaDestroyController::class)->whereNumber(['treinamento', 'item'])->name('cronograma.destroy');

            // Turmas da versao (cada uma com periodo, vagas e cronograma proprios).
            Route::post('/{treinamento}/turmas', TurmaStoreController::class)->whereNumber('treinamento')->name('turmas.store');
            Route::put('/{treinamento}/turmas/{turma}', TurmaUpdateController::class)->whereNumber(['treinamento', 'turma'])->name('turmas.update');
        });

        // Mover alunos entre turmas e trocar a turma de uma inscricao: quem gere inscricoes.
        Route::middleware('can:treinamento.inscricoes.manage')->group(function () {
            Route::post('/{treinamento}/turmas/{turma}/mover', TurmaMoverInscricoesController::class)->whereNumber(['treinamento', 'turma'])->name('turmas.mover');
            Route::put('/{treinamento}/inscricoes/{inscricao}/turma', InscricaoTrocarTurmaController::class)->whereNumber(['treinamento', 'inscricao'])->name('inscricoes.turma');
        });

        // Lista VIP do curso: cuida dela quem abre a Gestao (o grupo ja exige
        // treinamento.gestor.acessar); fora da Area do professor, sem leciona.curso.
        Route::prefix('/{treinamento}/lista-vip')->whereNumber('treinamento')->name('lista-vip')->group(function () {
            Route::get('/', ListaVipController::class);
            Route::get('/pessoas', ListaVipBuscaController::class)->name('.busca');
            Route::post('/pessoas', ListaVipPessoaStoreController::class)->name('.pessoas.store');
            Route::delete('/pessoas/{entrada}', ListaVipPessoaDestroyController::class)->whereNumber('entrada')->name('.pessoas.destroy');
            Route::post('/colar', ListaVipColarController::class)->name('.colar');
        });

        Route::post('/{treinamento}/cancelar', CancelarController::class)
            ->whereNumber('treinamento')
            ->middleware('can:treinamento.cursos.cancelar')
            ->name('cancelar');

        Route::post('/{treinamento}/turmas/{turma}/cancelar', TurmaCancelarController::class)
            ->whereNumber(['treinamento', 'turma'])
            ->middleware('can:treinamento.cursos.cancelar')
            ->name('turmas.cancelar');

        // Pausar e retomar a turma: substatus ao lado do cancelar, com a mesma permissao.
        Route::post('/{treinamento}/turmas/{turma}/pausar', TurmaPausarController::class)
            ->whereNumber(['treinamento', 'turma'])
            ->middleware('can:treinamento.cursos.cancelar')
            ->name('turmas.pausar');
        Route::post('/{treinamento}/turmas/{turma}/retomar', TurmaRetomarController::class)
            ->whereNumber(['treinamento', 'turma'])
            ->middleware('can:treinamento.cursos.cancelar')
            ->name('turmas.retomar');
    });
