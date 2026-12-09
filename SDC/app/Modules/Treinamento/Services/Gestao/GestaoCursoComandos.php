<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services\Gestao;

use App\Models\User;
use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Enums\TipoEventoCronograma;
use App\Modules\Treinamento\Enums\TipoEventoCurso;
use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\CursoCronograma;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Services\HistoricoDoCursoService;
use App\Modules\Treinamento\Services\TreinamentoService;
use App\Modules\Treinamento\Services\TurmaService;
use App\Modules\Treinamento\Support\ConexaoTreinamento;
use App\Modules\Treinamento\Support\ControleDeVagas;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\QueryException;

/**
 * Lado de ESCRITA do fluxo do gestor (CQRS so aqui, nao no modulo inteiro).
 *
 * Toda operacao: valida a regra, grava e registra no historico do curso. Nao
 * reimplementa o que ja existe - cancelar passa por TreinamentoService, que e
 * quem conhece as transicoes de status.
 *
 * Sem estado: resolvido pelo container e seguro como singleton sob Octane.
 */
class GestaoCursoComandos
{
    public function __construct(
        private readonly HistoricoDoCursoService $historico,
        private readonly TreinamentoService $treinamentos,
        private readonly TurmaService $turmas,
        private readonly CronogramaRelativoService $relativo,
    ) {}

    /**
     * Vagas do curso (null = ilimitado).
     */
    public function definirVagasDoCurso(Treinamento $curso, ?int $vagas, User $autor): void
    {
        if ($vagas !== null) {
            $this->exigirVagasValidas($vagas);
        }

        $antes = $curso->numero_vagas;

        ConexaoTreinamento::transacao(function () use ($curso, $vagas) {
            $ocupadas = ControleDeVagas::contagemComTrava($curso)['ocupadas'];

            if ($vagas !== null && $vagas < $ocupadas) {
                throw new DomainException('O curso ja tem '.$ocupadas.' inscricao(oes) aprovada(s): as vagas nao podem ficar abaixo disso.');
            }

            $curso->update(['numero_vagas' => $vagas]);
        });

        $this->historico->registrar(
            (int) $curso->id,
            TipoEventoCurso::VAGAS_ALTERADAS,
            'Vagas do curso alteradas.',
            ['antes' => $antes, 'depois' => $vagas],
            (int) $autor->getKey(),
        );
    }

    /** Datas do curso. */
    public function definirPeriodoDoCurso(Treinamento $curso, string|\DateTimeInterface|null $inicio, string|\DateTimeInterface|null $fim, User $autor): void
    {
        $novoInicio = $inicio === null ? null : CarbonImmutable::parse($inicio)->startOfDay();
        $novoFim = $fim === null ? null : CarbonImmutable::parse($fim)->startOfDay();

        if ($novoInicio !== null && $novoFim !== null) {
            $this->exigirPeriodoValido($novoInicio, $novoFim);
        }

        // As datas do curso sao as da Turma 1 (gatilho): sem turma em paralelo com ela.
        $this->turmas->exigirDatasDoCursoSemParalelo($curso, $novoInicio, $novoFim);

        $antes = [
            'data_inicio' => $curso->data_inicio?->toDateString(),
            'data_fim' => $curso->data_fim?->toDateString(),
        ];

        $curso->update([
            'data_inicio' => $novoInicio,
            'data_fim' => $novoFim,
        ]);

        $this->historico->registrar(
            (int) $curso->id,
            TipoEventoCurso::PERIODO_ALTERADO,
            'Periodo do curso alterado.',
            ['antes' => $antes, 'depois' => [
                'data_inicio' => $novoInicio?->toDateString(),
                'data_fim' => $novoFim?->toDateString(),
            ]],
            (int) $autor->getKey(),
        );

        // As datas do curso sao as da Turma 1: o conteudo dela anda junto com o inicio.
        if ($antes['data_inicio'] !== $novoInicio?->toDateString()) {
            $this->relativo->sincronizarTurma($this->turmas->padraoDe($curso), $autor);
        }
    }

    /**
     * @param  array{titulo: string, inicio: string|\DateTimeInterface, fim?: string|\DateTimeInterface|null, tipo?: string|TipoEventoCronograma, descricao?: string|null, local?: string|null, turma_id?: int|null, modulo_item_id?: int|null}  $dados
     */
    public function adicionarItemDeCronograma(Treinamento $curso, array $dados, User $autor): CursoCronograma
    {
        $payload = $this->dadosDoCronograma($curso, $dados);
        // Data de item do conteudo lancada a mao na Gestao vale so nesta turma (ajustada).
        $payload['ajustada'] = $payload['modulo_item_id'] !== null;
        $item = $this->gravarItem(fn () => CursoCronograma::create($payload));
        // Sem turma informada o gatilho do banco coloca o item na turma padrao.
        $item->refresh();

        $this->historico->registrar(
            (int) $curso->id,
            TipoEventoCurso::CRONOGRAMA_ADICIONADO,
            'Item "'.$item->titulo.'" adicionado ao cronograma.',
            [
                'titulo' => $item->titulo,
                'inicio' => $item->inicio->toDateTimeString(),
                'tipo' => $item->tipo->value,
                'turma_id' => $item->turma_id,
                'modulo_item_id' => $item->modulo_item_id,
            ],
            (int) $autor->getKey(),
        );

        return $item;
    }

