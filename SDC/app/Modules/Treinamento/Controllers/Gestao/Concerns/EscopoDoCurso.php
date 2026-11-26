<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Gestao\Concerns;

use App\Modules\Treinamento\Models\CursoCronograma;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;

/**
 * IDOR: a rota manda {treinamento} e {item} como bindings
 * independentes - nada impede quem tem `treinamento.cursos.configurar` (slug
 * geral, nao por curso) de trocar o id do item na URL por um de outro
 * curso. Mesmo check de App\Modules\Treinamento\Services\ConteudoCursoService::garantirDoCurso()
 * (modulo EAD), aqui do lado do gestor.
 */
trait EscopoDoCurso
{
    private function garantirItemDoCurso(Treinamento $treinamento, CursoCronograma $item): void
    {
        abort_unless((int) $item->treinamento_id === (int) $treinamento->id, 404);
    }

    /** Turma de outra versao na URL ou no corpo: 404. */
    private function garantirTurmaDoCurso(Treinamento $treinamento, Turma $turma): void
    {
        abort_unless((int) $turma->treinamento_id === (int) $treinamento->id, 404);
    }

    /** Inscricao de outro curso na URL: 404. */
    private function garantirInscricaoDoCurso(Treinamento $treinamento, Inscricao $inscricao): void
    {
        abort_unless((int) $inscricao->treinamento_id === (int) $treinamento->id, 404);
    }
}
