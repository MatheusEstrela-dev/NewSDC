<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Treinamento\Models\CursoCronograma;
use App\Modules\Treinamento\Models\Inscricao;
use App\Modules\Treinamento\Models\ProvaTentativa;
use App\Modules\Treinamento\Models\Turma;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Leitura do calendario da turma de uma inscricao para a liberacao da sala:
 * quando as aulas comecam e quando cada prova abre. Valor de leitura, nao e
 * DTO. A regra de liberacao em si continua no TrilhaService; aqui so ficam os
 * fatos de data, carregados em consultas fixas (nunca por inscricao).
 *
 * Curso livre (Turma::temCalendario() false) nunca espera data: o calendario
 * nasce aberto e nem consulta o cronograma. Turma nao encontrada tambem.
 */
final readonly class CalendarioDaTurma
{
    /**
     * @param  array<int, CarbonImmutable>  $provasAbremEm  modulo_item_id => inicio futuro, so de prova sem tentativa
     * @param  list<int>  $provasIniciadas  modulo_item_id das provas com data futura que ja tem tentativa
     * @param  array<int, string>  $datasDosItens  modulo_item_id => rotulo da data lancada no cronograma (passada ou futura)
     */
    private function __construct(
        private bool $aulasComecaram,
        private ?CarbonImmutable $aulasComecamEm,
        private array $provasAbremEm,
        private array $provasIniciadas,
        private array $datasDosItens = [],
    ) {}

    public static function daInscricao(Inscricao $inscricao): self
    {
        return self::dasInscricoes(collect([$inscricao]))[$inscricao->id];
    }

    /**
     * @param  Collection<int, Inscricao>  $inscricoes
     * @return array<int, self> por inscricao_id
     */
    public static function dasInscricoes(Collection $inscricoes): array
    {
        if ($inscricoes->isEmpty()) {
            return [];
        }

        $agora = CarbonImmutable::now();
        $turmas = self::turmasDe($inscricoes);
        $porInscricao = $inscricoes->mapWithKeys(fn (Inscricao $i) => [$i->id => self::turmaDa($i, $turmas)]);

        $comCalendario = $porInscricao->filter(fn (?Turma $t) => $t?->temCalendario() === true);
        $datas = self::datasFuturasDeProva($comCalendario->pluck('id')->unique()->all(), $agora);
        $tentativas = self::provasComTentativa($comCalendario->keys()->all(), $datas);
        $rotulos = self::rotulosDosItens($comCalendario->pluck('id')->unique()->all());

        $calendarios = [];
        foreach ($porInscricao as $inscricaoId => $turma) {
            if ($turma === null || ! $turma->temCalendario()) {
                $calendarios[$inscricaoId] = new self(true, null, [], []);

                continue;
            }

            $daTurma = $datas[$turma->id] ?? [];
            $iniciadas = array_values(array_intersect(array_keys($daTurma), $tentativas[$inscricaoId] ?? []));
            $calendarios[$inscricaoId] = new self(
                $turma->aulasComecaram($agora),
                $turma->aulas_inicio === null ? null : CarbonImmutable::instance($turma->aulas_inicio),
                array_diff_key($daTurma, array_flip($iniciadas)),
                $iniciadas,
                $rotulos[$turma->id] ?? [],
            );
        }

        return $calendarios;
    }

    /** Formato unico de data e hora de abertura da prova (tela e mensagem do 403): 05/12 as 14:00. */
    public static function rotuloDaAbertura(CarbonInterface $abreEm): string
    {
        return Turma::dataCurta($abreEm).' às '.$abreEm->format('H:i');
    }

    public function aulasComecaram(): bool
    {
        return $this->aulasComecaram;
    }

    public function aulasComecamEm(): ?CarbonImmutable
    {
        return $this->aulasComecamEm;
    }

    /** A data so quando a prova ainda espera: inicio futuro e sem tentativa. */
    public function provaAbreEm(int $moduloItemId): ?CarbonImmutable
    {
        return $this->provasAbremEm[$moduloItemId] ?? null;
    }

    /** Data lancada pelo professor para o item na turma ("22/12" ou "22/12 a 24/12"); null sem entrada ou sem calendario. */
    public function dataDoItem(int $moduloItemId): ?string
    {
        return $this->datasDosItens[$moduloItemId] ?? null;
    }

    public function provaIniciada(int $moduloItemId): bool
    {
        return in_array($moduloItemId, $this->provasIniciadas, true);
    }

    /**
     * Turmas das inscricoes em uma consulta: as de turma_id e a padrao das
     * que vieram sem (inscricao em memoria ainda sem o preenchimento do gatilho).
     *
     * @param  Collection<int, Inscricao>  $inscricoes
     * @return Collection<int, Turma>
     */
    private static function turmasDe(Collection $inscricoes): Collection
    {
        $ids = $inscricoes->pluck('turma_id')->filter()->unique()->all();
        $semTurma = $inscricoes->whereNull('turma_id')->pluck('treinamento_id')->unique()->all();

        $turmas = Turma::query()
            ->where(function ($consulta) use ($ids, $semTurma) {
                if ($ids !== []) {
                    $consulta->whereIn('id', $ids);
                }
                if ($semTurma !== []) {
                    $consulta->orWhere(fn ($padrao) => $padrao->where('padrao', true)->whereIn('treinamento_id', $semTurma));
                }
            })
            ->get();

        return self::reaproveitarCurso($turmas, $inscricoes);
    }

    /**
     * Entrega a cada turma o curso que as inscricoes ja carregaram (mesma linha, sem
     * reler); so o que faltou vai em uma consulta.
     *
     * @param  Collection<int, Turma>  $turmas
     * @param  Collection<int, Inscricao>  $inscricoes
     * @return Collection<int, Turma>
     */
    private static function reaproveitarCurso(Collection $turmas, Collection $inscricoes): Collection
    {
        $carregados = [];
        foreach ($inscricoes as $inscricao) {
            if ($inscricao->relationLoaded('treinamento')) {
                $carregados[$inscricao->treinamento_id] = $inscricao->getRelation('treinamento');
            }
        }

        foreach ($turmas as $turma) {
            if (array_key_exists($turma->treinamento_id, $carregados)) {
                $turma->setRelation('treinamento', $carregados[$turma->treinamento_id]);
            }
        }

        return $turmas->loadMissing('treinamento');
    }

    /** @param  Collection<int, Turma>  $turmas */
    private static function turmaDa(Inscricao $inscricao, Collection $turmas): ?Turma
    {
        return $inscricao->turma_id !== null
            ? $turmas->firstWhere('id', $inscricao->turma_id)
            : $turmas->first(fn (Turma $t) => $t->padrao && $t->treinamento_id === $inscricao->treinamento_id);
    }

    /**
     * @param  list<int>  $turmaIds
     * @return array<int, array<int, CarbonImmutable>> turma_id => modulo_item_id => inicio, so os futuros
     */
    private static function datasFuturasDeProva(array $turmaIds, CarbonImmutable $agora): array
    {
        if ($turmaIds === []) {
            return [];
        }

        $datas = [];
        $linhas = CursoCronograma::datasDeProva($turmaIds)->where('inicio', '>', $agora)->get(['turma_id', 'modulo_item_id', 'inicio']);
        foreach ($linhas as $linha) {
            $datas[$linha->turma_id][$linha->modulo_item_id] = CarbonImmutable::instance($linha->inicio);
        }

        return $datas;
    }

    /**
     * Rotulo da data de todo item ligado ao cronograma das turmas (uma consulta);
     * havendo mais de uma entrada para o item na turma, vale a mais cedo.
     *
     * @param  list<int>  $turmaIds
     * @return array<int, array<int, string>> turma_id => modulo_item_id => rotulo
     */
    private static function rotulosDosItens(array $turmaIds): array
    {
        if ($turmaIds === []) {
            return [];
        }

        $rotulos = [];
        $linhas = CursoCronograma::query()
            ->whereNotNull('modulo_item_id')
            ->whereIn('turma_id', $turmaIds)
            ->orderByDesc('inicio')
            ->get(['turma_id', 'modulo_item_id', 'inicio', 'fim']);
        foreach ($linhas as $linha) {
            $rotulos[$linha->turma_id][$linha->modulo_item_id] = self::rotuloDoPeriodo($linha->inicio, $linha->fim);
        }

        return $rotulos;
    }

    /** 22/12 ou, quando termina em outro dia, 22/12 a 24/12. */
    private static function rotuloDoPeriodo(CarbonInterface $inicio, ?CarbonInterface $fim): string
    {
        $rotulo = Turma::dataCurta($inicio);

        return $fim !== null && ! $fim->isSameDay($inicio) ? $rotulo.' a '.Turma::dataCurta($fim) : $rotulo;
    }

    /**
     * Provas com data futura em que a inscricao ja tem tentativa (aberta ou
     * enviada), em uma consulta; so roda quando ha alguma data futura.
     *
     * @param  list<int>  $inscricaoIds
     * @param  array<int, array<int, CarbonImmutable>>  $datas
     * @return array<int, list<int>> inscricao_id => modulo_item_id
     */
    private static function provasComTentativa(array $inscricaoIds, array $datas): array
    {
        $itemIds = collect($datas)->flatMap(fn (array $daTurma) => array_keys($daTurma))->unique()->values()->all();
        if ($itemIds === []) {
            return [];
        }

        $resultado = [];
        $linhas = ProvaTentativa::query()
            ->join('treinamento.provas as p', 'p.id', '=', 'treinamento.prova_tentativas.prova_id')
            ->whereIn('treinamento.prova_tentativas.inscricao_id', $inscricaoIds)
            ->whereIn('p.modulo_item_id', $itemIds)
            ->get(['treinamento.prova_tentativas.inscricao_id as inscricao_id', 'p.modulo_item_id as modulo_item_id']);
        foreach ($linhas as $linha) {
            $resultado[(int) $linha->inscricao_id][] = (int) $linha->modulo_item_id;
        }

        return $resultado;
    }
}
