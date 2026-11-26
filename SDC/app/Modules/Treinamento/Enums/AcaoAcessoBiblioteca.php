<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

/** Acao registrada na telemetria da Biblioteca (biblioteca_acessos.acao). */
enum AcaoAcessoBiblioteca: string
{
    case VISUALIZACAO = 'VISUALIZACAO';
    case DOWNLOAD = 'DOWNLOAD';
}
