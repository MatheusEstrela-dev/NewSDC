<?php

use App\Modules\Treinamento\Controllers\Admin\ProfessorCandidatosController;
use App\Modules\Treinamento\Controllers\Admin\ProfessorDestroyController;
use App\Modules\Treinamento\Controllers\Admin\ProfessorStoreController;
use App\Modules\Treinamento\Controllers\Professor\AlunosController;
use App\Modules\Treinamento\Controllers\Professor\AreaDoGestorRedirectController;
use App\Modules\Treinamento\Controllers\Professor\CapaDestroyController;
use App\Modules\Treinamento\Controllers\Professor\CapaStoreController;
use App\Modules\Treinamento\Controllers\Professor\ConteudoController;
use App\Modules\Treinamento\Controllers\Professor\CorrecaoStoreController;
use App\Modules\Treinamento\Controllers\Professor\CorrecoesController;
use App\Modules\Treinamento\Controllers\Professor\CursoDesativarController;
use App\Modules\Treinamento\Controllers\Professor\CursoPausarController;
use App\Modules\Treinamento\Controllers\Professor\CursoReativarController;
use App\Modules\Treinamento\Controllers\Professor\CursoRetomarController;
use App\Modules\Treinamento\Controllers\Professor\EntregaArquivoController;
use App\Modules\Treinamento\Controllers\Professor\GestaoController;
use App\Modules\Treinamento\Controllers\Professor\ItemAgendaController;
use App\Modules\Treinamento\Controllers\Professor\ItemArquivoController;
use App\Modules\Treinamento\Controllers\Professor\ItemDestroyController;
use App\Modules\Treinamento\Controllers\Professor\ItemReordenarController;
use App\Modules\Treinamento\Controllers\Professor\ItemStoreController;
use App\Modules\Treinamento\Controllers\Professor\ItemUpdateController;
use App\Modules\Treinamento\Controllers\Professor\PastaDestroyController;
use App\Modules\Treinamento\Controllers\Professor\PastaReordenarController;
use App\Modules\Treinamento\Controllers\Professor\PastaStoreController;
use App\Modules\Treinamento\Controllers\Professor\PastaUpdateController;
use App\Modules\Treinamento\Controllers\Professor\PreviaController;
use App\Modules\Treinamento\Controllers\Professor\Prova\ImportarQuestoesController;
use App\Modules\Treinamento\Controllers\Professor\Prova\LiberacaoStoreController;
use App\Modules\Treinamento\Controllers\Professor\Prova\QuestoesEmLoteController;
use App\Modules\Treinamento\Controllers\Professor\Prova\ProvasController;
use App\Modules\Treinamento\Controllers\Professor\Prova\ProvaShowController;
use App\Modules\Treinamento\Controllers\Professor\Prova\ProvaUpdateController;
use App\Modules\Treinamento\Controllers\Professor\Prova\QuestaoDestroyController;
use App\Modules\Treinamento\Controllers\Professor\Prova\QuestaoOrdemController;
use App\Modules\Treinamento\Controllers\Professor\Prova\QuestaoStoreController;
use App\Modules\Treinamento\Controllers\Professor\Prova\QuestaoUpdateController;
use App\Modules\Treinamento\Controllers\Professor\PublicarController;
use App\Modules\Treinamento\Controllers\Professor\Video\ItemVideoDesvincularController;
use App\Modules\Treinamento\Controllers\Professor\Video\ItemVideoVincularController;
use App\Modules\Treinamento\Controllers\Professor\Video\ReprocessarController;
use App\Modules\Treinamento\Controllers\Professor\Video\StatusController;
use App\Modules\Treinamento\Controllers\Professor\Video\UploadAbrirController;
use App\Modules\Treinamento\Controllers\Professor\Video\UploadCancelarController;
use App\Modules\Treinamento\Controllers\Professor\Video\UploadFinalizarController;
use App\Modules\Treinamento\Controllers\Professor\Video\UploadParteController;
use App\Modules\Treinamento\Controllers\Professor\Video\VideoDestroyController;
use App\Modules\Treinamento\Controllers\Professor\Video\VideoIndexController;
use App\Modules\Treinamento\Controllers\Professor\Video\VideoStoreController;
use App\Modules\Treinamento\Controllers\Professor\Video\VideoUpdateController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotas: Treinamento - area do curso (EAD completo; grade e Gestao nas
| modalidades com chamada) e designacao de professores (so EAD)
|--------------------------------------------------------------------------
| Incluido de dentro do grupo prefix('treinamentos')->name('treinamentos.')
| de routes/modules/treinamento.php, antes do wildcard /{id}.
*/

