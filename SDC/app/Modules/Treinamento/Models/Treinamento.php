<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Models;

use App\Models\User;
use App\Modules\Notificacoes\Contracts\Rastreavel;
use App\Modules\Notificacoes\Support\TrilhaDeAcoes;
use App\Modules\Treinamento\Enums\ModoAcesso;
use App\Modules\Treinamento\Enums\PublicoAlvo;
use App\Modules\Treinamento\Enums\SituacaoCurso;
use App\Modules\Treinamento\Enums\StatusExibicaoCurso;
use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Support\ClassificacaoDeOferta;
use App\Modules\Treinamento\Support\VisibilidadeDoCurso;
use App\Support\Database\UsaConexaoDeTreinamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Treinamento extends Model implements Rastreavel
{
    use SoftDeletes, TrilhaDeAcoes, UsaConexaoDeTreinamento;

    /** Rotas que entregam a imagem de capa: uma por escopo (servidor e cidadao). */
    public const ROTA_CAPA_SDC = 'treinamentos.capa';

    public const ROTA_CAPA_PORTAL = 'portal.treinamento.capa';

    protected $table = 'treinamento.treinamentos';

    protected $fillable = [
        'titulo',
        'descricao',
        'carga_horaria',
        'tipo',
        'modalidade',
        'pasta_id',
        'publico_alvo',
        'inscricao_aprovacao_automatica',
        'status',
        'instrutor',
        'local',
        'municipio_id',
        'curso_id',
        'versao',
        'versao_origem_id',
        'versao_notas',
        'data_inicio',
        'data_fim',
        'hora_inicio',
        'numero_vagas',
        'percentual_frequencia_minimo',
        'created_by',
        'link_publico_slug',
        'publicado_em',
        'presenca_liberada',
        'presenca_liberada_em',
        'presenca_liberada_por',
        'presenca_autoconfirmavel',
        'finalizado_em',
        'com_tutoria',
    ];

    protected $casts = [
        'tipo' => TipoTreinamento::class,
        'modalidade' => ModalidadeTreinamento::class,
        'publico_alvo' => PublicoAlvo::class,
        'inscricao_aprovacao_automatica' => 'boolean',
        'status' => StatusTreinamento::class,
        'situacao' => SituacaoCurso::class,
        'situacao_alterada_em' => 'datetime',
        'encerrado_em' => 'datetime',
        'encerrado_por' => 'integer',
        'municipio_id' => 'integer',
        'curso_id' => 'integer',
        'pasta_id' => 'integer',
        'versao' => 'integer',
        'versao_origem_id' => 'integer',
        'data_inicio' => 'date',
        'data_fim' => 'date',
        'percentual_frequencia_minimo' => 'decimal:2',
        'presenca_liberada' => 'boolean',
        'presenca_autoconfirmavel' => 'boolean',
        'publicado_em' => 'datetime',
        'presenca_liberada_em' => 'datetime',
        'finalizado_em' => 'datetime',
        'com_tutoria' => 'boolean',
        'modo_acesso' => ModoAcesso::class,
    ];

    // vagas_disponiveis e total_inscricoes sao accessors sob demanda (os Resources os
    // leem direto): ficam fora de $appends para nao custar um count por linha em
    // qualquer serializacao do model. Em listas, use withCount('inscricoes', 'inscricoesAprovadas').

    // Relationships

    /** Curso do catalogo ao qual esta turma pertence (NULL = ainda nao vinculada). */
    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class, 'curso_id');
    }

    /** Versao da qual esta foi copiada (NULL na primeira versao do curso). */
    public function versaoOrigem(): BelongsTo
    {
        return $this->belongsTo(self::class, 'versao_origem_id');
    }

    /** Rotulo de exibicao da versao ("v2.0"). */
    public function rotuloDeVersao(): string
    {
        return "v{$this->versao}.0";
    }

    public function modulos(): HasMany
    {
        return $this->hasMany(Modulo::class)->orderBy('ordem');
    }

    public function professores(): HasMany
    {
        return $this->hasMany(TreinamentoProfessor::class);
    }

    public function inscricoes(): HasMany
    {
        return $this->hasMany(Inscricao::class);
    }

    public function inscricoesAprovadas(): HasMany
    {
        return $this->hasMany(Inscricao::class)->where('status', 'APROVADA');
    }

    public function certificados(): HasMany
    {
        return $this->hasMany(Certificado::class);
    }

    public function avaliacoes(): HasMany
    {
        return $this->hasMany(AvaliacaoCurso::class);
    }

    public function cronogramas(): HasMany
    {
        return $this->hasMany(CursoCronograma::class)->orderBy('inicio');
    }

    /** Turmas da versao (a padrao e as extras), com o inverso ja resolvido; canceladas inclusas. */
    public function turmas(): HasMany
    {
        return $this->hasMany(Turma::class)->naOrdem()->chaperone();
    }

    /** Turma padrao: espelha data_inicio, data_fim e numero_vagas deste treinamento (gatilho do banco). */
    public function turmaPadrao(): HasOne
    {
        return $this->hasOne(Turma::class)->where('padrao', true);
    }

    /** Historico do fluxo do curso, do mais recente para o mais antigo. */
    public function eventos(): HasMany
    {
        return $this->hasMany(CursoEvento::class)->orderByDesc('id');
    }

    /** CPFs liberados no modo LISTA_VIP. */
    public function listaVip(): HasMany
    {
        return $this->hasMany(ListaVip::class);
    }

    /** COMPDECs (municipios) liberadas no modo COMPDECS. */
    public function compdecsDeAcesso(): HasMany
    {
        return $this->hasMany(TreinamentoCompdec::class);
    }

    /** REDECs liberadas no modo REDECS. */
    public function redecsDeAcesso(): HasMany
    {
        return $this->hasMany(TreinamentoRedec::class);
    }

    /** Pasta das vitrines em que a turma aparece. */
    public function pasta(): BelongsTo
    {
        return $this->belongsTo(Pasta::class, 'pasta_id');
    }

    /** Turma sem pasta escolhida (comando, seeder) cai na pasta padrao do tipo e da modalidade. */
    protected static function booted(): void
    {
        static::creating(function (self $turma): void {
            $turma->pasta_id ??= Pasta::query()
                ->where('chave', ClassificacaoDeOferta::chavePadrao($turma->tipo, $turma->modalidade, (bool) $turma->com_tutoria))
                ->value('id');
        });

        // Prazo estendido reabre o curso que a data tinha encerrado (encerrado_por NULL); o
        // encerramento do gestor (concluir, cancelar) nao volta.
        static::saving(function (self $curso): void {
            if ($curso->isDirty('data_fim') && $curso->encerrado_em !== null && $curso->encerrado_por === null
                && ! ($curso->status?->encerraOCurso() ?? false) && ! $curso->prazoVencido()) {
                $curso->encerrado_em = null;
            }
        });
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function presencaLiberadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'presenca_liberada_por');
    }

    // Business Logic

    public function podeReceberInscricao(): bool
    {
        return $this->situacaoEfetiva()->recebeInscricao() && $this->aceitaInscricaoAlemDaSituacao();
    }

    /**
     * Status e vagas permitem inscricao, sem considerar pausa: e o que o
     * catalogo usa para listar um curso pausado como "Pausado" em vez de
     * esconde-lo.
     */
    public function aceitaInscricaoAlemDaSituacao(): bool
    {
        return $this->status->podeReceberInscricoes() && $this->turmasParaInscricao()->isNotEmpty();
    }

    /** Em tutoria a versao tem varias turmas (ClassificacaoDeOferta); nas demais a turma e unica. */
    public function admiteVariasTurmas(): bool
    {
        return ClassificacaoDeOferta::admiteVariasTurmas($this->tipo, $this->modalidade, (bool) $this->com_tutoria);
    }

    /**
     * Turmas nao canceladas. Carrega a relacao uma vez, com a contagem de aprovadas
     * (loadMissing: lista carregada por comTurmas() nao consulta de novo).
     *
     * @return Collection<int, Turma>
     */
    public function turmasAtivas(): Collection
    {
        $this->loadMissing(['turmas' => fn ($query) => $query->withCount('inscricoesAprovadas')]);

        return $this->turmas->filter(fn (Turma $turma) => ! $turma->estaCancelada())->values();
    }

    /**
     * Turmas que recebem inscricao agora (periodo aberto e com vaga).
     *
     * @return Collection<int, Turma>
     */
    public function turmasParaInscricao(?\Carbon\CarbonInterface $agora = null): Collection
    {
        return $this->turmasAtivas()->filter(fn (Turma $turma) => $turma->recebeInscricao($agora))->values();
    }

    /** Soma das vagas das turmas ativas; null quando alguma e ilimitada. */
    public function vagasDaOferta(): ?int
    {
        $ativas = $this->turmasAtivas();

        return $ativas->contains(fn (Turma $turma) => $turma->vagas === null)
            ? null
            : (int) $ativas->sum('vagas');
    }

    public function isEad(): bool
    {
        return $this->modalidade === ModalidadeTreinamento::EAD;
    }

    /**
     * RN13 - ponto unico de decisao do controle de presenca. Vale para
     * presencial, semi-presencial, online (ao vivo) e qualquer evento; o EAD
     * nao tem (o progresso da trilha ja valida a participacao).
     */
    public function usaControleDePresenca(): bool
    {
        return ! $this->isEad() || ($this->tipo?->ehEvento() ?? false);
    }

    /**
     * O curso abre a area do curso (Conteudo e a Gestao da area). No EAD a grade e a trilha da
     * sala; nas modalidades com chamada as pastas sao as aulas que a chamada lista e a
     * frequencia conta (sem pasta nao ha presenca, frequencia nem certificado). Provas,
     * correcoes, previa, capa e o publicar do conteudo seguem so do EAD (isEad).
     */
    public function temAreaDoCurso(): bool
    {
        return $this->isEad() || $this->usaControleDePresenca();
    }

    /**
     * Capacitacao livre e "direto": a inscricao e aprovada na hora, qualquer que
     * seja a opcao gravada. Em tutoria, presencial e eventos vale a opcao do curso.
     * Na lista VIP estar na lista ja e o aval do gestor: aprova na hora. Reinscricao,
     * vagas, periodo e situacao continuam sendo checados no InscricaoService.
     */
    public function aprovaInscricaoNaHora(): bool
    {
        return ClassificacaoDeOferta::ehLivre($this->tipo, $this->modalidade, (bool) $this->com_tutoria)
            || $this->modo_acesso === ModoAcesso::LISTA_VIP
            || (bool) $this->inscricao_aprovacao_automatica;
    }

    /** Se o curso ainda pode ser cancelado: mesma regra da transicao de status (StatusTreinamento). */
    public function podeSerCancelado(): bool
    {
        return $this->status->canTransitionTo(StatusTreinamento::CANCELADO);
    }

    /**
     * Status que a tela do gestor mostra, derivado de status + publicacao.
     * Nao ha coluna para ele; a precedencia esta documentada no enum.
     * A situacao (Pausado/Desativado) e ortogonal e vem de situacaoEfetiva().
     */
    public function statusDeExibicao(): StatusExibicaoCurso
    {
        // "Publicado" usa a mesma definicao do resto do modulo (estaPublicado:
        // slug + publicado_em), para nao haver duas nocoes de publicado.
        return StatusExibicaoCurso::derivar($this->status, $this->estaPublicado());
    }

    /**
     * Inscricao encerrada pelas datas: toda turma ativa ja encerrou (sem turma
     * ativa tambem). Inscricao antes do inicio e antecipada e sempre foi permitida.
     */
    public function encerrouInscricoes(?\Carbon\CarbonInterface $agora = null): bool
    {
        return $this->turmasAtivas()->every(fn (Turma $turma) => $turma->inscricoesEncerradas($agora));
    }

    /** Nenhuma turma ativa tem vaga. */
    public function estaCheio(): bool
    {
        return ! $this->turmasAtivas()->contains(fn (Turma $turma) => $turma->temVaga());
    }

    /** Linhas anteriores a coluna (ou lidas sem ela) contam como ATIVO. */
    public function situacaoEfetiva(): SituacaoCurso
    {
        return $this->situacao ?? SituacaoCurso::ATIVO;
    }

    /**
     * A data de fim ja passou (o ultimo dia ainda conta como aberto). Em tutoria a data de fim e a
     * da turma padrao, mas uma turma extra pode terminar depois: o curso so vence quando a ultima
     * turma ativa terminar (o agendador usa a mesma regra em SQL: Turma::scopeEmAndamentoEm).
     */
    public function prazoVencido(): bool
    {
        if ($this->data_fim === null || ! $this->data_fim->lt(today())) {
            return false;
        }

        return ! $this->admiteVariasTurmas()
            || $this->turmasAtivas()->every(fn (Turma $turma) => $turma->aulasTerminaram());
    }

    /**
     * Encerrado para o aluno: pelo gestor (concluir, cancelar) ou pela data de fim. A data vale na
     * hora; o agendador (treinamento:encerrar-vencidos) grava encerrado_em para o historico.
     */
    public function estaEncerrado(): bool
    {
        return $this->encerrado_em !== null || $this->prazoVencido();
    }

    /**
     * O curso nao recebe mais alunos: concluido ou cancelado, encerrado (pelo gestor ou pela data) ou
     * desativado. A pausa fica de fora: e temporaria, e o aprovado entra quando o curso voltar.
     */
    public function fechadoParaNovosAlunos(): bool
    {
        return ($this->status?->encerraOCurso() ?? false)
            || $this->estaEncerrado()
            || $this->situacaoEfetiva() === SituacaoCurso::DESATIVADO;
    }

    /** Por que o aluno esta fora da sala agora (pausa, desativacao, encerramento); null = pode usar. */
    public function bloqueioDoAluno(): ?string
    {
        return $this->situacaoEfetiva()->mensagemDeBloqueio()
            ?? ($this->estaEncerrado() ? 'Curso encerrado.' : null);
    }

    /**
     * Ponto unico de "o aluno pode usar este curso agora" (sala, itens,
     * arquivos, progresso, entregas, prova e video, nos dois escopos).
     */
    public function alunoAcessaAgora(): bool
    {
        return $this->isEad() && $this->estaPublicado() && $this->bloqueioDoAluno() === null;
    }

    /**
     * Encerramento pelo gestor (concluir, cancelar). Update direto: nao dispara a trilha do model e
     * so troca um encerramento pela data (sem autor), nunca o de outro gestor.
     */
    public function registrarEncerramento(?int $por): void
    {
        self::query()->whereKey($this->getKey())
            ->where(fn ($q) => $q->whereNull('encerrado_em')->orWhereNull('encerrado_por'))
            ->update(['encerrado_em' => now(), 'encerrado_por' => $por]);
        $this->refresh();
    }

    /**
     * Endereco da capa, ou null quando o curso nao tem imagem propria (so curso
     * EAD tem capa). O carimbo vem do proprio arquivo: muda a cada troca, mesmo
     * duas no mesmo segundo, e editar o curso nao invalida o cache da imagem.
     */
    public function capaUrl(string $rota = self::ROTA_CAPA_SDC): ?string
    {
        if ($this->capa_path === null || ! $this->isEad()) {
            return null;
        }

        return route($rota, ['treinamento' => $this->id, 'v' => substr(md5($this->capa_path), 0, 12)]);
    }

    /**
     * Ponto unico de quais cursos tem a avaliacao como etapa final obrigatoria:
     * sem ela a inscricao nao conclui (ConclusaoService::registrar) e, por
     * consequencia, nao recebe certificado. Vale para todos os modalidades: no EAD a
     * avaliacao e a ultima etapa da trilha na sala de aula; nos eventos
     * (presencial/online/semi), que nao tem sala, ela aparece em "Minhas
     * inscricoes" (cidadao) e "Meus cursos" (servidor).
     */
    public function exigeAvaliacaoParaConcluir(): bool
    {
        return true;
    }

    public function estaPublicado(): bool
    {
        return $this->link_publico_slug !== null && $this->publicado_em !== null;
    }

    /**
     * Torna o treinamento visivel no catalogo do Portal do Cidadao. Gera o
     * slug publico se ainda nao existir (nao regenera se ja estiver publicado).
     */
    public function publicarNoPortal(): void
    {
        $this->update([
            'link_publico_slug' => $this->link_publico_slug ?? (Str::slug($this->titulo) . '-' . Str::lower(Str::random(6))),
            'publicado_em' => $this->publicado_em ?? now(),
        ]);
    }

    public function liberarPresenca(User $por): void
    {
        $this->update([
            'presenca_liberada' => true,
            'presenca_liberada_em' => now(),
            'presenca_liberada_por' => $por->id,
        ]);
    }

    public function bloquearPresenca(): void
    {
        $this->update(['presenca_liberada' => false]);
    }

    public function finalizar(?int $por = null): void
    {
        $this->update([
            'status' => StatusTreinamento::CONCLUIDO,
            'finalizado_em' => now(),
        ]);
        $this->registrarEncerramento($por);
    }

    // Accessors

    /** Soma do que cada turma ativa ainda tem; null quando alguma e ilimitada. */
    public function getVagasDisponiveisAttribute(): ?int
    {
        $restantes = $this->turmasAtivas()->map(fn (Turma $turma) => $turma->vagasRestantes());

        return $restantes->contains(fn ($valor) => $valor === null) ? null : (int) $restantes->sum();
    }

    public function getTotalInscricoesAttribute(): int
    {
        return $this->contagemPreCarregada('inscricoes_count') ?? $this->inscricoes()->count();
    }

    /** Aprovadas: usa o withCount('inscricoesAprovadas') quando veio na consulta; senao conta. */
    public function totalDeInscricoesAprovadas(): int
    {
        return $this->contagemPreCarregada('inscricoes_aprovadas_count') ?? $this->inscricoesAprovadas()->count();
    }

    private function contagemPreCarregada(string $atributo): ?int
    {
        return array_key_exists($atributo, $this->attributes) ? (int) $this->attributes[$atributo] : null;
    }

    // Scopes

    /**
     * Busca por texto sem diferenciar caixa (ILIKE do Postgres), escapando % e _ e
     * a barra do termo para valerem como letras comuns. Casa em QUALQUER coluna.
     *
     * @param  list<string>  $colunas
     */
    public function scopeBuscarTexto($query, string $termo, array $colunas)
    {
        $padrao = '%'.addcslashes($termo, '\\%_').'%';

        return $query->where(function ($q) use ($colunas, $padrao) {
            foreach ($colunas as $coluna) {
                $q->orWhere($coluna, 'ilike', $padrao);
            }
        });
    }

    public function scopePorStatus($query, StatusTreinamento $status)
    {
        return $query->where('status', $status->value);
    }

    public function scopeEmAndamento($query)
    {
        return $query->where('status', StatusTreinamento::EM_ANDAMENTO->value);
    }

    public function scopeConcluidos($query)
    {
        return $query->where('status', StatusTreinamento::CONCLUIDO->value);
    }

    public function scopeParaPublico($query, PublicoAlvo $publico)
    {
        return $query->where('publico_alvo', $publico->value);
    }

    /** Regra unica de visibilidade (modo de acesso, REDEC e lista VIP); ver VisibilidadeDoCurso. */
    public function scopeVisivelPara($query, ?Model $pessoa, ?PublicoAlvo $publico = null)
    {
        return VisibilidadeDoCurso::restringir($query, $pessoa, $publico);
    }

    public function scopeDaPasta($query, Pasta $pasta)
    {
        return $query->where('pasta_id', $pasta->getKey());
    }

    public function scopePublicado($query)
    {
        return $query->whereNotNull('link_publico_slug')->whereNotNull('publicado_em');
    }

    /**
     * Versao vigente do curso: nenhuma outra versao EAD publicada (e nao excluida) do
     * mesmo curso do catalogo tem numero maior. Sem curso do catalogo, a turma e a
     * unica versao e portanto vigente.
     */
    public function scopeVigente($query)
    {
        $tabela = $this->getTable();

        return $query->where(function ($q) use ($tabela) {
            // Versao e coisa de EAD: turma presencial do mesmo curso do catalogo nunca e substituida.
            $q->where("{$tabela}.modalidade", '<>', ModalidadeTreinamento::EAD->value)
                ->orWhereNull("{$tabela}.curso_id")
                ->orWhereNotExists(function ($sub) use ($tabela) {
                    $sub->selectRaw('1')
                        ->from("{$tabela} as posterior")
                        ->whereColumn('posterior.curso_id', "{$tabela}.curso_id")
                        ->whereColumn('posterior.versao', '>', "{$tabela}.versao")
                        ->where('posterior.modalidade', ModalidadeTreinamento::EAD->value)
                        ->whereNotNull('posterior.publicado_em')
                        ->whereNull('posterior.deleted_at');
                });
        });
    }

    public function eVigente(): bool
    {
        return self::query()->whereKey($this->getKey())->vigente()->exists();
    }

    /** A lista VIP nao barra a inscricao da pessoa (regra em VisibilidadeDoCurso). */
    public function scopeInscritivelPor($query, ?Model $pessoa)
    {
        return VisibilidadeDoCurso::restringirAInscritiveis($query, $pessoa);
    }

    /**
     * Turmas (com a contagem de aprovadas de cada uma) em uma consulta para a lista
     * toda: vaga e periodo saem das turmas, nunca de uma consulta por linha.
     */
    public function scopeComTurmas($query)
    {
        return $query->with(['turmas' => fn ($turmas) => $turmas->withCount('inscricoesAprovadas')]);
    }

    /** Publicado e nao desativado: o que os catalogos (interno e portal) listam. */
    public function scopeNoCatalogo($query)
    {
        return $query->publicado()->vigente()->whereIn('situacao', SituacaoCurso::valoresNoCatalogo())->comTurmas();
    }

    /** Cursos que ainda podem concluir alunos e emitir certificado. */
    public function scopeAtivo($query)
    {
        return $query->where('situacao', SituacaoCurso::ATIVO->value);
    }

    // ─── Trilha de acoes (notificacao ao dono) ──────────────────────────────

    public function moduloNotificacao(): string
    {
        return 'treinamento';
    }

    public function rotuloProtocolo(): string
    {
        $titulo = trim((string) $this->titulo);

        return $titulo === ''
            ? 'Treinamento #'.$this->getKey()
            : 'Treinamento "'.$titulo.'"';
    }

    /**
     * @return list<int>
     */
    public function donosNotificacao(): array
    {
        $ids = $this->professores()->pluck('user_id')->map(fn ($id) => (int) $id);

        if ($this->created_by !== null) {
            $ids->prepend((int) $this->created_by);
        }

        return $ids->unique()->values()->all();
    }

    public function urlNotificacao(): ?string
    {
        return '/treinamentos/'.$this->getKey();
    }

    public function campoSituacao(): ?string
    {
        return 'status';
    }

    public function rotuloSituacao(): ?string
    {
        return $this->status instanceof StatusTreinamento ? $this->status->getLabel() : null;
    }

    public function tipoSituacaoNotificacao(): ?string
    {
        return match ($this->status) {
            StatusTreinamento::CONCLUIDO => 'success',
            StatusTreinamento::CANCELADO => 'warning',
            default => 'info',
        };
    }
}
