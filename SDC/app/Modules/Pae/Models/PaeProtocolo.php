<?php

declare(strict_types=1);

namespace App\Modules\Pae\Models;

use App\Modules\Notificacoes\Contracts\Rastreavel;
use App\Modules\Notificacoes\Support\TrilhaDeAcoes;
use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Support\AcessoProtocolo;
use App\Modules\Pae\Support\PrazoAnalise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Municipio;
use App\Models\User;

class PaeProtocolo extends Model implements Rastreavel
{
    use HasFactory, SoftDeletes, TrilhaDeAcoes;

    protected $table = 'pae_protocolos';

    protected $fillable = [
        'sigibar',
        'num_protocolo',
        'status',
        'situacao',
        'analista_atual_id',
        'user_id',
        'created_by',
        'updated_by',
        'pae_empnto_id',
        'protocolo_origem_id',
        'arquivado',
        'sei_numero',
        'dt_entrada',
        'limite_analise',
        'ccpae_venc',
        'ccpae',
        'obs',
        'empnto_search',
        'barragem_nome',
        'empreendedor_nome',
        'municipio_id',
        'coord_pae_nome',
        'coord_pae_email',
        'coord_mun_def_civ',
        'metodo_construtivo',
        'num_zas',
        'nivel_emergencia',
        'dt_notificacao_feam',
        'dt_notificacao_feam_estimada',
        'ciclos_esgotados_em',
        'admissibilidade_legada_sem_triagem',
        'admissibilidade_triagem_versao',
    ];

    protected $casts = [
        'status' => PaeProtocoloStatus::class,
        'arquivado' => 'boolean',
        'dt_entrada' => 'date',
        'limite_analise' => 'date',
        'ccpae_venc' => 'date',
        'dt_notificacao_feam' => 'date',
        'dt_notificacao_feam_estimada' => 'boolean',
        'ciclos_esgotados_em' => 'date',
        'admissibilidade_legada_sem_triagem' => 'boolean',
        'admissibilidade_triagem_versao' => 'integer',
        'num_zas' => 'integer',
        'nivel_emergencia' => 'integer',
    ];

    protected static function newFactory()
    {
        return \Database\Factories\Pae\PaeProtocoloFactory::new();
    }

    public function analistaAtual(): BelongsTo
    {
        return $this->belongsTo(User::class, 'analista_atual_id');
    }

    public function empreendimento(): BelongsTo
    {
        return $this->belongsTo(PaeEmpnto::class, 'pae_empnto_id');
    }

