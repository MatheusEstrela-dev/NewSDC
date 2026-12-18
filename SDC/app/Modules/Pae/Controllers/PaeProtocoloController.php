<?php

declare(strict_types=1);

namespace App\Modules\Pae\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Pae\DTOs\EmitirCcpaeDTO;
use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Requests\AlterarStatusRequest;
use App\Modules\Pae\Requests\AtualizarNotificacaoFeamRequest;
use App\Modules\Pae\Requests\EmitirCcpaeRequest;
use App\Modules\Pae\Requests\JustificarRetomadaRequest;
use App\Modules\Pae\Services\PaeCcpaeService;
use App\Modules\Pae\Services\PaeAdmissibilidadeService;
use App\Modules\Pae\Services\PaeComunicacaoService;
use App\Modules\Pae\Services\PaeNotificacaoService;
use App\Modules\Pae\Services\PaePrazoService;
use App\Modules\Pae\Services\PaeProtocoloService;
use App\Modules\Pae\Support\AcessoProtocolo;
use App\Modules\Pae\Support\AcompanhamentoProtocolo;
use App\Modules\Pae\Support\Checklist\ProgressoChecklist;
use App\Modules\Pae\Support\EmissaoProtocolo;
use App\Modules\Pae\Support\PastaProtocolo;
use App\Modules\Pae\Support\TriagemPae;
use App\Services\Export\CsvExportService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaeProtocoloController extends Controller
{
    private const FILTROS = ['search', 'status', 'status_grupo', 'arquivado', 'analista_id', 'empreendedor', 'data_inicio', 'data_fim'];

    public function __construct(
        private readonly PaeProtocoloService $service,
        private readonly CsvExportService $csvExportService,
        private readonly PaePrazoService $prazos,
        private readonly PaeCcpaeService $ccpae,
        private readonly PaeNotificacaoService $notificacoes,
        private readonly PaeAdmissibilidadeService $admissibilidade,
        private readonly PaeComunicacaoService $comunicacoes,
    ) {
    }

    public function index(Request $request): \Inertia\Response
    {
        $filters = $request->only(self::FILTROS);

        $user          = $request->user();
        $podeVerTodos  = AcessoProtocolo::veTodos($user);
        $canAtribuir   = $user->can('pae.protocolos.atribuir');
        $canCreate     = $user->can('pae.protocolos.create');
        $canEdit       = $user->can('pae.protocolos.edit');
        $canDelete     = $user->can('pae.protocolos.delete');
        $canExport     = $user->can('pae.protocolos.export');
        $canCheck      = $canEdit;
        $canPdf        = $user->can('pae.protocolos.view');

        $protocolos = ProgressoChecklist::anotarListagem($this->prazos->anotarListagem(
            $this->service->list($filters, user: $user),
        ));

        return \Inertia\Inertia::render('PaeProtocolosIndex', [
            'protocolos'     => $protocolos,
            'statistics'     => $this->service->getStatistics($user),
            'filters'        => $filters,
            'statusOptions'  => PaeProtocoloStatus::toSelectArray(),
            'analistas'      => $this->service->analistas(),
            'empreendedores' => $this->service->empreendedores($user),
            'canCreate'      => $canCreate,
            'canEdit'        => $canEdit,
            'canDelete'      => $canDelete,
            'canExport'      => $canExport,
            'canAtribuir'    => $canAtribuir,
            'canCheck'       => $canCheck,
            'canPdf'         => $canPdf,
            'podeVerTodos'   => $podeVerTodos,
        ]);
    }

    /**
     * Abre a pasta do protocolo onde o trabalho parou. Mantem o endereco antigo
     * (/pae/protocolo?protocolo_id=) porque ele esta gravado nos avisos do sino.
     */
    public function abrirPasta(Request $request): \Illuminate\Http\RedirectResponse
    {
        $protocolo = PaeProtocolo::query()->find($request->integer('protocolo_id'));
        if ($protocolo === null) {
            return redirect()->route('pae.protocolos.index');
        }

        $consulta = $request->boolean('readonly') ? ['readonly' => 1] : [];

        return $request->query('secao') === 'anexos'
            ? redirect()->route('pae.protocolo.anexos.index', ['paeProtocolo' => $protocolo->id, ...$consulta])
            : $this->paraAPasta($protocolo, $consulta);
    }

    /** @param array<string, int> $consulta */
    private function paraAPasta(PaeProtocolo $protocolo, array $consulta = []): \Illuminate\Http\RedirectResponse
    {
        // Protocolo novo comeca pelas informacoes basicas: sem elas a CEDEC nao admite.
        if ($protocolo->status->ehEntrada() && TriagemPae::informacoesQueFaltam($protocolo) !== []) {
            return redirect()->route('pae.protocolo.informacoes', ['paeProtocolo' => $protocolo->id, ...$consulta]);
        }

        return redirect()->route('pae.protocolo.checklist.show', [
            'paeProtocolo' => $protocolo->id, 'pasta' => PastaProtocolo::inicial($protocolo), ...$consulta,
        ]);
    }

    public function proximoNumero(): JsonResponse
    {
        return response()->json([
            'num_protocolo' => $this->service->gerarNumProtocolo(),
        ]);
    }

    public function store(Request $request): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate([
            'sigibar'       => ['nullable', 'string', 'max:100', 'unique:pae_protocolos,sigibar'],
            'sei_numero'    => ['nullable', 'string', 'max:100'],
            'pae_empnto_id' => ['nullable', 'integer', 'exists:pae_empntos,id'],
            'obs'           => ['nullable', 'string'],
        ]);

        $protocolo = $this->service->create($data, $request->user());

        return $this->paraAPasta($protocolo)
            ->with('success', "Protocolo {$protocolo->num_protocolo} criado com sucesso.");
    }

    public function historico(Request $request, PaeProtocolo $paeProtocolo): JsonResponse
    {
        $protocolo = $paeProtocolo->load(['timeline.usuario', 'tramitacoes.usuario']);

        $eventoMap = [
            'criacao'        => ['tipo' => 'criacao',      'titulo' => 'Protocolo Criado'],
            'status_alterado'=> ['tipo' => 'status',       'titulo' => 'Status Alterado'],
            'atribuicao'     => ['tipo' => 'atribuicao',   'titulo' => 'Analista Atribuído'],
            'notificacao'    => ['tipo' => 'notificacao',  'titulo' => 'Notificação Enviada'],
            'analise'        => ['tipo' => 'analise',      'titulo' => 'Análise Realizada'],
            'edicao'         => ['tipo' => 'edicao',       'titulo' => 'Protocolo Atualizado'],
            'ciclos_esgotados' => ['tipo' => 'alerta',     'titulo' => 'Ciclos de Notificação Esgotados'],
            'dilacao'          => ['tipo' => 'notificacao', 'titulo' => 'Dilação Registrada'],
            'prazo'            => ['tipo' => 'edicao',      'titulo' => 'Prazo Atualizado'],
            'ccpae'            => ['tipo' => 'analise',     'titulo' => 'CCPAE Emitido'],
            'checklist_gmg83'  => ['tipo' => 'edicao',      'titulo' => 'Checklist GMG 83 atualizado'],
            'identificacao'    => ['tipo' => 'edicao',      'titulo' => 'Informações básicas atualizadas'],
            'anexo_enviado'    => ['tipo' => 'edicao',      'titulo' => 'Anexo enviado'],
            'anexo_removido'   => ['tipo' => 'alerta',      'titulo' => 'Anexo removido'],
            'admissibilidade_triagem' => ['tipo' => 'edicao',  'titulo' => 'Triagem atualizada'],
            'admissibilidade_decisao' => ['tipo' => 'analise', 'titulo' => 'Decisão de admissibilidade'],
            'municipios_zas_zss'      => ['tipo' => 'edicao',  'titulo' => 'Municípios ZAS/ZSS confirmados'],
            'comunicacao_registrada'  => ['tipo' => 'notificacao', 'titulo' => 'Comunicação oficial registrada'],
            'relacionamento'          => ['tipo' => 'criacao', 'titulo' => 'Versão relacionada'],
            'ciclo_analise'           => ['tipo' => 'analise', 'titulo' => 'Ciclo de análise'],
        ];

        $timeline = $protocolo->timeline->map(function ($item) use ($eventoMap) {
            $map = $eventoMap[$item->evento] ?? ['tipo' => $item->evento, 'titulo' => ucfirst($item->evento)];
            return [
                'id'          => $item->id,
                'tipo'        => $map['tipo'],
                'titulo'      => $map['titulo'],
                'descricao'   => $item->descricao,
                'dataISO'     => $item->created_at?->toIso8601String(),
                'data'        => $item->created_at?->format('d/m/Y, H:i'),
                'responsavel' => $item->usuario?->name ?? 'Sistema',
            ];
        });

        $analises = $protocolo->tramitacoes->map(fn ($item) => [
            'id'          => $item->id,
            'titulo'      => PaeProtocoloStatus::tryFrom((string) $item->status)?->getLabel() ?? 'Análise registrada',
            'data'        => $item->dt_status?->format('d/m/Y, H:i'),
            'responsavel' => $item->usuario?->name ?? 'Sistema',
            'status'      => $item->status,
            'descricao'   => $item->obs,
        ])->values();

        return response()->json([
            'protocolo'    => $protocolo->num_protocolo,
            'acompanhamento' => AcompanhamentoProtocolo::de($protocolo, $request->user()),
            'analises'     => $analises,
            'notificacoes' => $this->notificacoes->listarPorProtocolo($protocolo),
            'prazos'       => $this->prazos->resumo($protocolo),
            'admissibilidade' => $this->admissibilidade->resumo($protocolo),
            'comunicacoes' => $this->comunicacoes->resumo($protocolo),
            'timeline'     => $timeline,
        ]);
    }

    /** Dados da impressao do protocolo: a mesma fonte do e-mail da notificacao (EmissaoProtocolo). */
    public function emissao(PaeProtocolo $paeProtocolo): JsonResponse
    {
        return response()->json(EmissaoProtocolo::completa($paeProtocolo));
    }

    public function changeStatus(AlterarStatusRequest $request, PaeProtocolo $paeProtocolo): \Illuminate\Http\RedirectResponse
    {
        $protocolo = $this->service->changeStatus($paeProtocolo, $request->status(), $request->user(), $request->observacao());

        return back()->with('success', "Protocolo em {$protocolo->status->getLabel()}.");
    }

    public function reabrirAnalise(JustificarRetomadaRequest $request, PaeProtocolo $paeProtocolo): \Illuminate\Http\RedirectResponse
    {
        $this->service->reabrirAnalise($paeProtocolo, $request->user(), $request->observacao());

        return back()->with('success', 'Análise reaberta.');
    }

    public function assign(Request $request, PaeProtocolo $paeProtocolo): \Illuminate\Http\RedirectResponse
    {
        $data = $request->validate([
            'analista_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $analista = \App\Models\User::findOrFail($data['analista_id']);

        $this->service->atribuir($paeProtocolo, $analista, $request->user());

        return redirect()->back()->with('success', "Analista {$analista->name} atribuído com sucesso.");
    }

    public function atualizarNotificacaoFeam(AtualizarNotificacaoFeamRequest $request, PaeProtocolo $paeProtocolo): \Illuminate\Http\RedirectResponse
    {
        $this->prazos->definirNotificacaoFeam($paeProtocolo, $request->validated()['dt_notificacao_feam'], $request->user());

        return back()->with('success', 'Data da notificação da FEAM atualizada e prazo recalculado.');
    }

    public function emitirCcpae(EmitirCcpaeRequest $request, PaeProtocolo $paeProtocolo): \Illuminate\Http\RedirectResponse
    {
        $ccpae = $this->ccpae->emitir($paeProtocolo, EmitirCcpaeDTO::fromArray($request->validated()), $request->user());

        return redirect()->route('pae.protocolos.index', ['status' => 'ccpae'])
            ->with('success', "CCPAE {$ccpae->codigo} emitido, vigente até {$ccpae->dt_vencimento->format('d/m/Y')}.");
    }

    public function relacionar(Request $request, PaeProtocolo $paeProtocolo): \Illuminate\Http\RedirectResponse
    {
        $novo = $this->service->relacionar($paeProtocolo, $request->user());

        return $this->paraAPasta($novo)
            ->with('success', "Protocolo {$novo->num_protocolo} criado como versão relacionada.");
    }

    public function destroy(Request $request, PaeProtocolo $paeProtocolo): \Illuminate\Http\RedirectResponse
    {
        $this->service->delete($paeProtocolo, $request->user());

        return redirect()->back()->with('success', 'Protocolo excluído com sucesso.');
    }

    public function arquivar(Request $request, PaeProtocolo $paeProtocolo): \Illuminate\Http\RedirectResponse
    {
        $this->service->arquivar($paeProtocolo, $request->user());

        return redirect()->back()->with('success', 'Protocolo arquivado com sucesso.');
    }

    public function desarquivar(Request $request, PaeProtocolo $paeProtocolo): \Illuminate\Http\RedirectResponse
    {
        $this->service->desarquivar($paeProtocolo, $request->user());

        return redirect()->back()->with('success', 'Protocolo desarquivado com sucesso.');
    }

    public function export(Request $request): StreamedResponse
    {
        $filters = $request->only(self::FILTROS);
        $protocolos = $this->service->list($filters, 1000)->items();

        $headers = ['ID', 'Numero', 'Status', 'Analista', 'Data Entrada', 'Limite Análise'];

        $mapper = fn($p) => [
            $p->id,
            $p->num_protocolo,
            $p->status->getLabel(),
            $p->analistaAtual?->name ?? '—',
            $p->dt_entrada?->format('d/m/Y') ?? '—',
            $p->limite_analise?->format('d/m/Y') ?? '—',
        ];

        return $this->csvExportService->export($protocolos, $headers, $mapper, 'pae_protocolos');
    }
}
