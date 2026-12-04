<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Services;

use App\Modules\Notificacoes\Enums\AcaoTrilha;
use App\Modules\Notificacoes\Services\RegistroDeAcao;
use App\Modules\Treinamento\Enums\TipoEventoCurso;
use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Exceptions\PublicacaoBloqueada;
use App\Modules\Treinamento\Jobs\ReavaliarConclusoesDoCursoJob;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\Versoes\AvisoDeNovaVersao;
use App\Modules\Treinamento\Support\ConexaoTreinamento;
use App\Modules\Treinamento\Support\Ordenacao;
use App\Modules\Treinamento\Support\TravaDoConteudo;
use App\Support\Html\TextoRico;
use Illuminate\Http\UploadedFile;

/**
 * Montagem do conteudo do curso EAD (pastas e itens) pelo professor. Toda mudanca
 * passa pela TravaDoConteudo: versao publicada ou substituida nao muda mais.
 */
class ConteudoCursoService
{
    public function __construct(
        private readonly ArquivoCursoService $arquivos,
        private readonly TreinamentoService $treinamentos,
        private readonly ProvaConteudoService $provas,
        private readonly VerificacaoPublicacaoService $verificacao,
        private readonly HistoricoDoCursoService $historico,
        private readonly AvisoDeNovaVersao $aviso,
    ) {}

    /**
     * A carga da pasta nasce zerada: ela e a soma do tempo dos itens (sincronizarCarga).
     *
     * @param  array{titulo: string, descricao?: ?string}  $dados
     */
    public function criarPasta(Treinamento $treinamento, array $dados): Modulo
    {
        TravaDoConteudo::garantirEditavel($treinamento);

        return ConexaoTreinamento::transacao(function () use ($treinamento, $dados) {
            $ultima = Modulo::query()->porTreinamento($treinamento->id)->max('ordem');

            return Modulo::query()->create([
                'treinamento_id' => $treinamento->id,
                'titulo' => $dados['titulo'],
                'descricao' => $dados['descricao'] ?? null,
                'carga_horaria' => 0,
                'ordem' => ((int) $ultima) + 1,
            ]);
        });
    }

    /**
     * @param  array{titulo: string, descricao?: ?string}  $dados
     */
    public function atualizarPasta(Modulo $modulo, array $dados): Modulo
    {
        TravaDoConteudo::garantirEditavel($modulo->treinamento);

        $modulo->update([
            'titulo' => $dados['titulo'],
            'descricao' => $dados['descricao'] ?? null,
        ]);

        return $modulo;
    }

    public function excluirPasta(Modulo $modulo): void
    {
        TravaDoConteudo::garantirEditavel($modulo->treinamento);

        ConexaoTreinamento::transacao(function () use ($modulo) {
            $modulo->itens()->delete();
            $modulo->delete();
            $this->reavaliarConclusoes($modulo->treinamento_id);
        });
    }

    /**
     * @param  list<int>  $ids
     */
    public function reordenarPastas(Treinamento $treinamento, array $ids): void
    {
        TravaDoConteudo::garantirEditavel($treinamento);

        $ativos = Modulo::query()->porTreinamento($treinamento->id)->pluck('id')->all();
        Ordenacao::aplicar(Modulo::class, $ativos, $ids);
    }

