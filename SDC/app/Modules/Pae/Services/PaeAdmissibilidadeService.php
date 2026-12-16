<?php

declare(strict_types=1);

namespace App\Modules\Pae\Services;

use App\Models\User;
use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Domain\ContextoTransicao;
use App\Modules\Pae\Domain\Workflows\PaeProtocoloWorkflow;
use App\Modules\Pae\DTOs\IdentificacaoPaeDTO;
use App\Modules\Pae\Models\PaeAdmissibilidadeDecisao;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\Checklist\ProgressoChecklist;
use App\Modules\Pae\Support\AcessoProtocolo;
use App\Modules\Pae\Support\PaeFundamentosSumarios;
use App\Modules\Pae\Support\TimelinePae;
use App\Modules\Pae\Support\TravaProtocolo;
use App\Modules\Pae\Support\TriagemPae;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as LaravelValidator;

/**
 * Triagem de entrada do protocolo: identificacao do PAE, municipios da ZAS e da
 * ZSS e a decisao da CEDEC. Os documentos exigidos (Anexo J) sao respondidos na
 * propria pasta do checklist.
 */
final class PaeAdmissibilidadeService
{
    public function __construct(
        private readonly PaeProtocoloWorkflow $workflow,
        private readonly PaeComunicacaoService $comunicacoes,
    )
    {
    }

    public static function regrasMunicipios(): array
    {
        return [
            'municipios' => ['present', 'array'],
            'municipios.*.municipio_id' => ['required', 'integer', 'distinct', 'exists:municipios,id'],
            'municipios.*.na_zas' => ['required', 'boolean'],
            'municipios.*.na_zss' => ['required', 'boolean'],
        ];
    }

    public static function validarMunicipios(LaravelValidator $validator, array $municipios): void
    {
        $validator->after(static function (LaravelValidator $validator) use ($municipios): void {
            foreach ($municipios as $indice => $municipio) {
                if (! ($municipio['na_zas'] ?? false) && ! ($municipio['na_zss'] ?? false)) {
                    $validator->errors()->add("municipios.{$indice}.na_zas", 'Informe ZAS, ZSS ou ambas.');
                }
            }
        });
    }

    /** A identificacao pode ser corrigida ate o fim do processo; quem muda fica na timeline. */
    public function identificar(PaeProtocolo $protocolo, IdentificacaoPaeDTO $dados, User $user): void
    {
        $this->gravarIdentificacao($protocolo, static fn (): IdentificacaoPaeDTO => $dados, $user);
    }

    /** @return bool  Se algum campo vazio foi preenchido. */
    public function completarIdentificacao(PaeProtocolo $protocolo, IdentificacaoPaeDTO $sugestao, User $user): bool
    {
        return $this->gravarIdentificacao(
            $protocolo,
            static fn (PaeProtocolo $atual): IdentificacaoPaeDTO => $sugestao->semSobrescrever($atual->only(array_keys($sugestao->toArray()))),
            $user,
        );
    }

    /** @param  Closure(PaeProtocolo): IdentificacaoPaeDTO  $dadosPara  Recebe o protocolo ja travado. */
    private function gravarIdentificacao(PaeProtocolo $protocolo, Closure $dadosPara, User $user): bool
    {
        return DB::transaction(function () use ($protocolo, $dadosPara, $user): bool {
            $locked = TravaProtocolo::tomarAtivo($protocolo);
            if ($locked->status->isTerminal()) {
                throw ValidationException::withMessages(['protocolo' => 'Processo encerrado: a identificação está só para consulta.']);
            }

            $dados = $dadosPara($locked);
            TriagemPae::exigirIdentificacaoMantida($locked, $dados);
            $locked->fill($dados->toArray());
            if (! $locked->isDirty()) {
                return false;
            }

            $locked->fill([
                'empnto_search' => PaeProtocolo::textoDeBusca($dados->empreendedorNome, $dados->barragemNome)
                    ?? PaeProtocolo::textoDeBusca($locked->empreendimento?->empdor?->nome, $locked->empreendimento?->nome),
                'updated_by' => $user->id,
            ])->save();
            TimelinePae::registrar($locked, 'identificacao', 'Identificação do PAE atualizada.', $user);
            $this->workflow->iniciarTriagem($locked, $user);

            return true;
        });
    }

