<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Alertas\DTOs\AlertaDTO;
use App\Modules\Alertas\Enums\CanalAlerta;
use App\Modules\Alertas\Enums\StatusAlerta;
use App\Modules\Alertas\Exceptions\ArquivoDaAreaInvalidoException;
use App\Modules\Alertas\Models\Alerta;
use App\Modules\Alertas\Requests\SalvarAlertaRequest;
use App\Modules\Alertas\Resources\AlertaIndexResource;
use App\Modules\Alertas\Resources\AlertaResource;
use App\Modules\Alertas\Services\ConsultaDeAlertas;
use App\Modules\Alertas\Services\ProvedoresDeDisparo;
use App\Modules\Alertas\Services\RegistrarAlerta;
use App\Modules\Shared\Geo\CaixaEnvolvente;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AlertaController extends Controller
{
    public function __construct(
        private readonly ConsultaDeAlertas $consulta,
        private readonly RegistrarAlerta $registrar,
        private readonly ProvedoresDeDisparo $provedores,
    ) {}

    public function index(Request $request): Response
    {
        // ?status=falhou,parcial: lista por virgula porque um card junta dois
        // status. Valor fora do StatusAlerta cai fora em silencio, como link
        // velho ou digitado a mao; a chave no array tira repeticao.
        $bruto = $request->query('status');
        $status = [];

        foreach (explode(',', is_string($bruto) ? $bruto : '') as $valor) {
            $caso = StatusAlerta::tryFrom(trim($valor));

            if ($caso !== null) {
                $status[$caso->value] = $caso;
            }
        }

        return Inertia::render('Alertas/Index', [
            'canais' => CanalAlerta::todosParaTela(),
            // through + resolve mantem o formato do paginator (current_page,
            // data, last_page...), que e o que o Pagination da tela le.
            'alertas' => $this->consulta->listar(array_values($status))
                ->through(static fn (Alerta $a): array => (new AlertaIndexResource($a))->resolve()),
            // Contagem SEM o filtro: os cards sao atalhos, e o "Total" tem que
            // continuar dizendo quantos ha mesmo com a lista recortada.
            'contagens' => $this->consulta->contarPorStatus(),
            'filtros' => ['status' => array_keys($status)],
        ]);
    }

    public function novo(): Response
    {
        return Inertia::render('Alertas/Novo', [
            'canais' => CanalAlerta::todosParaTela(),
            'dominios' => config('geoespacial.dominios'),
            'niveisRotulo' => config('alertas.niveis_rotulo'),
            'modelosMensagem' => config('alertas.modelos_mensagem'),
            'limiteMb' => (int) round((int) config('geoespacial.upload_max_kb') / 1024),
            'bbox' => CaixaEnvolvente::deConfig(config('medalhao.inmet.bbox'))->paraArray(),
            // Sem contrato da API o botao de disparo fica travado e a tela diz
            // por que, em vez de fingir que enviou.
            'disparoHabilitado' => false,
        ]);
    }

    public function store(SalvarAlertaRequest $request): RedirectResponse
    {
        try {
            $alerta = $this->registrar->executar(
                AlertaDTO::fromRequest($request->validated(), (int) $request->user()->id)
            );
        } catch (ArquivoDaAreaInvalidoException $e) {
            // Mesmo erro que a previa daria, no campo do arquivo.
            return back()->withErrors(['arquivo' => $e->getMessage()]);
        }

        return redirect()
            ->route('alertas.show', $alerta)
            ->with('success', 'Rascunho do alerta salvo. Nada foi enviado a populacao.');
    }

    public function show(Alerta $alerta): Response
    {
        return Inertia::render('Alertas/Show', [
            'alerta' => (new AlertaResource($this->consulta->detalhar($alerta)))->resolve(),
            'bbox' => $this->consulta->caixaDoAlerta($alerta),
            'cor' => (string) config("geoespacial.dominios.{$alerta->dominio}.cor", '#dc2626'),
            // Travado ate a rota de disparo existir; o motivo vai escrito.
            'disparoHabilitado' => false,
            'motivoBloqueio' => $this->provedores->motivoDoBloqueio($alerta),
        ]);
    }
}
