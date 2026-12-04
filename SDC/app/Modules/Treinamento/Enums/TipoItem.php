<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

use App\Modules\Treinamento\Models\Treinamento;

enum TipoItem: string
{
    case PDF = 'PDF';
    case PROJETO = 'PROJETO';
    case PROVA = 'PROVA';
    case VIDEO = 'VIDEO';

    public function getLabel(): string
    {
        return match ($this) {
            self::PDF => 'Material em PDF',
            self::PROJETO => 'Projeto',
            self::PROVA => 'Prova',
            self::VIDEO => 'Vídeo',
        };
    }

    /** Itens cujo conteudo e um arquivo enviado junto com o cadastro. */
    public function exigeArquivo(): bool
    {
        return $this === self::PDF;
    }

    /**
     * Prova online e entrega de projeto acontecem na sala de aula (so EAD). Fora dela nao ha onde
     * o aluno responder ou entregar, e a conclusao do presencial e pela frequencia, nao por item.
     */
    public function exigeSalaDeAula(): bool
    {
        return $this === self::PROVA || $this === self::PROJETO;
    }

    /**
     * Tipos que a grade do curso aceita: todos no EAD; nas modalidades sem sala, so os materiais
     * de apoio da aula (PDF/PPTX e video).
     *
     * @return list<self>
     */
    public static function disponiveisPara(Treinamento $curso): array
    {
        $temSala = $curso->isEad();

        return array_values(array_filter(self::cases(), fn (self $tipo) => $temSala || ! $tipo->exigeSalaDeAula()));
    }

    /** Como o item aparece no cronograma da Gestao quando ganha data no Conteudo. */
    public function tipoNoCronograma(): TipoEventoCronograma
    {
        return match ($this) {
            self::PROVA => TipoEventoCronograma::PROVA,
            self::PROJETO => TipoEventoCronograma::ENTREGA,
            self::PDF, self::VIDEO => TipoEventoCronograma::AULA,
        };
    }
}
