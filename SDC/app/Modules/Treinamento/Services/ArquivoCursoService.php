<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services;

use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Arquivos do EAD (PDFs dos itens e entregas de projeto) no disco privado
 * `treinamentos`. O binario so sai por stream, em endpoint ja autorizado.
 */
class ArquivoCursoService
{
    public const DISK = 'treinamentos';

    /**
     * @return array{arquivo_path: string, arquivo_nome: string, arquivo_mime: string|null, arquivo_tamanho: int}
     */
    public function guardar(UploadedFile $arquivo, string $diretorio): array
    {
        $extensao = $arquivo->guessExtension() ?: ($arquivo->getClientOriginalExtension() ?: 'bin');
        $path = Storage::disk(self::DISK)->putFileAs($diretorio, $arquivo, Str::uuid()->toString().'.'.$extensao);

        if ($path === false) {
            throw new \RuntimeException('Nao foi possivel gravar o arquivo.');
        }

        return [
            'arquivo_path' => $path,
            'arquivo_nome' => $arquivo->getClientOriginalName(),
            'arquivo_mime' => $arquivo->getMimeType(),
            'arquivo_tamanho' => (int) $arquivo->getSize(),
        ];
    }

    public function apagar(?string $path): void
    {
        if ($path !== null && $path !== '' && ! $this->emUso($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /**
     * Uma nova versao do curso reaproveita o arquivo (PDF, capa) sem copia fisica:
     * enquanto algum item (inclusive excluido logicamente) ou capa o referencia, ele fica.
     */
    private function emUso(string $path): bool
    {
        return ModuloItem::withTrashed()->where('arquivo_path', $path)->exists()
            || Treinamento::withTrashed()->where('capa_path', $path)->exists();
    }

    /**
     * So PDF pode abrir inline; qualquer outro tipo (entregas de aluno podem
     * ser HTML/SVG) sai sempre como anexo, e o nosniff impede o navegador de
     * reinterpretar o conteudo. O mime e o gravado no upload ou, sem ele, o
     * detectado no disco.
     */
    public function responder(string $path, string $nome, bool $download, ?string $mime = null): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);
        abort_unless($disk->exists($path), 404);

        $inline = ! $download && ($mime ?? $disk->mimeType($path)) === 'application/pdf';

        return $disk->response($path, $nome, ['X-Content-Type-Options' => 'nosniff'], $inline ? 'inline' : 'attachment');
    }

    /**
     * Arquivo de um item para quem cursa (servidor e cidadao). O PDF de leitura nunca
     * sai como download e nao abre direto numa aba, onde o leitor do navegador
     * ofereceria baixar: a sala busca o arquivo por requisicao interna do pdf.js
     * (Sec-Fetch-Dest: empty). Sem o cabecalho (navegador antigo) o arquivo segue
     * exibido. O anexo do projeto continua baixavel.
     */
    public function responderAoAluno(Request $request, ModuloItem $item): StreamedResponse
    {
        abort_unless($item->temArquivo(), 404);

        $soNaSala = $item->soExibidoNaSala();
        $destino = $request->headers->get('Sec-Fetch-Dest');
        abort_if($soNaSala && $destino !== null && $destino !== 'empty', 403);

        return $this->responder($item->arquivo_path, $item->arquivo_nome ?? 'arquivo', $request->boolean('download') && ! $soNaSala);
    }
}
