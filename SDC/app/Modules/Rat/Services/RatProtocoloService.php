<?php

declare(strict_types=1);

namespace App\Modules\Rat\Services;

use App\Modules\Rat\Models\RatOcorrencia;
use App\Modules\Rat\Support\RastroDoRat;
use Illuminate\Support\Facades\DB;

/**
 * Unico lugar que numera RAT (numero_bos, UNIQUE no banco). O numero nunca vem
 * do cliente: quem chama grava o RAT na MESMA transacao (o pg_advisory_xact_lock
 * so serializa se vivo ate o commit do INSERT).
 */
class RatProtocoloService
{
    public function generate(): string
    {
        return DB::transaction(function () {
            $esperaMs = $this->travarNumeracao();

            $year = now()->year;
            $seq  = $this->getLatestSequence($year) + 1;

            // Formato: YYYY-SEQUENCE-SUFFIX
            // SEQUENCE: número sequencial único (incrementa a cada novo RAT raiz)
            // SUFFIX: 001 para o RAT raiz (000 nos primeiros de 2026), seguinte para os relacionados
            $numero = sprintf('%d-%09d-001', $year, $seq);

            RastroDoRat::registrar('protocolo.gerado', [
                'numero'          => $numero,
                'espera_trava_ms' => $esperaMs,
            ]);

            return $numero;
        });
    }

    /**
     * Proximo numero relacionado ao RAT de origem: mesmo ano e sequencial, sufixo
     * seguinte ao maior ja usado. Conta os excluidos: o RAT apagado continua dono
     * do numero (o UNIQUE vale para a linha com deleted_at), e repetir o sufixo
     * dele estourava o UNIQUE.
     */
    public function generateRelacionado(string $numeroOrigem): string
    {
        abort_unless(
            (bool) preg_match('/^(\d{4})-(\d+)-\d{3}$/', $numeroOrigem, $m),
            422,
            'O RAT de origem não tem protocolo válido para gerar um relacionado.'
        );

        [, $year, $sequence] = $m;

        return DB::transaction(function () use ($year, $sequence, $numeroOrigem) {
            $esperaMs = $this->travarNumeracao();

            $sufixo = (int) RatOcorrencia::withTrashed()
                ->where('numero_bos', 'like', "{$year}-{$sequence}-%")
                ->selectRaw("MAX(CAST(SPLIT_PART(numero_bos, '-', 3) AS INTEGER)) AS sufixo")
                ->value('sufixo');

            $numero = sprintf('%s-%s-%03d', $year, $sequence, $sufixo + 1);

            RastroDoRat::registrar('protocolo.relacionado', [
                'numero'          => $numero,
                'origem'          => $numeroOrigem,
                'espera_trava_ms' => $esperaMs,
            ]);

            return $numero;
        });
    }

    /**
     * Uma fila so para toda numeracao de RAT (raiz e relacionado).
     *
     * @return float milissegundos esperando a vez (vai para o rastro do RAT)
     */
    private function travarNumeracao(): float
    {
        if (DB::getDriverName() !== 'pgsql') {
            return 0.0;
        }

        // lock_timeout padrao do banco (3s) estoura em rajada de cadastros: quem espera
        // a vez na fila nao pode falhar. SET LOCAL morre com a transacao (seguro no pool).
        DB::statement("SET LOCAL lock_timeout = '20s'");

        $inicio = hrtime(true);
        DB::statement("SELECT pg_advisory_xact_lock(hashtext('rat_protocolo_seq'))");

        return round((hrtime(true) - $inicio) / 1e6, 1);
    }

    private function getLatestSequence(int $year): int
    {
        $seq = 0;

        // Ordena pela parte numérica do sequencial (segundo segmento) para não
        // ser afetado pelo sufixo (terceiro segmento).
        $latestOld = RatOcorrencia::withTrashed()
            ->where('numero_bos', 'like', "{$year}-%-%")
            ->where('numero_bos', 'not like', 'RAT-%')
            ->lockForUpdate()
            ->orderByRaw("CAST(SPLIT_PART(numero_bos, '-', 2) AS BIGINT) DESC")
            ->value('numero_bos');

        if ($latestOld && preg_match('/^\d{4}-(\d+)-\d{3}$/', $latestOld, $m)) {
            $seq = max($seq, (int) $m[1]);
        }

        return $seq;
    }
}
