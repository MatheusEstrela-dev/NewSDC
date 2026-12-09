<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Controllers\Professor;

use App\Http\Controllers\Controller;
use App\Modules\Treinamento\Enums\TipoItem;
use App\Modules\Treinamento\Models\Modulo;
use App\Modules\Treinamento\Models\ModuloItem;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Models\Turma;
use App\Modules\Treinamento\Models\Video;
use App\Modules\Treinamento\Services\AcompanhamentoService;
use App\Modules\Treinamento\Services\Gestao\AgendaDoItemService;
use App\Modules\Treinamento\Services\TurmaService;
use App\Modules\Treinamento\Services\Versoes\MudancasDaVersao;
use App\Support\Html\TextoRico;
use App\Modules\Treinamento\Services\ListaVip\ListaVipConsulta;
use App\Modules\Treinamento\Support\CursoDoMenu;
use App\Modules\Treinamento\Support\PermissaoDeVideo;
use App\Modules\Treinamento\Support\TravaDoConteudo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConteudoController extends Controller
{
    public function __construct(
        private readonly AcompanhamentoService $acompanhamento,
        private readonly PermissaoDeVideo $permissaoDeVideo,
        private readonly ListaVipConsulta $listaVip,
        private readonly AgendaDoItemService $agenda,
        private readonly TurmaService $turmas,
        private readonly MudancasDaVersao $mudancas,
    ) {}

    public function __invoke(Request $request, Treinamento $treinamento): Response
    {
        $modulos = Modulo::query()
            ->porTreinamento($treinamento->id)
            ->ordenados()
            ->with([
                'itens.video' => fn ($query) => $query->withCount('itens as usos'),
                'itens.video.uploadAberto',
                'itens.prova',
            ])
            ->get();

        $turmasAtivas = $this->turmas->daVersao($treinamento)->reject(fn (Turma $turma) => $turma->estaCancelada());
        $idsAtivas = $turmasAtivas->map(fn (Turma $turma) => (int) $turma->id)->all();

        // Data de cada item no cronograma, por turma ativa (a cancelada nao conta mais).
        $agendas = array_map(
            fn (array $datas) => array_values(array_filter($datas, fn (array $data) => in_array($data['turma_id'], $idsAtivas, true))),
            $this->agenda->dosItens($modulos->flatMap(fn (Modulo $m) => $m->itens->pluck('id'))->map(fn ($id) => (int) $id)->all()),
        );

        $pastas = $modulos
            ->map(fn (Modulo $m) => [
                'id' => $m->id,
                'titulo' => $m->titulo,
                'descricao' => $m->descricao,
                // Horas da pasta (soma dos itens, arredondada); a tela soma os minutos dos itens.
                'carga_horaria' => $m->carga_horaria,
                'itens' => $m->itens->map(fn (ModuloItem $i) => [
                    'id' => $i->id,
                    'tipo' => $i->tipo->value,
                    'tipo_label' => $i->formatoDoMaterial() === 'PPTX' ? 'Apresentação (PPTX)' : $i->tipo->getLabel(),
                    'formato' => $i->formatoDoMaterial(),
                    'titulo' => $i->titulo,
                    // Limpa tambem na saida: descricao antiga em texto vira paragrafos para o editor.
                    'descricao' => TextoRico::limpar($i->descricao),
                    'obrigatorio' => $i->obrigatorio,
                    'carga_horaria_minutos' => $i->carga_horaria_minutos,
                    'total_paginas' => $i->total_paginas,
                    'exige_tempo_leitura' => $i->exige_tempo_leitura,
                    'tem_arquivo' => $i->temArquivo(),
                    'arquivo_nome' => $i->arquivo_nome,
                    'video' => $i->video ? $this->videoDoItem($i->video, $request) : null,
                    'prova_id' => $i->prova?->id,
                    'nota_minima' => $i->prova?->nota_minima,
                    'max_tentativas' => $i->prova?->max_tentativas,
                    // Data por turma no cronograma e o dia relativo que a gera (Dia N, HH:MM).
                    'agenda' => $agendas[(int) $i->id] ?? [],
                    'agenda_relativa' => AgendaDoItemService::relativaDo($i),
                ])->values(),
            ])
            ->values();

        $turmas = $turmasAtivas
            ->map(fn (Turma $turma) => [
                'id' => (int) $turma->id,
                'nome' => $turma->nome,
                'padrao' => (bool) $turma->padrao,
                // Sem inicio a turma ainda nao tem as datas do conteudo (o dia relativo nao tem de onde contar).
                'aulas_inicio' => $turma->aulas_inicio?->toDateString(),
            ])
            ->values();

        return Inertia::render('Treinamento/Professor/Conteudo', [
            'curso' => [
                ...CursoDoMenu::de($treinamento),
                'carga_horaria' => $treinamento->carga_horaria,
                // Fora do EAD (sem sala) o modal do item nao oferece prova nem projeto.
                'tipos_de_item' => array_column(TipoItem::disponiveisPara($treinamento), 'value'),
            ],
            'pastas' => $pastas,
            'turmas' => $turmas,
            'pendentes' => $this->acompanhamento->contarPendentes($treinamento),
            'lista_vip' => $this->listaVip->resumo($treinamento),
            // Versao publicada ou substituida: tela so leitura, menos as datas do cronograma.
            'trava' => TravaDoConteudo::paraTela($treinamento, $request->user()),
            // Rascunho de nova versao igual a anterior: o modal de publicar avisa (nao barra).
            'sem_mudanca' => $treinamento->isEad() && $this->mudancas->semMudanca($treinamento),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function videoDoItem(Video $video, Request $request): array
    {
        $upload = $video->uploadAberto;

        return [
            'id' => $video->id,
            'titulo' => $video->titulo,
            'status' => $video->status->value,
            'status_label' => $video->status->getLabel(),
            'duracao_segundos' => $video->duracao_segundos,
            'erro' => $video->erro,
            'usos' => (int) $video->usos,
            'tem_versao' => $video->temVersaoPublicada(),
            'pode_gerenciar' => $this->permissaoDeVideo->podeGerenciar($video, $request->user()),
            'upload_aberto' => $upload ? [
                'id' => $upload->id,
                'partes_recebidas' => $upload->partes_recebidas,
                'total_partes' => $upload->total_partes,
            ] : null,
        ];
    }
}
