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
    /**
     * $abreArea: quem ve a tela abre a area do curso (ProfessorService::abreAreaDoCurso). As telas
     * da area ja passaram pelo leciona.curso e ficam no padrao; Gestao avulsa e Lista VIP calculam.
     *
     * @return array{id: int, titulo: string, publicado: bool, versao: int|null, cancelavel: bool, ead: bool, area_do_curso: bool}
     */
    public static function de(Treinamento $treinamento, bool $abreArea = true): array
    {
        return [
            'id' => (int) $treinamento->id,
            'titulo' => (string) $treinamento->titulo,
            'publicado' => $treinamento->estaPublicado(),
            'versao' => $treinamento->versao,
            'cancelavel' => $treinamento->podeSerCancelado(),
            // Fora do EAD o menu esconde o que e da sala (provas, correcoes, previa) e o publicar do conteudo.
            'ead' => $treinamento->isEad(),
            // Com a area o menu leva ao Conteudo e a Gestao da area; sem ela, a Gestao avulsa.
            'area_do_curso' => $abreArea && $treinamento->temAreaDoCurso(),
        ];
    }
}
