<?php

declare(strict_types=1);

namespace App\Modules\Rat\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Rastro do RAT, do clique em "Novo RAT" ate os rascunhos (storage/logs/rat-*.log).
 *
 * O botao "Novo RAT" (POST rat/iniciar) cria o rastro (ULID) junto com o RAT
 * e o numero; a tela de criacao o recebe e o devolve no header X-Rat-Rastro
 * em cada salvamento. Um grep pelo rastro mostra a sequencia daquele
 * formulario (protocolo.gerado -> iniciado -> tela.aberta -> rascunho.salvo),
 * com replica, pid do worker, hora em microssegundos e a espera na trava da
 * numeracao. Para conferir concorrencia, ordene pelo campo "em" e compare
 * replica/pid de quem gerou numeros vizinhos.
 *
 * Sem dados pessoais: so ids, numero do protocolo, abas e tempos.
 */
final class RastroDoRat
{
    public const HEADER = 'X-Rat-Rastro';

    /** Chave do rastro no flash da sessao, do POST rat/iniciar para a tela. */
    public const SESSAO = 'rat_rastro';

    private const ATRIBUTO = 'rat.rastro';

    public static function novo(): string
    {
        return (string) Str::ulid();
    }

    /**
     * Fixa o rastro do request atual (vale para os logs feitos mais fundo, como
     * o protocolo.gerado do RatProtocoloService). Atributo do request, e nao
     * estado estatico: sob Octane o worker atende outros requests depois.
     */
    public static function usar(string $rastro): void
    {
        if (app()->bound('request') && Str::isUlid($rastro)) {
            request()->attributes->set(self::ATRIBUTO, $rastro);
        }
    }

    /** Rastro do request: o fixado por usar() ou o mandado pela tela; so ULID. */
    public static function atual(): ?string
    {
        if (! app()->bound('request')) {
            return null;
        }

        $fixado = request()->attributes->get(self::ATRIBUTO);
        if (is_string($fixado)) {
            return $fixado;
        }

        // Nada vindo do cliente entra cru no log.
        $valor = (string) request()->header(self::HEADER, '');

        return Str::isUlid($valor) ? $valor : null;
    }

    /** Valida um rastro de origem externa (flash, header): ULID ou null. */
    public static function valido(mixed $valor): ?string
    {
        return is_string($valor) && Str::isUlid($valor) ? $valor : null;
    }

    public static function registrar(string $etapa, array $contexto = []): void
    {
        try {
            Log::channel('rat')->info('rat.'.$etapa, array_merge([
                'rastro'  => $contexto['rastro'] ?? self::atual(),
                'em'      => now()->format('H:i:s.u'),
                'user_id' => Auth::id(),
                'replica' => gethostname() ?: null,
                'pid'     => getmypid() ?: null,
            ], $contexto));
        } catch (\Throwable) {
            // Log de rastro nunca derruba o fluxo do RAT.
        }
    }
}
