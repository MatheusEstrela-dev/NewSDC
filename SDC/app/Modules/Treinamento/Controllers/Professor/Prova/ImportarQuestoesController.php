<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor\Prova;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Models\Prova;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\ProvaConteudoService;
use App\Modules\Treinamento\Support\Provas\LeitorDeQuestoes;
use App\Modules\Treinamento\Support\TravaDoConteudo;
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

    /** Uma prova tem algumas dezenas de KB de texto; acima disso e apostila ou livro (e pesa no worker). */
    private const MAX_TEXTO_BYTES = 2 * 1024 * 1024;

    public function __construct(private readonly ProvaConteudoService $conteudo) {}

    public function __invoke(Request $request, Treinamento $treinamento, Prova $prova): JsonResponse
    {
        $this->conteudo->garantirDoCurso($treinamento, $prova);
        // Nao grava, mas so serve para importar: recusa ja na leitura, antes da previa.
        TravaDoConteudo::garantirEditavel($treinamento);

        $request->validate([
            // O .docx e um ZIP: o detector pode ve-lo so como zip; a extensao fica presa a pdf/docx.
            'arquivo' => ['required', 'file', 'extensions:pdf,docx', 'mimes:pdf,docx,zip', 'max:'.self::MAX_KB],
        ]);

        $arquivo = $request->file('arquivo');
        $texto = TextoDoDocumento::extrair((string) $arquivo->getRealPath(), $arquivo->getClientOriginalExtension());

        return match (true) {
            $texto === null => $this->semQuestoes('Não foi possível ler este arquivo. Envie o PDF salvo pelo Word ou o próprio .docx.'),
            trim($texto) === '' => $this->semQuestoes('Este PDF é uma imagem escaneada, sem texto para ler.'),
            strlen($texto) > self::MAX_TEXTO_BYTES => $this->semQuestoes('O arquivo tem texto demais para uma prova (mais de 2 MB de texto). Envie só as questões e o gabarito.'),
            default => response()->json(LeitorDeQuestoes::ler($texto)),
        };
    }

    private function semQuestoes(string $aviso): JsonResponse
    {
        return response()->json(['questoes' => [], 'avisos' => [$aviso]]);
    }
}