    public function salvarTriagem(PaeProtocolo $protocolo, array $municipios, User $user): void
    {
        $this->validarListaDeMunicipios($municipios);

        DB::transaction(function () use ($protocolo, $municipios, $user): void {
            $locked = TravaProtocolo::tomarAtivo($protocolo);
            if (! $this->naEntrada($locked)) {
                throw ValidationException::withMessages(['protocolo' => 'A triagem só pode ser alterada na entrada do processo.']);
            }

            $this->persistirMunicipios($locked, $municipios, $user);
            $locked->registrarMudancaNaTriagem();
            TimelinePae::registrar($locked, 'admissibilidade_triagem', 'Municípios da ZAS e da ZSS atualizados na triagem.', $user);
            $this->workflow->iniciarTriagem($locked, $user);
        });
    }

    public function salvarMunicipiosLegados(PaeProtocolo $protocolo, array $municipios, User $user): void
    {
        $this->validarListaDeMunicipios($municipios);

        DB::transaction(function () use ($protocolo, $municipios, $user): void {
            $locked = TravaProtocolo::tomarAtivo($protocolo);
            if (! $locked->admissibilidade_legada_sem_triagem
                || $this->naEntrada($locked)) {
                throw ValidationException::withMessages(['protocolo' => 'Use a triagem de entrada para este protocolo.']);
            }

            $this->persistirMunicipios($locked, $municipios, $user);
            $this->comunicacoes->reconciliar($locked);
            TimelinePae::registrar($locked, 'municipios_zas_zss',
                'Municípios ZAS/ZSS do protocolo legado confirmados e comunicações pendentes conciliadas.', $user);
        });
    }

    private function naEntrada(PaeProtocolo $protocolo): bool
    {
        return in_array($protocolo->status, [PaeProtocoloStatus::NOVO, PaeProtocoloStatus::ENTRADA_PROCESSO], true);
    }

    private function validarListaDeMunicipios(array $municipios): void
    {
        $validator = Validator::make(['municipios' => $municipios], self::regrasMunicipios());
        self::validarMunicipios($validator, $municipios);
        $validator->validate();
    }

    private function persistirMunicipios(PaeProtocolo $protocolo, array $municipios, User $user): void
    {
        $municipioIds = [];
        foreach ($municipios as $municipio) {
            $municipioIds[] = (int) $municipio['municipio_id'];
            $protocolo->municipiosImpactados()->updateOrCreate(
                ['municipio_id' => $municipio['municipio_id']],
                [
                    'na_zas' => (bool) $municipio['na_zas'],
                    'na_zss' => (bool) $municipio['na_zss'],
                    'confirmado_por' => $user->id,
                    'confirmado_em' => now(),
                ],
            );
        }
        $this->removerAusentes($protocolo->municipiosImpactados(), 'municipio_id', $municipioIds);
    }

    private function removerAusentes($relacao, string $coluna, array $chaves): void
    {
        if ($chaves === []) {
            $relacao->delete();

            return;
        }

        $relacao->whereNotIn($coluna, $chaves)->delete();
    }

    public static function regrasDecisao(): array
    {
        return [
            'tipo' => ['required', Rule::in(array_keys(PaeAdmissibilidadeDecisao::ROTULOS))],
            'fundamentacao' => ['required', 'string', 'min:10', 'max:10000'],
            'chave_idempotencia' => ['required', 'uuid'],
            'fundamentos' => ['nullable', 'array'],
            'fundamentos.*' => ['integer', 'distinct', Rule::in(PaeFundamentosSumarios::ARTIGOS)],
            'transitorio_confirmado' => ['nullable', 'boolean'],
            'submetido_em' => ['nullable', 'date', 'before_or_equal:today'],
            'notificado_em' => ['nullable', 'date', 'before_or_equal:today'],
            'num_sei' => ['nullable', 'string', 'max:100'],
        ];
    }