    /**
     * @param  array<string, mixed>  $dados  tipo, titulo, descricao?, obrigatorio, carga_horaria_minutos?, total_paginas?, exige_tempo_leitura?, nota_minima?, max_tentativas?
     */
    public function criarItem(Modulo $modulo, array $dados, ?UploadedFile $arquivo): ModuloItem
    {
        TravaDoConteudo::garantirEditavel($modulo->treinamento);

        $tipo = TipoItem::from($dados['tipo']);

        if ($tipo->exigeArquivo() && $arquivo === null) {
            throw new \DomainException('O item PDF exige um arquivo.');
        }
        $this->exigirPaginas($tipo, $dados);

        return ConexaoTreinamento::transacao(function () use ($modulo, $tipo, $dados, $arquivo) {
            $ultimo = ModuloItem::query()->where('modulo_id', $modulo->id)->max('ordem');

            $item = ModuloItem::query()->create([
                'modulo_id' => $modulo->id,
                'tipo' => $tipo,
                'titulo' => $dados['titulo'],
                'descricao' => TextoRico::limpar($dados['descricao'] ?? null) ?: null,
                'obrigatorio' => $tipo === TipoItem::PROVA || (bool) ($dados['obrigatorio'] ?? true),
                'total_paginas' => $tipo === TipoItem::PDF ? (int) $dados['total_paginas'] : null,
                'exige_tempo_leitura' => $this->exigeTempoLeitura($tipo, $dados, true),
                'carga_horaria_minutos' => $this->minutos($dados, null),
                'ordem' => ((int) $ultimo) + 1,
            ]);

            $this->sincronizarCarga($modulo->id);

            if ($tipo === TipoItem::PROVA) {
                $this->provas->criarParaItem($item, $dados);
            }

            if ($arquivo !== null) {
                $item->update($this->arquivos->guardar($arquivo, $this->diretorio($modulo, $item)));
            }

            return $item;
        });
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    public function atualizarItem(ModuloItem $item, array $dados, ?UploadedFile $arquivo): ModuloItem
    {
        TravaDoConteudo::garantirEditavel($item->modulo->treinamento);

        $dados['total_paginas'] ??= $item->total_paginas;
        $this->exigirPaginas($item->tipo, $dados);

        $anterior = $item->arquivo_path;
        $novo = $arquivo !== null
            ? $this->arquivos->guardar($arquivo, $this->diretorio($item->modulo, $item))
            : [];

        $item->update($novo + [
            'titulo' => $dados['titulo'],
            'descricao' => TextoRico::limpar($dados['descricao'] ?? null) ?: null,
            'obrigatorio' => $item->tipo === TipoItem::PROVA || (bool) ($dados['obrigatorio'] ?? $item->obrigatorio),
            'total_paginas' => $item->tipo === TipoItem::PDF ? (int) $dados['total_paginas'] : null,
            'exige_tempo_leitura' => $this->exigeTempoLeitura($item->tipo, $dados, $item->exige_tempo_leitura ?? true),
            'carga_horaria_minutos' => $this->minutos($dados, $item->carga_horaria_minutos),
        ]);

        // Lido antes de marcarAlterado(), cujo update sobrescreve o wasChanged().
        $deixouDeSerObrigatorio = $item->wasChanged('obrigatorio') && ! $item->obrigatorio;
        // O tempo nao muda o que o aluno ja cursou: fora do "alterado" (que barra o aproveitamento).
        $mudouConteudo = $arquivo !== null || $item->wasChanged(['obrigatorio', 'total_paginas']);

        if ($item->wasChanged('carga_horaria_minutos')) {
            $this->sincronizarCarga($item->modulo_id);
        }

        if ($item->tipo === TipoItem::PROVA && $item->prova !== null) {
            // A trava ja foi conferida acima: a prova reaproveita o item e a pasta carregados.
            $this->provas->configurar($item->prova->setRelation('item', $item), $dados);
        }

        if ($mudouConteudo) {
            $item->marcarAlterado();
        }

        if ($arquivo !== null) {
            $this->arquivos->apagar($anterior);
        }

        if ($deixouDeSerObrigatorio) {
            $this->reavaliarConclusoes($item->modulo->treinamento_id);
        }

        return $item;
    }

    public function excluirItem(ModuloItem $item): void
    {
        TravaDoConteudo::garantirEditavel($item->modulo->treinamento);

        $item->delete();
        $this->sincronizarCarga($item->modulo_id);
        $this->reavaliarConclusoes(Modulo::withTrashed()->whereKey($item->modulo_id)->value('treinamento_id'));
    }

    /**
     * @param  list<int>  $ids
     */
    public function reordenarItens(Modulo $modulo, array $ids): void
    {
        TravaDoConteudo::garantirEditavel($modulo->treinamento);

        $ativos = ModuloItem::query()->where('modulo_id', $modulo->id)->pluck('id')->all();
        Ordenacao::aplicar(ModuloItem::class, $ativos, $ids);
    }

    /**
     * 404 se a pasta ou o item nao pertence ao curso da URL.
     */
    public function garantirDoCurso(Treinamento $treinamento, Modulo|ModuloItem $alvo): void
    {
        $treinamentoId = $alvo instanceof Modulo
            ? $alvo->treinamento_id
            : Modulo::withTrashed()->whereKey($alvo->modulo_id)->value('treinamento_id');

        abort_unless((int) $treinamentoId === (int) $treinamento->id, 404);
    }

    public function publicar(Treinamento $treinamento, ?string $versaoNotas = null): void
    {
        $temItem = ModuloItem::query()
            ->whereIn('modulo_id', Modulo::query()->porTreinamento($treinamento->id)->select('id'))
            ->exists();

        if (! $temItem) {
            throw new PublicacaoBloqueada('Adicione ao menos um item ao curso antes de publicar.', ['Adicione ao menos um item ao curso antes de publicar.']);
        }

        $problemas = $this->verificacao->problemas($treinamento);
        if ($problemas !== []) {
            throw new PublicacaoBloqueada('O curso nao pode ser publicado. '.implode(' ', $problemas), $problemas);
        }

        $novaVersao = ConexaoTreinamento::transacao(function () use ($treinamento, $versaoNotas): bool {
            // So a primeira publicacao de uma versao > 1 grava notas, historico e avisa.
            // Decidido sob trava: duas requisicoes simultaneas nao publicam duas vezes.
            $treinamento->newQuery()->lockForUpdate()->findOrFail($treinamento->id);
            $treinamento->refresh();
            $novaVersao = $treinamento->versao > 1 && $treinamento->publicado_em === null;

            $this->treinamentos->publicar($treinamento);

            if ($novaVersao) {
                $treinamento->update(['versao_notas' => $versaoNotas]);
                $this->historico->registrar(
                    $treinamento->id,
                    TipoEventoCurso::VERSAO_PUBLICADA,
                    "Versao {$treinamento->rotuloDeVersao()} publicada.",
                    ['versao' => $treinamento->versao, 'versao_notas' => $versaoNotas],
                );
            }

            return $novaVersao;
        });

        if ($novaVersao) {
            try {
                $this->aviso->avisar($treinamento);
            } catch (\Throwable $e) {
                // O curso ja esta publicado: falha de fila nao pode virar 500.
                report($e);
            }
        }

        app(RegistroDeAcao::class)->registrarNoProtocolo(
            Treinamento::class,
            $treinamento->id,
            AcaoTrilha::Relacionado,
            'curso publicado',
        );
    }

    /**
     * A trilha pode ter ficado completa sem nenhuma transicao de item: os alunos
     * que faltavam so por isso concluem agora (job idempotente, depois do commit).
     */
    private function reavaliarConclusoes(int $treinamentoId): void
    {
        ReavaliarConclusoesDoCursoJob::dispatch($treinamentoId)->afterCommit();
    }

    /**
     * Carga da pasta = soma do tempo dos itens, em horas inteiras arredondadas para cima
     * (a coluna e em horas e as telas do curso e do aluno a mostram assim). Uma pasta
     * antiga so muda ao mexer num item dela, o que so acontece em versao editavel.
     */
    private function sincronizarCarga(int $moduloId): void
    {
        $minutos = (int) ModuloItem::query()->where('modulo_id', $moduloId)->sum('carga_horaria_minutos');

        Modulo::query()->whereKey($moduloId)->update(['carga_horaria' => intdiv($minutos + 59, 60)]);
    }

    /**
     * Tempo do item em minutos; ausente no envio, vale o atual (edicao) ou nenhum (criacao).
     *
     * @param  array<string, mixed>  $dados
     */
    private function minutos(array $dados, ?int $atual): ?int
    {
        $minutos = $dados['carga_horaria_minutos'] ?? null;

        return $minutos !== null && $minutos !== '' ? (int) $minutos : $atual;
    }

    private function diretorio(Modulo $modulo, ModuloItem $item): string
    {
        return "cursos/{$modulo->treinamento_id}/itens/{$item->id}";
    }

    /**
     * Trava de leitura minima por pagina (RN15): so o PDF escolhe; nos demais
     * tipos a coluna fica no padrao (true), sem efeito. Ausente no envio,
     * vale o atual (edicao) ou true (criacao). Mudar a trava nao altera o
     * conteudo: nao marca a copia como alterada.
     *
     * @param  array<string, mixed>  $dados
     */
    private function exigeTempoLeitura(TipoItem $tipo, array $dados, bool $atual): bool
    {
        if ($tipo !== TipoItem::PDF) {
            return $atual;
        }

        return (bool) ($dados['exige_tempo_leitura'] ?? $atual);
    }

    /**
     * @param  array<string, mixed>  $dados
     */
    private function exigirPaginas(TipoItem $tipo, array $dados): void
    {
        if ($tipo === TipoItem::PDF && (int) ($dados['total_paginas'] ?? 0) < 1) {
            throw new \DomainException('Informe o total de paginas do PDF.');
        }
    }
}
