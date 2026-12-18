<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support;

use App\Modules\Pae\Models\PaeNotificacao;
use App\Modules\Pae\Models\PaeProtocolo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Processo de analise do PAE: a versao que passou pela triagem e as que cada
 * devolutiva abriu depois dela (dd.mm.aaaa-NNNN-001, -002...). O ciclo seguinte
 * recomeca o checklist numa versao nova (PaeProtocoloService::abrirNovoCiclo) e a
 * anterior fica arquivada como historico.
 *
 * O que a CEDEC conta e do processo inteiro, nunca de uma versao: os ciclos de
 * notificacao, o limite da renovacao automatica, as pausas do prazo de analise e a
 * admissao. A versao relacionada a mao passa pela triagem e comeca outro processo,
 * mesmo com o mesmo prefixo de numero (PaeProtocolo::scopeContinuacoes).
 *
 * Sem estado: cada chamada consulta o banco, seguro no Octane.
 */
final class ProcessoPae
{
    /** Teto de versoes percorridas: dado corrompido nao vira laco infinito. */
    private const MAX_VERSOES = 999;

    /** @return Collection<int, PaeProtocolo>  Da que passou pela triagem a mais nova. */
    public static function versoes(PaeProtocolo $protocolo): Collection
    {
        return collect([...self::anteriores($protocolo), $protocolo, ...self::seguintes($protocolo)]);
    }

    /** @return list<int> */
    public static function ids(PaeProtocolo $protocolo): array
    {
        return self::versoes($protocolo)->map(static fn (PaeProtocolo $versao): int => (int) $versao->getKey())->all();
    }

    /** Versao que passou pela triagem: e a admissao dela que vale para o processo. */
    public static function raiz(PaeProtocolo $protocolo): PaeProtocolo
    {
        return self::anteriores($protocolo)[0] ?? $protocolo;
    }

    /**
     * Processo anterior a triagem: a versao aberta pela devolutiva nasce sem a marca
     * (ver PaeProtocolo::scopeContinuacoes), mas segue com o atalho do legado.
     */
    public static function legado(PaeProtocolo $protocolo): bool
    {
        return (bool) self::raiz($protocolo)->admissibilidade_legada_sem_triagem;
    }

    /** Versao em que o processo segue: a mais nova. */
    public static function vigente(PaeProtocolo $protocolo): PaeProtocolo
    {
        $seguintes = self::seguintes($protocolo);

        return $seguintes === [] ? $protocolo : $seguintes[array_key_last($seguintes)];
    }

    /** Versao de que esta continua o processo; null na que passou pela triagem. */
    public static function anterior(PaeProtocolo $protocolo): ?PaeProtocolo
    {
        // Com as excluidas: a admissao e as notificacoes delas seguem valendo para o processo.
        return self::continua($protocolo) ? PaeProtocolo::withTrashed()->find($protocolo->protocolo_origem_id) : null;
    }

    /** Versao que a devolutiva abriu a partir desta; null enquanto o processo segue nela. */
    public static function seguinte(PaeProtocolo $protocolo): ?PaeProtocolo
    {
        return PaeProtocolo::query()
            ->continuacoes()
            ->where('protocolo_origem_id', $protocolo->getKey())
            ->orderBy('id')
            ->first();
    }

    /** Notificacoes do processo, na ordem dos ciclos: a posicao e o numero do ciclo. */
    public static function notificacoes(PaeProtocolo $protocolo): Builder
    {
        $ids = self::ids($protocolo);

        return PaeNotificacao::query()
            ->whereHas('analise', static fn (Builder $analise) => $analise->whereIn('pae_protocolo_id', $ids))
            ->orderBy('dt_notificacao')
            ->orderBy('id');
    }

    /** Por que a versao que ja deu lugar a seguinte fica so para consulta; null quando o processo segue nela. */
    public static function avisoDeHistorico(PaeProtocolo $protocolo): ?string
    {
        // A versao que deu lugar a seguinte e arquivada na mesma transacao e nao se desarquiva.
        if (! $protocolo->arquivado || self::seguinte($protocolo) === null) {
            return null;
        }

        return 'Versão anterior do processo, guardada como histórico: fica só para consulta. '
            .'O processo segue na versão '.self::vigente($protocolo)->num_protocolo.'.';
    }

    /** @return list<PaeProtocolo>  Da que passou pela triagem a imediatamente anterior. */
    private static function anteriores(PaeProtocolo $protocolo): array
    {
        $cadeia = [];
        $vistas = [$protocolo->getKey() => true];
        $atual = $protocolo;
        while (count($cadeia) < self::MAX_VERSOES && ($origem = self::anterior($atual)) !== null && ! isset($vistas[$origem->getKey()])) {
            $vistas[$origem->getKey()] = true;
            array_unshift($cadeia, $origem);
            $atual = $origem;
        }

        return $cadeia;
    }

    /** @return list<PaeProtocolo>  Da imediatamente seguinte a mais nova. */
    private static function seguintes(PaeProtocolo $protocolo): array
    {
        $cadeia = [];
        $vistas = [$protocolo->getKey() => true];
        $atual = $protocolo;
        while (count($cadeia) < self::MAX_VERSOES && ($proxima = self::seguinte($atual)) !== null && ! isset($vistas[$proxima->getKey()])) {
            $vistas[$proxima->getKey()] = true;
            $cadeia[] = $proxima;
            $atual = $proxima;
        }

        return $cadeia;
    }

    private static function continua(PaeProtocolo $protocolo): bool
    {
        return $protocolo->protocolo_origem_id !== null
            && PaeProtocolo::withTrashed()->whereKey($protocolo->getKey())->continuacoes()->exists();
    }
}