    /**
     * @param  array{titulo?: string, inicio?: string|\DateTimeInterface, fim?: string|\DateTimeInterface|null, tipo?: string|TipoEventoCronograma, descricao?: string|null, local?: string|null, turma_id?: int|null, modulo_item_id?: int|null}  $dados
     */
    public function atualizarItemDeCronograma(CursoCronograma $item, array $dados, User $autor): CursoCronograma
    {
        $curso = $item->treinamento;

        if ($curso === null) {
            throw new DomainException('Treinamento do item de cronograma nao encontrado.');
        }

        $base = [
            'titulo' => $item->titulo,
            'inicio' => $item->inicio,
            'fim' => $item->fim,
            'tipo' => $item->tipo,
            'descricao' => $item->descricao,
            'local' => $item->local,
            'turma_id' => $item->turma_id,
            'modulo_item_id' => $item->modulo_item_id,
        ];

        $novos = array_merge($base, array_filter($dados, fn ($valor, $chave) => $chave !== 'turma_id' || $valor !== null, ARRAY_FILTER_USE_BOTH));

        // Saiu do tipo Prova sem dizer nada sobre a prova: a data de prova some junto. A data que o
        // Conteudo lancou para outro item (aula, entrega) segue ligada a ele.
        if (! array_key_exists('modulo_item_id', $dados)
            && $base['tipo'] === TipoEventoCronograma::PROVA
            && $this->tipoDoItem($novos) !== TipoEventoCronograma::PROVA) {
            $novos['modulo_item_id'] = null;
        }

        $payload = $this->dadosDoCronograma($curso, $novos);

        // Mudar a data de uma entrada ligada ao conteudo a ajusta so nesta turma: o calculo pelo
        // dia do item deixa de toca-la (CronogramaRelativoService::seguirConteudo desfaz).
        $mudouAData = ! CarbonImmutable::parse($payload['inicio'])->equalTo($item->inicio)
            || ($payload['fim'] === null) !== ($item->fim === null)
            || ($payload['fim'] !== null && ! CarbonImmutable::parse($payload['fim'])->equalTo($item->fim));

        if ($payload['modulo_item_id'] !== null && $mudouAData) {
            $payload['ajustada'] = true;
        }

        $this->gravarItem(fn () => $item->update($payload));
        $item->refresh();

        $this->historico->registrar(
            (int) $item->treinamento_id,
            TipoEventoCurso::CRONOGRAMA_ATUALIZADO,
            'Item "'.$item->titulo.'" do cronograma atualizado.',
            [
                'titulo' => $item->titulo,
                'inicio' => $item->inicio->toDateTimeString(),
                'tipo' => $item->tipo->value,
                'turma_id' => $item->turma_id,
                'modulo_item_id' => $item->modulo_item_id,
            ],
            (int) $autor->getKey(),
        );

        return $item;
    }

    public function removerItemDeCronograma(CursoCronograma $item, User $autor): void
    {
        $treinamentoId = (int) $item->treinamento_id;
        $titulo = (string) $item->titulo;

        // Data do conteudo apagada na Gestao: fica a marca (ajustada) para o recalculo nao a
        // devolver a esta turma.
        if ($item->modulo_item_id !== null && ! $item->ajustada) {
            $item->forceFill(['ajustada' => true])->save();
        }

        $item->delete();

        $this->historico->registrar(
            $treinamentoId,
            TipoEventoCurso::CRONOGRAMA_REMOVIDO,
            'Item "'.$titulo.'" removido do cronograma.',
            ['titulo' => $titulo],
            (int) $autor->getKey(),
        );
    }

