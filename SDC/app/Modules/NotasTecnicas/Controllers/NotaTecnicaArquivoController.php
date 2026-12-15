<?php

declare(strict_types=1);

namespace App\Modules\NotasTecnicas\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\NotasTecnicas\Models\NotaTecnicaVersao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entrega o PDF de uma versao. Inline por padrao, para o leitor nativo do
 * navegador abrir dentro do iframe do workspace; `?download=1` vira anexo.
 *
 * O disk e privado: o binario so sai por aqui, atras do auth e da policy da
 * nota, qualquer que seja o backend (Azure Blob, bind mount ou local).
 */
final class NotaTecnicaArquivoController extends Controller
{
    public function show(Request $request, NotaTecnicaVersao $versao): Response
    {
        $this->authorize('view', $versao->nota);

        $disk = Storage::disk(NotaTecnicaVersao::DISK);
        if (! $disk->exists($versao->arquivo_path)) {
            // Registro sem binario no disk. Resposta simples de proposito: com
            // abort(404) o handler renderiza a pagina 404 do app (menu, layout)
            // e ela aparece inteira dentro do iframe do leitor.
            Log::warning('Notas Tecnicas: PDF da versao ausente no disk', [
                'versao_id' => $versao->id,
                'nota_id' => $versao->nota_tecnica_id,
                'arquivo_path' => $versao->arquivo_path,
                'disk' => NotaTecnicaVersao::DISK,
            ]);

            return response('Arquivo PDF nao encontrado no servidor.', 404, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }

        return $disk->response(
            $versao->arquivo_path,
            $versao->arquivo_nome,
            ['Content-Type' => 'application/pdf'],
            $request->boolean('download') ? 'attachment' : 'inline',
        );
    }
}
