<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor\Prova;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Prova;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\ProvaConteudoService;
use App\Modules\Treinamento\Support\Provas\LeitorDeQuestoes;
use App\Support\Documentos\TextoDoDocumento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Importar de PDF ou Word" da prova: le o arquivo e devolve as questoes montadas para a previa.
 * Nao grava nada; QuestoesEmLoteController grava o que o professor conferir.
 */
class ImportarQuestoesController extends Controller
{
    private const MAX_KB = 20480;

    public function __construct(private readonly ProvaConteudoService $conteudo) {}

    public function __invoke(Request $request, Treinamento $treinamento, Prova $prova): JsonResponse
    {
        $this->conteudo->garantirDoCurso($treinamento, $prova);

        $request->validate([
            // O .docx e um ZIP: o detector pode ve-lo so como zip; a extensao fica presa a pdf/docx.
            'arquivo' => ['required', 'file', 'extensions:pdf,docx', 'mimes:pdf,docx,zip', 'max:'.self::MAX_KB],
        ]);

        $arquivo = $request->file('arquivo');
        $texto = TextoDoDocumento::extrair((string) $arquivo->getRealPath(), $arquivo->getClientOriginalExtension());

        if ($texto === null) {
            return response()->json(['questoes' => [], 'avisos' => ['Não foi possível ler este arquivo. Envie o PDF salvo pelo Word ou o próprio .docx.']]);
        }

        if (trim($texto) === '') {
            return response()->json(['questoes' => [], 'avisos' => ['Este PDF é uma imagem escaneada, sem texto para ler.']]);
        }

        return response()->json(LeitorDeQuestoes::ler($texto));
    }
}