    public static function validarDecisaoComplementar(LaravelValidator $validator, array $dados): void
    {
        $validator->after(static function (LaravelValidator $validator) use ($dados): void {
            if (($dados['tipo'] ?? null) === 'reprovado_sumariamente'
                && empty($dados['fundamentos'])) {
                $validator->errors()->add('fundamentos', 'Indique ao menos um fundamento do art. 131.');
            }

            if (($dados['tipo'] ?? null) !== 'correcao_solicitada') {
                return;
            }

            foreach (['submetido_em', 'notificado_em', 'num_sei'] as $campo) {
                if (! is_string($dados[$campo] ?? null) || trim($dados[$campo]) === '') {
                    $validator->errors()->add($campo, 'Campo obrigatório para a correção transitória.');
                }
            }
            if (! filter_var($dados['transitorio_confirmado'] ?? false, FILTER_VALIDATE_BOOL)) {
                $validator->errors()->add('transitorio_confirmado', 'A CEDEC deve confirmar a submissão anterior à publicação da resolução.');
            }
            if (is_string($dados['submetido_em'] ?? null) && is_string($dados['notificado_em'] ?? null)
                && strtotime($dados['submetido_em']) !== false
                && strtotime($dados['notificado_em']) !== false
                && strtotime($dados['submetido_em']) > strtotime($dados['notificado_em'])) {
                $validator->errors()->add('submetido_em', 'A submissão deve anteceder a notificação.');
            }
        });
    }

    public function decidir(PaeProtocolo $protocolo, array $dados, User $user): PaeAdmissibilidadeDecisao
    {
        $validator = Validator::make($dados, self::regrasDecisao());
        self::validarDecisaoComplementar($validator, $dados);
        $validados = $validator->validate();

        return DB::transaction(function () use ($protocolo, $validados, $user): PaeAdmissibilidadeDecisao {
            $locked = TravaProtocolo::tomarAtivo($protocolo);
            $repetida = $locked->decisoesAdmissibilidade()
                ->where('chave_idempotencia', $validados['chave_idempotencia'])->first();
            if ($repetida !== null) {
                return $repetida;
            }

            if ($locked->status !== PaeProtocoloStatus::ENTRADA_PROCESSO) {
                throw ValidationException::withMessages(['protocolo' => 'A decisão só pode ser registrada na entrada do processo.']);
            }
            if (! $locked->exigeAdmissao()) {
                throw ValidationException::withMessages(['protocolo' => 'Protocolo anterior à triagem dispensa a admissão: atribua o analista.']);
            }

            $anexoJ = TriagemPae::avaliacao($locked);
            $impedimentos = TriagemPae::impedimentos($locked, $anexoJ, $validados['tipo'] === 'admitido');
            if ($impedimentos !== []) {
                throw ValidationException::withMessages(['triagem' => implode(' ', array_column($impedimentos, 'mensagem'))]);
            }
            $snapshot = $anexoJ->retrato();

            $fundamentos = array_map('intval', $validados['fundamentos'] ?? []);
            $ultima = $locked->decisoesAdmissibilidade()->first();
            if ($ultima !== null
                && $ultima->tipo === $validados['tipo']
                && $ultima->fundamentacao === $validados['fundamentacao']
                && ($ultima->fundamentos ?? []) === $fundamentos
                && $ultima->checklist_snapshot === $snapshot
                && $ultima->triagem_versao === $locked->admissibilidade_triagem_versao
                && $ultima->submetido_em?->toDateString() === ($validados['submetido_em'] ?? null)
                && $ultima->notificado_em?->toDateString() === ($validados['notificado_em'] ?? null)
                && $ultima->num_sei === ($validados['num_sei'] ?? null)) {
                return $ultima;
            }

            $notificadoEm = $validados['tipo'] === 'correcao_solicitada'
                ? CarbonImmutable::parse($validados['notificado_em']) : null;
            $decisao = PaeAdmissibilidadeDecisao::create([
                'protocolo_id' => $locked->id,
                'tipo' => $validados['tipo'],
                'chave_idempotencia' => $validados['chave_idempotencia'],
                'fundamentacao' => $validados['fundamentacao'],
                'fundamentos' => $fundamentos ?: null,
                'checklist_snapshot' => $snapshot,
                'triagem_versao' => $locked->admissibilidade_triagem_versao,
                'submetido_em' => $validados['submetido_em'] ?? null,
                'transitorio_confirmado' => $validados['tipo'] === 'correcao_solicitada',
                'notificado_em' => $notificadoEm?->toDateString(),
                'prazo_correcao_em' => $notificadoEm?->addDays(30)->toDateString(),
                'num_sei' => $validados['num_sei'] ?? null,
                'decidido_por' => $user->id,
                'decidido_em' => now(),
            ]);

            TimelinePae::registrar($locked, 'admissibilidade_decisao',
                PaeAdmissibilidadeDecisao::ROTULOS[$decisao->tipo].". {$decisao->fundamentacao}", $user);

            if ($decisao->tipo === 'admitido') {
                $this->workflow->conduzirAte($locked, PaeProtocoloStatus::GERENCIAMENTO, $user, "Protocolo admitido; decisão #{$decisao->id}.");
            }

            if ($decisao->tipo === 'reprovado_sumariamente') {
                $this->workflow->transitar($locked, PaeProtocoloStatus::REPROVADO_SUMARIAMENTE, $user,
                    "Reprovação sumária da admissibilidade; decisão #{$decisao->id}.", ContextoTransicao::decisaoAdmissibilidade());
                $this->comunicacoes->abrir($locked, 'reprovacao_sumaria', $decisao->id, $decisao->fundamentacao);
            }

            return $decisao;
        });
    }

