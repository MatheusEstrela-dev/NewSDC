<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Treinamento\Models\Treinamento;

/**
 * O que o menu lateral do curso (Area do Gestor) precisa, igual em todas as
 * abas: identificacao, publicacao, versao e se ainda da para cancelar. Quem
 * pode cancelar (permissao) e da tela; aqui so a regra do curso.
 */
final class CursoDoMenu
{
    /** @return array{id: int, titulo: string, publicado: bool, versao: int|null, cancelavel: bool, ead: bool} */
    public static function de(Treinamento $treinamento): array
    {
        return [
            'id' => (int) $treinamento->id,
            'titulo' => (string) $treinamento->titulo,
            'publicado' => $treinamento->estaPublicado(),
            'versao' => $treinamento->versao,
            'cancelavel' => $treinamento->podeSerCancelado(),
            // Fora do EAD o menu esconde a estrutura da turma (conteudo, provas...) e o publicar.
            'ead' => $treinamento->isEad(),
        ];
    }
}