// Link antigo da Area do Gestor: leva a tela de Capacitacoes, so de quem gerencia (cursos.view e do aluno e nao entra).
Route::get('professor', AreaDoGestorRedirectController::class)
    ->middleware('permission:treinamento.professor.acessar|treinamento.cursos.edit|treinamento.gestor.acessar')
    ->name('professor.index');

// Entra quem tem o acesso de professor ou quem edita cursos (admin abre a area de qualquer curso).
Route::prefix('professor')->name('professor.')->middleware('permission:treinamento.professor.acessar|treinamento.cursos.edit')->group(function () {
    // Biblioteca de videos: declarada antes das rotas com /{treinamento}.
    Route::get('/videos', VideoIndexController::class)->name('videos.index');
    Route::post('/videos', VideoStoreController::class)->name('videos.store');

    Route::middleware('gerencia.video')->prefix('/videos/{video}')->scopeBindings()->group(function () {
        Route::put('/', VideoUpdateController::class)->name('videos.update');
        Route::delete('/', VideoDestroyController::class)->name('videos.destroy');
        Route::get('/status', StatusController::class)->name('videos.status');
        Route::post('/reprocessar', ReprocessarController::class)->name('videos.reprocessar');
        Route::post('/upload', UploadAbrirController::class)->name('videos.upload.abrir');
        Route::put('/upload/{upload}/partes/{n}', UploadParteController::class)
            ->whereUuid('upload')->whereNumber('n')->name('videos.upload.parte');
        Route::post('/upload/{upload}/finalizar', UploadFinalizarController::class)
            ->whereUuid('upload')->name('videos.upload.finalizar');
        Route::delete('/upload/{upload}', UploadCancelarController::class)
            ->whereUuid('upload')->name('videos.upload.cancelar');
    });

    // Grade do curso (pastas e itens) e Gestao da area: EAD e as modalidades com chamada, em que
    // as pastas sao as aulas da presenca.
    Route::middleware('leciona.curso:grade')->group(function () {
        Route::get('/{treinamento}/conteudo', ConteudoController::class)->name('conteudo');
        // Aba Gestao (vagas, periodo, cronograma, historico): so quem abre a gestao.
        Route::get('/{treinamento}/gestao', GestaoController::class)->middleware('can:treinamento.gestor.acessar')->name('gestao');

        // Pastas, itens e provas: na versao EAD publicada ou substituida os servicos recusam
        // com 422 (TravaDoConteudo); a data do item no cronograma segue livre (itens.agenda).
        Route::post('/{treinamento}/pastas', PastaStoreController::class)->name('pastas.store');
        Route::put('/{treinamento}/pastas/{modulo}', PastaUpdateController::class)->name('pastas.update');
        Route::delete('/{treinamento}/pastas/{modulo}', PastaDestroyController::class)->name('pastas.destroy');
        Route::post('/{treinamento}/pastas-ordem', PastaReordenarController::class)->name('pastas.ordem');

        Route::post('/{treinamento}/pastas/{modulo}/itens', ItemStoreController::class)->name('itens.store');
        Route::post('/{treinamento}/pastas/{modulo}/itens-ordem', ItemReordenarController::class)->name('itens.ordem');
        Route::post('/{treinamento}/itens/{item}', ItemUpdateController::class)->name('itens.update');
        Route::delete('/{treinamento}/itens/{item}', ItemDestroyController::class)->name('itens.destroy');
        Route::put('/{treinamento}/itens/{item}/agenda', ItemAgendaController::class)->name('itens.agenda');
        Route::get('/{treinamento}/itens/{item}/arquivo', ItemArquivoController::class)->name('itens.arquivo');
        Route::put('/{treinamento}/itens/{item}/video', ItemVideoVincularController::class)->name('itens.video.vincular');
        Route::delete('/{treinamento}/itens/{item}/video', ItemVideoDesvincularController::class)->name('itens.video.desvincular');
    });

    // Sala de aula do EAD: andamento dos alunos, provas, correcoes, previa, capa e o publicar do
    // conteudo. Fora do EAD respondem 404 (o presencial publica pelos detalhes do curso).
    Route::middleware('leciona.curso')->group(function () {
        Route::get('/{treinamento}/alunos', AlunosController::class)->name('alunos');
        Route::get('/{treinamento}/correcoes', CorrecoesController::class)->name('correcoes');
        Route::post('/{treinamento}/entregas/{entrega}/correcao', CorrecaoStoreController::class)->name('entregas.correcao');
        Route::get('/{treinamento}/entregas/{entrega}/arquivo', EntregaArquivoController::class)->name('entregas.arquivo');
        Route::get('/{treinamento}/previa', PreviaController::class)->name('previa');
        Route::get('/{treinamento}/provas', ProvasController::class)->name('provas');
        Route::get('/{treinamento}/provas/{prova}', ProvaShowController::class)->whereNumber('prova')->name('provas.show');
        Route::put('/{treinamento}/provas/{prova}', ProvaUpdateController::class)->whereNumber('prova')->name('provas.update');
        Route::post('/{treinamento}/provas/{prova}/questoes', QuestaoStoreController::class)->whereNumber('prova')->name('provas.questoes.store');
        // Importar de PDF ou Word: a leitura devolve a previa; o lote grava o que foi conferido.
        Route::post('/{treinamento}/provas/{prova}/importar', ImportarQuestoesController::class)->whereNumber('prova')->name('provas.importar');
        Route::post('/{treinamento}/provas/{prova}/questoes-em-lote', QuestoesEmLoteController::class)->whereNumber('prova')->name('provas.questoes.lote');
        Route::put('/{treinamento}/provas/{prova}/questoes/{questao}', QuestaoUpdateController::class)->whereNumber(['prova', 'questao'])->name('provas.questoes.update');
        Route::delete('/{treinamento}/provas/{prova}/questoes/{questao}', QuestaoDestroyController::class)->whereNumber(['prova', 'questao'])->name('provas.questoes.destroy');
        Route::post('/{treinamento}/provas/{prova}/questoes-ordem', QuestaoOrdemController::class)->whereNumber('prova')->name('provas.questoes.ordem');
        Route::post('/{treinamento}/provas/{prova}/liberacoes', LiberacaoStoreController::class)->whereNumber('prova')->name('provas.liberacoes.store');
        Route::post('/{treinamento}/publicar', PublicarController::class)->name('publicar');
        Route::post('/{treinamento}/capa', CapaStoreController::class)->name('capa.store');
        Route::delete('/{treinamento}/capa', CapaDestroyController::class)->name('capa.destroy');
    });
});