    /** Municipio onde fica a barragem; os atingidos sao municipiosImpactados. */
    public function municipio(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function origem(): BelongsTo
    {
        return $this->belongsTo(self::class, 'protocolo_origem_id');
    }

    public function versoes(): HasMany
    {
        return $this->hasMany(self::class, 'protocolo_origem_id');
    }

    public function tramitacoes(): HasMany
    {
        return $this->hasMany(PaeTramitacao::class, 'protocolo_id')->orderBy('dt_status', 'desc');
    }

    public function timeline(): HasMany
    {
        return $this->hasMany(PaeTimeline::class, 'protocolo_id')->orderBy('created_at', 'asc');
    }

    public function analise(): HasOne
    {
        return $this->hasOne(PaeAnalise::class, 'pae_protocolo_id');
    }

    public function ccpaes(): HasMany
    {
        return $this->hasMany(PaeCcpae::class, 'protocolo_id')->orderBy('id');
    }

    public function ccpaeVigente(): HasOne
    {
        return $this->hasOne(PaeCcpae::class, 'protocolo_id')->latestOfMany('id');
    }

    public function anexos(): HasMany
    {
        return $this->hasMany(PaeAnexo::class, 'protocolo_id');
    }

    /**
     * {paeAnexo} nas rotas so encontra anexo deste protocolo. O nome nao pode ser
     * {anexo}: o PMDA registra esse parametro globalmente para o anexo do COMPDEC.
     */
    protected function childRouteBindingRelationshipName($childType)
    {
        return $childType === 'paeAnexo' ? 'anexos' : parent::childRouteBindingRelationshipName($childType);
    }

    public function municipiosImpactados(): HasMany
    {
        return $this->hasMany(PaeMunicipioImpactado::class, 'protocolo_id');
    }

    public function checklistRespostas(): HasMany
    {
        return $this->hasMany(PaeChecklistResposta::class, 'protocolo_id');
    }

    public function decisoesAdmissibilidade(): HasMany
    {
        return $this->hasMany(PaeAdmissibilidadeDecisao::class, 'protocolo_id')->orderByDesc('id');
    }

    public function decisaoAdmissibilidadeVigente(): HasOne
    {
        return $this->hasOne(PaeAdmissibilidadeDecisao::class, 'protocolo_id')->latestOfMany('id');
    }

    public function comunicacoes(): HasMany
    {
        return $this->hasMany(PaeComunicacao::class, 'protocolo_id')->orderByDesc('id');
    }

    public function validarTransicaoStatus(PaeProtocoloStatus $novo): bool
    {
        return $this->status->canTransitionTo($novo);
    }

    /**
     * Passa pela decisao de admissibilidade da CEDEC. So e dispensado o protocolo
     * anterior a triagem que nunca recebeu decisao nenhuma.
     */
    public function exigeAdmissao(): bool
    {
        return ! $this->admissibilidade_legada_sem_triagem || $this->decisaoAdmissibilidadeVigente !== null;
    }

    /** Ainda na entrada, sem a admissao que libera a atribuicao. */
    public function aguardaAdmissao(): bool
    {
        return ! $this->arquivado && $this->status->emTriagem() && $this->exigeAdmissao();
    }

    /** Depois da admissao e ate o fim da analise; dispensado dela, desde a entrada. */
    public function aceitaAtribuicao(): bool
    {
        return ! $this->arquivado
            && ($this->status->isAssignableStatus() || ($this->status->ehEntrada() && ! $this->exigeAdmissao()));
    }

    /**
     * A decisao vale para a triagem que a CEDEC viu: mudou a triagem, sobe a
     * versao e a admissao anterior deixa de servir (guard ExigeAdmissibilidade).
     * Protocolo anterior a triagem segue dispensado dela.
     */
    public function registrarMudancaNaTriagem(): void
    {
        if (! $this->admissibilidade_legada_sem_triagem) {
            $this->increment('admissibilidade_triagem_versao');
        }
    }

    /** "Empreendedor - Barragem": alimenta a busca da listagem e a busca global. */
    public static function textoDeBusca(?string $empreendedor, ?string $barragem): ?string
    {
        $texto = implode(' - ', array_filter([$empreendedor, $barragem]));

        return $texto === '' ? null : mb_substr($texto, 0, 255);
    }

    public function scopeAtivo($query)
    {
        return $query->where('arquivado', false);
    }

    /**
     * Versoes que a devolutiva abriu para continuar o processo de outra (ProcessoPae):
     * tem origem, nasceram no sistema novo (nunca legadas), nunca passaram pela triagem
     * e nao tem decisao de admissibilidade propria, porque herdam a da versao de que
     * vieram. A relacionada a mao nasce na triagem e ganha a sua decisao, e a versao
     * importada do sistema antigo e legada: cada uma e outro processo.
     */
    public function scopeContinuacoes(Builder $query): void
    {
        $query->whereNotNull('protocolo_origem_id')
            ->where('admissibilidade_legada_sem_triagem', false)
            ->whereNotIn('status', PaeProtocoloStatus::valoresDaEntrada())
            ->whereDoesntHave('decisoesAdmissibilidade');
    }

    /** O que a pessoa enxerga na lista (AcessoProtocolo): tudo, ou os seus e, se ela atribui, os que esperam analista. */
    public function scopeVisiveisPara($query, User $user)
    {
        if (AcessoProtocolo::veTodos($user)) {
            return $query;
        }

        return $query->where(static function ($consulta) use ($user): void {
            $consulta->whereAny(['analista_atual_id', 'created_by', 'user_id'], '=', $user->id);
            if ($user->can('pae.protocolos.atribuir')) {
                $consulta->orWhereNull('analista_atual_id');
            }
        });
    }

    public function scopePorStatus($query, PaeProtocoloStatus $status)
    {
        return $query->where('status', $status->value);
    }

    /** Prazo de analise (Art. 9) expirado em protocolo cuja analise nao terminou. */
    public function scopeVencidos($query)
    {
        return $query->whereNotNull('limite_analise')
            ->where('limite_analise', '<', now()->toDateString())
            ->whereNotIn('status', array_map(
                fn (PaeProtocoloStatus $s): string => $s->value,
                PrazoAnalise::STATUS_ENCERRADOS,
            ));
    }

    public function getAnaliseStatusAttribute(): ?string
    {
        $concluida = in_array($this->status, [
            PaeProtocoloStatus::APROVADO,
            PaeProtocoloStatus::REPROVADO,
            PaeProtocoloStatus::CCPAE,
            PaeProtocoloStatus::ATIVO_3_ANOS,
            PaeProtocoloStatus::REVOGADO,
        ], true);

        if ($concluida) {
            return 'concluida';
        }

        $emAndamento = $this->analista_atual_id
            && in_array($this->status, [
                PaeProtocoloStatus::NOTIFICACAO,
                PaeProtocoloStatus::ANALISE,
            ], true);

        return $emAndamento ? 'em_andamento' : null;
    }

    // ─── Trilha de acoes (notificacao ao dono) ──────────────────────────────

    public function moduloNotificacao(): string
    {
        return 'pae';
    }

    public function rotuloProtocolo(): string
    {
        $numero = trim((string) $this->num_protocolo);

        return $numero === ''
            ? 'Protocolo PAE de '.($this->created_at?->format('d/m/Y') ?? 'data nao informada')
            : 'Protocolo PAE '.$numero;
    }

    /**
     * @return list<int>
     */
    public function donosNotificacao(): array
    {
        // created_by e user_id costumam apontar para a mesma pessoa; o analista atual e
        // o responsavel do momento. O servico deduplica e remove quem fez a acao.
        return array_values(array_filter(array_map(
            fn ($id): ?int => $id === null ? null : (int) $id,
            [$this->created_by, $this->user_id, $this->analista_atual_id],
        ), fn (?int $id): bool => $id !== null));
    }

    /**
     * pae.index (GET /pae/protocolo) recebe o protocolo pela query e leva a pasta certa.
     * O endereco fica gravado nos avisos ja entregues, entao nao muda.
     */
    public function urlNotificacao(): ?string
    {
        return '/pae/protocolo?protocolo_id='.$this->getKey();
    }

    /**
     * Null de proposito: mudanca de status do protocolo PAE ja e avisada pelos gatilhos
     * do modulo via PaeAvisoInbox. Declarar 'status' aqui duplicaria o card.
     */
    public function campoSituacao(): ?string
    {
        return null;
    }

    /**
     * @return list<string>
     */
    public function camposIgnoradosNaTrilha(): array
    {
        return array_merge($this->camposBaseIgnoradosNaTrilha(), [
            // Status e atribuicao tem aviso proprio no modulo (ver campoSituacao).
            'status',
            'analista_atual_id',
            // Coluna de apoio a busca, alimentada pelo sistema.
            'empnto_search',
            // Calculadas pelo sistema (PaePrazoService e comando diario).
            'limite_analise',
            'ciclos_esgotados_em',
        ]);
    }
}
