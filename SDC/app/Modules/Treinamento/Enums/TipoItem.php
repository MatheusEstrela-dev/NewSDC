<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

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