// Pausa e retomada: RN04 restringe a chefia. Alem de `gerencia.ciclo.curso`
// (que mantem o 404 para curso nao-EAD), exige `treinamento.cursos.pausar`:
// professor designado sem o slug recebe 403. Substitui a regra da issue #86,
// que deixava a pausa com quem conduz a turma. Nao encerra nada (reversivel).
Route::prefix('professor')->name('professor.')
    ->middleware(['gerencia.ciclo.curso', 'can:treinamento.cursos.pausar'])
    ->group(function () {
        Route::post('/{treinamento}/pausar', CursoPausarController::class)->name('pausar');
        Route::post('/{treinamento}/retomar', CursoRetomarController::class)->name('retomar');
    });

// Desativar e reativar: issue #86 trata a desativacao como ENCERRAMENTO do
// curso, ao lado do cancelamento. Alem de `gerencia.ciclo.curso` (que mantem o
// 404 para curso nao-EAD), exige `treinamento.cursos.cancelar`: professor
// designado sem o slug recebe 403.
Route::prefix('professor')->name('professor.')
    ->middleware(['gerencia.ciclo.curso', 'can:treinamento.cursos.cancelar'])
    ->group(function () {
        Route::post('/{treinamento}/desativar', CursoDesativarController::class)->name('desativar');
        Route::post('/{treinamento}/reativar', CursoReativarController::class)->name('reativar');
    });

// Designacao de professores: configuracao estrutural do curso (issue #86).
Route::middleware(['can:treinamento.cursos.edit', 'can:treinamento.cursos.configurar'])->group(function () {
    Route::get('/professores/candidatos', ProfessorCandidatosController::class)->name('professores.candidatos');
    Route::post('/{treinamento}/professores', ProfessorStoreController::class)->name('professores.store');
    Route::delete('/{treinamento}/professores/{userId}', ProfessorDestroyController::class)->name('professores.destroy');
});
