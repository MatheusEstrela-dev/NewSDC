<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Treinamento\Models\CursoCronograma;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Resources\TurmaResource;
use Carbon\CarbonInterface;

/**
 * Grade do curso vista pelo aluno ANTES de se inscrever: pastas e itens na ordem
 * do gestor, e as datas do cronograma de cada turma aberta. Nunca leva arquivo,
 * link de video nem conteudo de prova. Tres consultas fixas (pastas+itens, turmas,
 * cronograma), sem N+1. Estatico e sem estado, seguro sob Octane.
 */
final class GradeDoCurso
{
    /** @return array<string, mixed> */
    public static function de(Treinamento $curso): array
    {
        $livre = ClassificacaoDeOferta::ehLivre($curso->tipo, $curso->modalidade, (bool) $curso->com_tutoria);
        $turmas = $livre ? collect() : $curso->turmasParaInscricao();
        $datas = $turmas->isEmpty() ? [] : self::datasPorTurma($curso, $turmas->all());

        return [
            'curso' => [
                'id' => $curso->id,
                'titulo' => $curso->titulo,
                'carga_horaria' => $curso->carga_horaria,
                'modalidade_label' => $curso->modalidade->getLabel(),
                'descricao' => $curso->descricao,
            ],
            'tem_calendario' => ! $livre,
            'modulos' => self::modulos($curso),
            'turmas' => collect(TurmaResource::opcoes($turmas))
                ->map(fn (array $turma) => $turma + ['datas' => $datas[$turma['id']] ?? []])
                ->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function modulos(Treinamento $curso): array
    {
        $colunas = ['id', 'modulo_id', 'tipo', 'titulo', 'ordem', 'obrigatorio'];

        return Modulo::query()
            ->porTreinamento($curso->getKey())
            ->ordenados()
            ->with(['itens' => fn ($itens) => $itens->select($colunas)])
            ->get(['id', 'titulo', 'ordem', 'carga_horaria'])
            ->map(fn (Modulo $modulo) => [
                'id' => $modulo->id,
                'titulo' => $modulo->titulo,
                'carga_horaria' => $modulo->carga_horaria,
                'itens' => $modulo->itens->map(fn (ModuloItem $item) => [
                    'id' => $item->id,
                    'titulo' => $item->titulo,
                    'tipo' => $item->tipo->value,
                    'tipo_label' => $item->tipo->getLabel(),
                    'obrigatorio' => (bool) $item->obrigatorio,
                ])->all(),
            ])->all();
    }

    /**
     * Uma consulta para todas as turmas; entrada antiga sem turma vale para a padrao.
     *
     * @param  list<Turma>  $turmas
     * @return array<int, list<array{item_id: int, rotulo: string, inicio: string, fim: string}>>
     */
    private static function datasPorTurma(Treinamento $curso, array $turmas): array
    {
        $padrao = collect($turmas)->firstWhere('padrao', true)?->id;
        $abertas = array_map(fn (Turma $turma) => $turma->id, $turmas);

        $entradas = CursoCronograma::query()
            ->porTreinamento($curso->getKey())
            ->whereNotNull('modulo_item_id')
            ->where(fn ($q) => $q->whereIn('turma_id', $abertas)->orWhereNull('turma_id'))
            ->orderBy('inicio')
            ->get(['turma_id', 'modulo_item_id', 'inicio', 'fim']);

        $porTurma = [];
        foreach ($entradas as $entrada) {
            $turmaId = $entrada->turma_id ?? $padrao;
            if ($turmaId === null || $entrada->inicio === null) {
                continue;
            }
            // A primeira data de cada item (ordenado por inicio) e a que o aluno ve.
            $porTurma[$turmaId][$entrada->modulo_item_id] ??= [
                'item_id' => $entrada->modulo_item_id,
                'rotulo' => self::rotulo($entrada->inicio, $entrada->fim),
                'inicio' => $entrada->inicio->toDateString(),
                'fim' => ($entrada->fim ?? $entrada->inicio)->toDateString(),
            ];
        }

        return array_map(fn (array $itens) => array_values($itens), $porTurma);
    }

    private static function rotulo(CarbonInterface $inicio, ?CarbonInterface $fim): string
    {
        $de = Turma::dataCurta($inicio);
        $ate = $fim !== null && ! $fim->isSameDay($inicio) ? Turma::dataCurta($fim) : null;

        return $ate === null ? (string) $de : "{$de} a {$ate}";
    }
}
