<?php

declare(strict_types=1);

namespace App\Modules\Pae\Services;

use App\Models\User;
use App\Modules\Pae\DTOs\PaeAnexoDTO;
use App\Modules\Pae\Enums\CategoriaAnexo;
use App\Modules\Pae\Models\PaeAnexo;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\EdicaoAnexos;
use App\Modules\Pae\Support\TimelinePae;
use App\Modules\Pae\Support\TravaProtocolo;
use App\Support\Storage\AnexoPath;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Arquivos do protocolo PAE, cada um na subpasta fixa da sua categoria. */
final class PaeAnexoService
{
    private const DISCO = 'pae';

    /**
     * O que abre dentro do navegador. Lista fechada de proposito: SVG tambem e
     * "imagem", mas roda script na sessao de quem abre. O resto sempre baixa.
     */
    private const ABREM_NO_NAVEGADOR = ['application/pdf', 'image/png', 'image/jpeg'];

    public function enviar(PaeProtocolo $protocolo, PaeAnexoDTO $dto, User $user): PaeAnexo
    {
        $this->exigirLiberado(EdicaoAnexos::bloqueioEnvio($protocolo));

        $extensao = mb_strtolower($dto->arquivo->getClientOriginalExtension());
        $nome = (string) Str::uuid() . ($extensao !== '' ? '.' . $extensao : '');
        $diretorio = $this->diretorio($protocolo) . '/' . $dto->categoria->pastaNoServidor();
        $path = null;

        try {
            $path = $dto->arquivo->storeAs($diretorio, $nome, self::DISCO);
            if ($path === false) {
                throw new RuntimeException('Não foi possível guardar o anexo no servidor.');
            }

            return DB::transaction(function () use ($protocolo, $dto, $user, $nome, $path): PaeAnexo {
                // De novo, agora travado: o envio de um mapa grande leva minutos.
                $protocolo = TravaProtocolo::tomar($protocolo, $user);
                $this->exigirLiberado(EdicaoAnexos::bloqueioEnvio($protocolo));

                $anexo = $protocolo->anexos()->create([
                    'categoria' => $dto->categoria,
                    'nome_original' => $dto->arquivo->getClientOriginalName(),
                    'nome_arquivo' => $nome,
                    'mime_type' => $dto->arquivo->getMimeType() ?: $dto->arquivo->getClientMimeType(),
                    'tamanho_bytes' => $dto->arquivo->getSize(),
                    'path' => $path,
                    'disk' => self::DISCO,
                    'descricao' => $dto->descricao,
                    'uploaded_by' => $user->id,
                ]);
                TimelinePae::registrar($protocolo, 'anexo_enviado',
                    "Anexo enviado em {$dto->categoria->rotulo()}: {$anexo->nome_original}.", $user);

                return $anexo;
            });
        } catch (Throwable $e) {
            if (is_string($path)) {
                Storage::disk(self::DISCO)->delete($path);
            }

            throw $e;
        }
    }

    public function remover(PaeProtocolo $protocolo, PaeAnexo $anexo, User $user): void
    {
        DB::transaction(function () use ($protocolo, $anexo, $user): void {
            $protocolo = TravaProtocolo::tomar($protocolo, $user);
            $this->exigirLiberado(EdicaoAnexos::bloqueioRemocao($protocolo));

            $anexo->update(['removido_por' => $user->id]);
            $anexo->delete();
            TimelinePae::registrar($protocolo, 'anexo_removido', "Anexo removido: {$anexo->nome_original}.", $user);
        });

        // Depois do commit: se a transacao falhar, o arquivo continua no lugar.
        Storage::disk($anexo->disk)->delete($anexo->path);
    }

    public function baixar(PaeAnexo $anexo): StreamedResponse
    {
        $this->exigirArquivo($anexo);

        return Storage::disk($anexo->disk)->download($anexo->path, $anexo->nome_original);
    }

    public function visualizar(PaeAnexo $anexo): StreamedResponse
    {
        $this->exigirArquivo($anexo);

        $abreNoNavegador = self::abreNoNavegador($anexo);

        return Storage::disk($anexo->disk)->response(
            $anexo->path,
            $anexo->nome_original,
            ['Content-Type' => $abreNoNavegador ? $anexo->mime_type : 'application/octet-stream'],
            $abreNoNavegador ? 'inline' : 'attachment'
        );
    }

    /**
     * @return array{anexos: list<array<string, mixed>>, historico: list<array<string, mixed>>}
     */
    public function paraTela(PaeProtocolo $protocolo): array
    {
        $todos = $protocolo->anexos()
            ->withTrashed()
            ->with(['uploader:id,name', 'removedor:id,name'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get();

        return [
            'anexos' => $this->ativos($todos->whereNull('deleted_at')),
            'historico' => $this->historico($todos),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function ativos(Collection $anexos): array
    {
        return $anexos->map(static fn (PaeAnexo $anexo): array => [
            'id' => $anexo->id,
            'nome_original' => $anexo->nome_original,
            'mime_type' => $anexo->mime_type,
            'visualizavel' => self::abreNoNavegador($anexo),
            'tamanho_formatado' => $anexo->tamanho_formatado,
            'descricao' => $anexo->descricao,
            'categoria' => $anexo->categoria?->value ?? CategoriaAnexo::Outros->value,
            'local_armazenamento' => dirname($anexo->path),
            'created_at' => $anexo->created_at?->toIso8601String(),
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function historico(Collection $anexos): array
    {
        return $anexos->map(static fn (PaeAnexo $anexo): array => [
            'id' => $anexo->id,
            'nome_original' => $anexo->nome_original,
            'tamanho_formatado' => $anexo->tamanho_formatado,
            'categoria' => $anexo->categoria?->value ?? CategoriaAnexo::Outros->value,
            'enviado_por' => $anexo->uploader?->name,
            'created_at' => $anexo->created_at?->format('d/m/Y H:i'),
            'removido' => $anexo->trashed(),
            'removido_por' => $anexo->removedor?->name,
            'deleted_at' => $anexo->deleted_at?->format('d/m/Y H:i'),
        ])->values()->all();
    }

    private static function abreNoNavegador(PaeAnexo $anexo): bool
    {
        return in_array($anexo->mime_type, self::ABREM_NO_NAVEGADOR, true);
    }

    private function diretorio(PaeProtocolo $protocolo): string
    {
        return AnexoPath::protocolo($protocolo->num_protocolo ?: 'protocolo-' . $protocolo->id);
    }

    private function exigirArquivo(PaeAnexo $anexo): void
    {
        abort_unless(
            Storage::disk($anexo->disk)->exists($anexo->path),
            404,
            'O arquivo deste anexo não está mais no servidor.',
        );
    }

    private function exigirLiberado(?string $bloqueio): void
    {
        if ($bloqueio !== null) {
            throw ValidationException::withMessages(['arquivo' => $bloqueio]);
        }
    }
}