    public function resumo(PaeProtocolo $protocolo): array
    {
        $protocolo->load(['municipio:id,nome,uf', 'municipiosImpactados.municipio', 'decisoesAdmissibilidade.decisor']);

        $usuario = auth()->user();
        $podeEditar = (bool) $usuario?->can('pae.protocolos.edit') && AcessoProtocolo::aviso($usuario, $protocolo) === null;
        $naEntrada = $this->naEntrada($protocolo);
        $ativo = ! $protocolo->arquivado;
        $decisaoVigente = $protocolo->decisoesAdmissibilidade->first();
        $aguardaDecisao = $ativo && $naEntrada && $protocolo->exigeAdmissao();
        $impedimentos = $aguardaDecisao ? TriagemPae::impedimentos($protocolo, TriagemPae::avaliacao($protocolo)) : [];

        return [
            'identificacao' => [
                'barragem_nome' => $protocolo->barragem_nome,
                'empreendedor_nome' => $protocolo->empreendedor_nome,
                'municipio_id' => $protocolo->municipio_id,
                'municipio_nome' => $protocolo->municipio?->nome,
                'coord_pae_nome' => $protocolo->coord_pae_nome,
                'coord_pae_email' => $protocolo->coord_pae_email,
            ],
            'municipios' => $protocolo->municipiosImpactados->map(fn ($municipio) => [
                'municipio_id' => $municipio->municipio_id,
                'nome' => $municipio->municipio?->nome,
                'uf' => $municipio->municipio?->uf,
                'na_zas' => $municipio->na_zas,
                'na_zss' => $municipio->na_zss,
            ])->values()->all(),
            'anexo_j' => collect(ProgressoChecklist::doProtocolo($protocolo))->firstWhere('slug', PaeChecklistPasta::SLUG_TRIAGEM),
            'impedimentos' => $impedimentos,
            'aviso' => $aguardaDecisao && $impedimentos === [] ? TriagemPae::AGUARDA_DECISAO : null,
            'decisao_vigente' => $decisaoVigente,
            'correcao_vencida' => $decisaoVigente?->tipo === 'correcao_solicitada'
                && $decisaoVigente->prazo_correcao_em?->isBefore(CarbonImmutable::today()),
            'decisoes' => $protocolo->decisoesAdmissibilidade->values()->all(),
            'fundamentos_disponiveis' => PaeFundamentosSumarios::ROTULOS,
            'legado_sem_triagem' => ! $protocolo->exigeAdmissao(),
            'pode_identificar' => $podeEditar && $ativo && ! $protocolo->status->isTerminal(),
            'pode_editar' => $podeEditar && $ativo && $naEntrada,
            'pode_editar_municipios_legados' => $podeEditar && $ativo && $protocolo->admissibilidade_legada_sem_triagem && ! $naEntrada,
            'pode_decidir' => (bool) $usuario?->can('pae.protocolos.validar')
                && $ativo
                && $protocolo->exigeAdmissao()
                && $protocolo->status === PaeProtocoloStatus::ENTRADA_PROCESSO,
        ];
    }
}
