<?php

declare(strict_types=1);

namespace App\Modules\Rat\Services;

use App\Core\Events\DomainEvent;
use App\Core\Outbox\OutboxDispatcher;
use App\Modules\Rat\Domain\Events\RegistroCompletoV1;
use App\Modules\Rat\Domain\Events\RelatorioFinalizadoV1;
use App\Modules\Rat\DTOs\RatDadosGeraisDTO;
use App\Modules\Rat\DTOs\RatEnvolvidoDTO;
use App\Modules\Rat\DTOs\RatHistoricoDTO;
use App\Modules\Rat\DTOs\RatRecursoDTO;
use App\Modules\Rat\DTOs\RatRelatosDTO;
use App\Modules\Rat\DTOs\RatVistoriaDTO;
use App\Modules\Rat\Models\RatOcorrencia;
use App\Modules\Rat\Models\RatOcorrenciaRelato;
use App\Modules\Rat\Models\Relatos\RatRelatoDadosGerais;
use App\Modules\Rat\Models\Relatos\RatRelatoEnvolvidos;
use App\Modules\Rat\Models\Relatos\RatRelatoRecurso;
use App\Modules\Rat\Models\Relatos\RatRelatoVistoria;
use App\Modules\Rat\Models\Recursos\RatRecursosComponentesGuarnicao;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RatWriteService
{
    public function __construct(
        private readonly RatProtocoloService $protocoloService,
        private readonly OutboxDispatcher $outbox,
        private readonly RatTermoInterdicaoService $termoInterdicao,
    ) {}

    public function create(): RatOcorrencia
    {
        return DB::transaction(function () {
            $protocolo = $this->protocoloService->generate();
            $userId    = Auth::id();

            return RatOcorrencia::create([
                'numero_bos'     => $protocolo,
                'sequencial_ano' => now()->year,
                'status'         => 0,
                'prazo_edicao'   => now()->addHours(48),
                'created_by'     => $userId,
                'updated_by'     => $userId,
            ]);
        });
    }

    public function createRelacionado(string $origemId): RatOcorrencia
    {
        return DB::transaction(function () use ($origemId) {
            $origem = RatOcorrencia::findOrFail($origemId);

            // YYYY-SEQUENCE-SUFFIX seguinte, na mesma fila (advisory lock) da numeracao
            // e contando os relacionados excluidos, que seguem donos do numero.
            $numeroBos = $this->protocoloService->generateRelacionado((string) $origem->numero_bos);
            $userId = Auth::id();

            return RatOcorrencia::create([
                'numero_bos'           => $numeroBos,
                'sequencial_ano'       => now()->year,
                'status'               => 0,
                'prazo_edicao'         => now()->addHours(48),
                'created_by'           => $userId,
                'updated_by'           => $userId,
                'ocorrencia_origem_id' => $origemId,
            ]);
        });
    }

    public function createWithData(RatRelatosDTO $relatos): RatOcorrencia
    {
        // Termo de interdicao (#57) so existe depois que o RAT existe: criar ja
        // finalizado com interdicao marcada deixaria a interdicao sem termo.
        abort_if(
            $relatos->finalizar && ($relatos->vistoria?->vEncInterdicaoParcial || $relatos->vistoria?->vEncInterdicaoTotal),
            422,
            'A vistoria indica interdição: salve o RAT e emita o termo de interdição antes de finalizar.'
        );

        return DB::transaction(function () use ($relatos) {
            $protocolo = $this->protocoloService->generate();
            $userId    = Auth::id();

            $ocorrencia = RatOcorrencia::create([
                'numero_bos'     => $protocolo,
                'sequencial_ano' => now()->year,
                'status'         => 0,
                'prazo_edicao'   => now()->addHours(48),
                'created_by'     => $userId,
                'updated_by'     => $userId,
            ]);

            $this->salvarRelatos((string) $ocorrencia->id, $relatos, substituirListas: false);

            /*
             * Registro completo = criacao que ja chega com conteudo. O
             * esqueleto vazio de create() e o autosave de saveDraft() ficam de
             * fora: rascunho nao e entrega.
             */
            if ($relatos->temConteudo) {
                $this->publicarRegistroCompleto($ocorrencia, $this->actorUserId());
            }

            if ($relatos->finalizar) {
                $ocorrencia->update([
                    'status'     => 1,
                    'updated_by' => $userId,
                ]);

                $this->publicarRelatorioFinalizado($ocorrencia, $this->actorUserId(), 'criacao');
            }

            return $ocorrencia->fresh();
        });
    }

    public function findById(string $id): ?RatOcorrencia
    {
        return RatOcorrencia::with([
            'creator',
            'updater',
            'historicos',
            'ratAnexos',
            'relatosMorph.conteudo', // Carrega vistoria, envolvidos, recursos, dados_gerais
            'ocorrenciaOrigem',
            'ocorrenciasFilhas',
        ])->find($id);
    }

    public function finalize(string $id): RatOcorrencia
    {
        $ocorrencia = RatOcorrencia::findOrFail($id);
        abort_if($ocorrencia->status === 1, 422, 'RAT já está finalizado.');
        $this->termoInterdicao->exigirParaFinalizar((string) $ocorrencia->id);

        // Finalizar manualmente e permitido a qualquer momento: e o autor
        // abrindo mao do restante da janela de edicao de 48h. O prazo_edicao
        // existe para BLOQUEAR edicao apos vencer (update()) e para o
        // fechamento automatico (rat:close-expired) — nao para impedir o
        // fechamento manual antecipado (com o bloqueio, ninguem finalizava:
        // antes das 48h a regra proibia e depois o cron ja tinha fechado).
        // Transacao: o RelatorioFinalizadoV1 tem de cair no outbox junto com a
        // virada de status, senao o marco existe no banco e nunca no ranking
        // (ou o contrario, se o outbox gravasse fora).
        return DB::transaction(function () use ($ocorrencia): RatOcorrencia {
            $userId = $this->actorUserId();

            $ocorrencia->update([
                'status'     => 1,
                'updated_by' => $userId,
            ]);

            $this->publicarRelatorioFinalizado($ocorrencia, $userId, 'manual');

            return $ocorrencia->fresh();
        });
    }


    public function saveDraft(string $id, RatRelatosDTO $relatos): RatOcorrencia
    {
        return DB::transaction(function () use ($id, $relatos) {
            // FOR UPDATE: dois salvamentos simultaneos do mesmo RAT vazio nao
            // podem publicar o RegistroCompletoV1 duas vezes.
            $ocorrencia = RatOcorrencia::lockForUpdate()->findOrFail($id);

            // Após o prazo de 48h, o RAT fica bloqueado para edição
            if ($ocorrencia->prazo_edicao && $ocorrencia->prazo_edicao->isPast()) {
                abort(422, 'O prazo de edição de 48h foi encerrado. Este RAT não pode mais ser alterado.');
            }

            // RAT aberto vazio pelo botao "Novo RAT" (create()): o primeiro
            // salvamento com conteudo e a entrega que o POST rat fazia ao
            // criar, e publica o RegistroCompletoV1 que a criacao vazia pulou.
            $primeiroConteudo = $relatos->temConteudo && ! $this->temRelatos($id);

            // Via modelo, e nao `where(...)->update()`: observer do Eloquent nao
            // dispara para escrita em massa, e a listagem depende dele.
            $ocorrencia->update([
                'status'     => 0,
                'updated_by' => Auth::id(),
            ]);

            $this->salvarRelatos($id, $relatos, substituirListas: true);

            if ($primeiroConteudo) {
                $this->publicarRegistroCompleto($ocorrencia, $this->actorUserId());
            }

            return RatOcorrencia::find($id);
        });
    }

    /**
     * O RAT ja recebeu algum relato (dados gerais, recursos, envolvidos ou
     * vistoria)? Falso so no RAT recem-aberto pelo botao "Novo RAT".
     */
    public function temRelatos(string $id): bool
    {
        return RatOcorrenciaRelato::where('ocorrencia_id', $id)->exists();
    }

    public const MSG_PRAZO_EDICAO_ENCERRADO = 'O prazo de edição de 48h foi encerrado. Este RAT não pode mais ser alterado.';

    /**
     * Regra unica do prazo de edicao de 48h (prazo_edicao vencido). Usada pelo
     * formulario web e pela API v1 para nao divergirem.
     */
    public function prazoEdicaoEncerrado(RatOcorrencia $ocorrencia): bool
    {
        return $ocorrencia->prazo_edicao !== null && $ocorrencia->prazo_edicao->isPast();
    }

    public const MSG_RAT_FINALIZADO = 'RAT finalizado: não pode mais ser alterado.';

    /**
     * Motivo pelo qual a API (sincrona e caixa de entrada) nao aceita editar o
     * RAT: prazo de 48h vencido ou RAT finalizado. null = edicao liberada.
     */
    public function motivoBloqueioEdicaoApi(RatOcorrencia $ocorrencia): ?string
    {
        return match (true) {
            $this->prazoEdicaoEncerrado($ocorrencia) => self::MSG_PRAZO_EDICAO_ENCERRADO,
            $ocorrencia->isFinalizada()              => self::MSG_RAT_FINALIZADO,
            default                                  => null,
        };
    }

    /**
     * Edicao sem mexer no status. O formulario (PUT rat/{id}) substitui as
     * listas, como o rascunho; a API v1 mescla itens por id
     * ($substituirListas = false). O bloqueio por prazo/finalizacao e conferido por quem chama (motivoBloqueioEdicaoApi).
     */
    public function atualizar(string $id, RatRelatosDTO $relatos, bool $substituirListas = true): void
    {
        DB::transaction(function () use ($id, $relatos, $substituirListas) {
            $this->salvarRelatos($id, $relatos, $substituirListas);

            // Via modelo, e nao `where(...)->update()`: observer do Eloquent nao
            // dispara para escrita em massa, e a listagem depende dele.
            RatOcorrencia::find($id)?->update(['updated_by' => Auth::id()]);
        });
    }

    /**
     * Grava cada relato enviado (null = nao enviado, nao toca).
     *
     * Com $substituirListas, recursos/envolvidos enviados SUBSTITUEM os
     * gravados (formulario e rascunho mandam a lista inteira). Sem ele os itens
     * sao acrescentados (criacao e sincronizacao do app).
     */
    public function salvarRelatos(string $id, RatRelatosDTO $relatos, bool $substituirListas): void
    {
        if ($relatos->dadosGerais !== null) {
            $this->saveDadosGerais($id, $relatos->dadosGerais);
        }

        if ($relatos->recursos !== null) {
            if ($substituirListas) {
                $this->removerRelatos($id, RatRelatoRecurso::class);
            }

            foreach ($relatos->recursos as $recurso) {
                $this->saveRecurso($id, $recurso);
            }
        }

        if ($relatos->envolvidos !== null) {
            if ($substituirListas) {
                $this->removerRelatos($id, RatRelatoEnvolvidos::class);
            }

            foreach ($relatos->envolvidos as $envolvido) {
                $this->saveEnvolvido($id, $envolvido);
            }
        }

        if ($relatos->vistoria !== null) {
            $this->saveVistoria($id, $relatos->vistoria);
        }

        if ($relatos->historico !== null) {
            $this->saveHistorico($id, $relatos->historico);
        }
    }

    /** @param class-string<RatRelatoRecurso|RatRelatoEnvolvidos> $modelo */
    private function removerRelatos(string $ocorrenciaId, string $modelo): void
    {
        $modelo::where('ocorrencia_id', $ocorrenciaId)->delete();
        RatOcorrenciaRelato::where('ocorrencia_id', $ocorrenciaId)
            ->where('conteudo_type', $modelo)
            ->forceDelete();
    }

    public function saveDadosGerais(string $ocorrenciaId, RatDadosGeraisDTO $dto): RatRelatoDadosGerais
    {
        return DB::transaction(function () use ($ocorrenciaId, $dto) {
            $dadosArray = $dto->toArray();

            $dadosGerais = RatRelatoDadosGerais::updateOrCreate(
                ['ocorrencia_id' => $ocorrenciaId],
                array_merge($dadosArray, [
                    'ocorrencia_id' => $ocorrenciaId,
                    'created_by'    => Auth::id(),
                ])
            );
            $this->ensureRelatoLink($ocorrenciaId, $dadosGerais);

            return $dadosGerais;
        });
    }

    public function saveEnvolvido(string $ocorrenciaId, RatEnvolvidoDTO $dto): RatRelatoEnvolvidos
    {
        return DB::transaction(function () use ($ocorrenciaId, $dto) {
            $data = array_merge($dto->toArray(), [
                'ocorrencia_id' => $ocorrenciaId,
                'created_by'    => Auth::id(),
            ]);

            if ($dto->id) {
                // Escopo na ocorrencia da rota: o UUID sozinho permitia editar
                // o envolvido de outra ocorrencia.
                $envolvido = RatRelatoEnvolvidos::where('ocorrencia_id', $ocorrenciaId)->find($dto->id);
                $envolvido ? $envolvido->update($data) : $envolvido = RatRelatoEnvolvidos::create($data);
            } else {
                $envolvido = RatRelatoEnvolvidos::create($data);
            }

            $this->ensureRelatoLink($ocorrenciaId, $envolvido);
            return $envolvido;
        });
    }

    public function saveRecurso(string $ocorrenciaId, RatRecursoDTO $dto): RatRelatoRecurso
    {
        return DB::transaction(function () use ($ocorrenciaId, $dto) {
            $data = array_merge($dto->toArray(), [
                'ocorrencia_id' => $ocorrenciaId,
                'created_by'    => Auth::id(),
            ]);

            if ($dto->id) {
                $recurso = RatRelatoRecurso::where('ocorrencia_id', $ocorrenciaId)->find($dto->id);
                $recurso ? $recurso->update($data) : $recurso = RatRelatoRecurso::create($data);
            } else {
                $recurso = RatRelatoRecurso::create($data);
            }

            $this->ensureRelatoLink($ocorrenciaId, $recurso);

            if ($dto->agentes !== null) {
                foreach ($dto->agentes as $agenteDto) {
                    $agenteData = array_merge($agenteDto->toArray(), [
                        'relato_recurso_id' => $recurso->id,
                        'created_by'        => Auth::id(),
                    ]);
                    if ($agenteDto->id) {
                        $agente = RatRecursosComponentesGuarnicao::find($agenteDto->id);
                        $agente ? $agente->update($agenteData) : RatRecursosComponentesGuarnicao::create($agenteData);
                    } else {
                        RatRecursosComponentesGuarnicao::create($agenteData);
                    }
                }
            }

            return $recurso;
        });
    }

    public function saveHistorico(string $ocorrenciaId, RatHistoricoDTO $dto): void
    {
        DB::transaction(function () use ($ocorrenciaId, $dto) {
            $historico = $dto->historicoArray ?? ($dto->historico ? [$dto->historico] : []);

            // Enforça limite de 500 caracteres por entrada de texto
            $historico = array_map(function ($entry) {
                if (is_string($entry)) {
                    return mb_substr($entry, 0, 500);
                }
                if (is_array($entry)) {
                    foreach (['texto', 'descricao', 'text', 'content'] as $key) {
                        if (isset($entry[$key]) && is_string($entry[$key])) {
                            $entry[$key] = mb_substr($entry[$key], 0, 500);
                        }
                    }
                }
                return $entry;
            }, $historico);

            // where()->update() bypasses Eloquent casts — JSON-encode explicitly for jsonb column
            RatOcorrencia::where('id', $ocorrenciaId)->update([
                'historico' => json_encode($historico, JSON_UNESCAPED_UNICODE) ?: '[]',
            ]);
        });
    }

    public function saveVistoria(string $ocorrenciaId, RatVistoriaDTO $dto): RatRelatoVistoria
    {
        return DB::transaction(function () use ($ocorrenciaId, $dto) {
            $vistoriaArray = $dto->toArray();

            $vistoria = RatRelatoVistoria::updateOrCreate(
                ['ocorrencia_id' => $ocorrenciaId],
                array_merge($vistoriaArray, [
                    'ocorrencia_id' => $ocorrenciaId,
                    'created_by'    => Auth::id(),
                ])
            );
            $this->ensureRelatoLink($ocorrenciaId, $vistoria);
            return $vistoria;
        });
    }


    /**
     * Autor da acao, capturado AQUI, onde a request ainda existe.
     *
     * As colunas de autoria do RAT nao reconstroem isso depois:
     * `rat_ocorrencias.created_by`/`updated_by` sao string(191) e
     * `rat_relato_recursos.created_by` e unsignedBigInteger, nenhuma das duas
     * com FK para `users`. O evento carrega o id explicito ou o fato vai para
     * apuracao no ranking — jamais se deduz autor do texto de created_by.
     */
    private function actorUserId(): ?int
    {
        $id = Auth::id();

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }

    private function publicarRegistroCompleto(RatOcorrencia $ocorrencia, ?int $userId): void
    {
        $registradoEm = $ocorrencia->created_at ?? now();

        $this->outbox->persist(new RegistroCompletoV1(
            eventId:       DomainEvent::newId(),
            aggregateType: 'rat_ocorrencia',
            aggregateId:   (string) $ocorrencia->id,
            occurredAt:    new \DateTimeImmutable(),
            metadata: [
                'ocorrencia_id'  => (string) $ocorrencia->id,
                'numero_bos'     => $ocorrencia->numero_bos,
                'sequencial_ano' => $ocorrencia->sequencial_ano,
                'status'         => (int) $ocorrencia->status,
                'actor_user_id'  => $userId,
                'prazo_edicao'   => $ocorrencia->prazo_edicao?->toIso8601String(),
                'registrado_em'  => $registradoEm->toIso8601String(),
            ],
        ));
    }

    /**
     * `origem` distingue o fechamento manual da finalizacao embutida na
     * criacao. O fechamento automatico por prazo (rat:close-expired) NAO passa
     * por aqui: ninguem entregou nada, a janela de 48h so venceu.
     */
    private function publicarRelatorioFinalizado(RatOcorrencia $ocorrencia, ?int $userId, string $origem): void
    {
        $finalizadoEm = new \DateTimeImmutable();

        $this->outbox->persist(new RelatorioFinalizadoV1(
            eventId:       DomainEvent::newId(),
            aggregateType: 'rat_ocorrencia',
            aggregateId:   (string) $ocorrencia->id,
            occurredAt:    $finalizadoEm,
            metadata: [
                'ocorrencia_id'  => (string) $ocorrencia->id,
                'numero_bos'     => $ocorrencia->numero_bos,
                'sequencial_ano' => $ocorrencia->sequencial_ano,
                'status'         => 1,
                'actor_user_id'  => $userId,
                'prazo_edicao'   => $ocorrencia->prazo_edicao?->toIso8601String(),
                'finalizado_em'  => $finalizadoEm->format(\DATE_ATOM),
                'origem'         => $origem,
            ],
        ));
    }

    private function ensureRelatoLink(string $ocorrenciaId, object $model): void
    {
        RatOcorrenciaRelato::firstOrCreate([
            'ocorrencia_id' => $ocorrenciaId,
            'conteudo_id'   => $model->id,
            'conteudo_type' => get_class($model),
        ], [
            'created_by' => Auth::id(),
        ]);
    }
}
