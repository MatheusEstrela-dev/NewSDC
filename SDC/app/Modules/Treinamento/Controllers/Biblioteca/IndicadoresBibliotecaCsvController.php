<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Biblioteca;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Requests\Biblioteca\IndicadoresBibliotecaRequest;
use App\Modules\Treinamento\Services\IndicadoresBibliotecaService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exporta os indicadores da Biblioteca em CSV que abre no Excel pt-BR:
 * BOM UTF-8 e separador ponto e virgula.
 */
class IndicadoresBibliotecaCsvController extends Controller
{
    private const CABECALHO = ['Material', 'Tipo', 'Município', 'Downloads', 'Visualizações'];

    public function __construct(private readonly IndicadoresBibliotecaService $indicadores) {}

    public function __invoke(IndicadoresBibliotecaRequest $request): StreamedResponse
    {
        $filtros = $request->filtros();

        return response()->streamDownload(function () use ($filtros): void {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\u{FEFF}");
            fputcsv($saida, self::CABECALHO, ';');
            foreach ($this->indicadores->linhasCsv($filtros) as $linha) {
                fputcsv($saida, array_map([$this, 'neutralizarFormula'], $linha), ';');
            }
            fclose($saida);
        }, 'biblioteca-indicadores-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Titulo digitado pelo gestor nao pode virar formula no Excel. */
    private function neutralizarFormula(string|int $valor): string|int
    {
        return is_string($valor) && preg_match('/^[=+\-@\t\r]/', $valor) ? "'".$valor : $valor;
    }
}