    /**
     * Cancela o curso. A transicao de status continua sendo do
     * TreinamentoService (que conhece as transicoes validas); aqui so se
     * acrescenta o registro no historico.
     */
    public function cancelarCurso(Treinamento $curso, User $autor, ?string $motivo = null): void
    {
        // transicionarStatus ja grava o CURSO_CANCELADO no historico: aqui so
        // entra a linha do motivo, quando houver, para nao duplicar o evento.
        $this->treinamentos->transicionarStatus($curso, StatusTreinamento::CANCELADO, (int) $autor->getKey());

        if ($motivo !== null && trim($motivo) !== '') {
            $this->historico->registrar(
                (int) $curso->id,
                TipoEventoCurso::CURSO_CANCELADO,
                'Motivo do cancelamento: '.trim($motivo),
                ['motivo' => trim($motivo)],
                (int) $autor->getKey(),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $dados
     * @return array<string, mixed>
     */
    private function dadosDoCronograma(Treinamento $curso, array $dados): array
    {
        $inicio = CarbonImmutable::parse($dados['inicio']);
        $fim = empty($dados['fim']) ? null : CarbonImmutable::parse($dados['fim']);

        if ($fim !== null && $fim->lessThan($inicio)) {
            throw new DomainException('O fim do item do cronograma nao pode ser antes do inicio.');
        }

        $tipo = $this->tipoDoItem($dados) ?? throw new DomainException('Tipo de item do cronograma invalido.');

        $titulo = trim((string) $dados['titulo']);

        if ($titulo === '') {
            throw new DomainException('O item do cronograma precisa de um titulo.');
        }

        return [
            'treinamento_id' => $curso->id,
            'titulo' => $titulo,
            'descricao' => $dados['descricao'] ?? null,
            'tipo' => $tipo->value,
            'inicio' => $inicio,
            'fim' => $fim,
            'local' => $dados['local'] ?? null,
            'turma_id' => $this->turmaDoItem($curso, $dados['turma_id'] ?? null),
            'modulo_item_id' => $this->itemDoConteudo($curso, $tipo, $dados['modulo_item_id'] ?? null),
        ];
    }

    /** Tipo informado (ou AULA quando nao veio); null se nao existir. */
    private function tipoDoItem(array $dados): ?TipoEventoCronograma
    {
        $tipo = $dados['tipo'] ?? TipoEventoCronograma::AULA;

        return $tipo instanceof TipoEventoCronograma ? $tipo : TipoEventoCronograma::tryFrom((string) $tipo);
    }

    /** Turma do item: precisa ser da versao. Sem turma, o gatilho do banco usa a padrao. */
    private function turmaDoItem(Treinamento $curso, mixed $turmaId): ?int
    {
        if ($turmaId === null || $turmaId === '') {
            return null;
        }

        $existe = Turma::query()
            ->whereKey((int) $turmaId)
            ->where('treinamento_id', $curso->id)
            ->exists();

        return $existe ? (int) $turmaId : throw new DomainException('Turma inválida para este curso.');
    }

    /**
     * Item do Conteudo a que a entrada se liga, sempre desta versao. No tipo Prova e a data de prova
     * (so uma prova serve); nos demais e a data que o Conteudo lancou para o item (prova nao serve).
     */
    private function itemDoConteudo(Treinamento $curso, TipoEventoCronograma $tipo, mixed $moduloItemId): ?int
    {
        if ($moduloItemId === null || $moduloItemId === '') {
            return null;
        }

        $item = ModuloItem::query()
            ->whereKey((int) $moduloItemId)
            ->whereHas('modulo', fn ($query) => $query->where('treinamento_id', $curso->id))
            ->first(['id', 'tipo']);

        if ($tipo === TipoEventoCronograma::PROVA) {
            return $item?->tipo === TipoItem::PROVA ? (int) $item->id : throw new DomainException('Escolha uma prova desta versão.');
        }

        if ($item?->tipo === TipoItem::PROVA) {
            throw new DomainException('A data de prova só vale para itens do tipo Prova.');
        }

        return $item !== null ? (int) $item->id : throw new DomainException('Escolha um item do conteúdo desta versão.');
    }

    /**
     * Grava o item dentro de um savepoint: o indice unico de data por prova
     * vira mensagem (nunca 500) e a transacao de fora segue utilizavel.
     *
     * @template T
     *
     * @param  \Closure(): T  $gravar
     * @return T
     */
    private function gravarItem(\Closure $gravar): mixed
    {
        try {
            return ConexaoTreinamento::transacao($gravar);
        } catch (QueryException $e) {
            if ($e->getCode() === '23505' && str_contains($e->getMessage(), 'curso_cronogramas_uma_data_por_prova')) {
                throw new DomainException('Esta prova já tem data marcada nesta turma.');
            }

            throw $e;
        }
    }

    private function exigirPeriodoValido(CarbonImmutable $inicio, CarbonImmutable $fim): void
    {
        if ($fim->lessThan($inicio)) {
            throw new DomainException('A data de termino nao pode ser antes da data de inicio.');
        }
    }

    private function exigirVagasValidas(int $vagas): void
    {
        if ($vagas < 1) {
            throw new DomainException('O numero de vagas precisa ser maior que zero.');
        }
    }
}
