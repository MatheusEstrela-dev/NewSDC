<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Models;

use App\Modules\Treinamento\Enums\SituacaoTurma;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Observers\CursoTempoRealObserver;
use App\Modules\Treinamento\Support\ClassificacaoDeOferta;
use App\Support\Database\UsaConexaoDeTreinamento;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Turma de uma versao do curso (Curso > Versao > Turma): periodo de inscricao,
 * periodo das aulas, vagas e cronograma proprios. Toda versao tem uma turma
 * PADRAO que espelha data_inicio, data_fim e numero_vagas do treinamento
 * (gatilho do banco); no EAD a versao pode ter turmas extras.
 *
 * Aqui ficam as regras de data e da pausa. Os comandos (criar, prorrogar, pausar,
 * retomar, cancelar, mover) sao do TurmaService.
 */
#[ObservedBy([CursoTempoRealObserver::class])]
class Turma extends Model
{
    use UsaConexaoDeTreinamento;

    protected $table = 'treinamento.turmas';

    protected $fillable = [
        'treinamento_id',
        'nome',
        'padrao',
        'inscricoes_inicio',
        'inscricoes_fim',
        'aulas_inicio',
        'aulas_fim',
        'vagas',
        'created_by',
    ];

    // cancelada_em, cancelada_por e cancelamento_motivo ficam fora do fillable: so o
    // TurmaService::cancelar grava, com forceFill. pausada_em e pausada_por idem, com
    // TurmaService::pausar e retomar.

    protected $casts = [
        'treinamento_id' => 'integer',
        'padrao' => 'boolean',
        'inscricoes_inicio' => 'date',
        'inscricoes_fim' => 'date',
        'aulas_inicio' => 'date',
        'aulas_fim' => 'date',
        'vagas' => 'integer',
        'cancelada_em' => 'datetime',
        'cancelada_por' => 'integer',
        'pausada_em' => 'datetime',
        'pausada_por' => 'integer',
        'created_by' => 'integer',
    ];

    // Relationships

    public function treinamento(): BelongsTo
    {
        return $this->belongsTo(Treinamento::class);
    }

    public function inscricoes(): HasMany
    {
        return $this->hasMany(Inscricao::class, 'turma_id');
    }

    public function inscricoesAprovadas(): HasMany
    {
        return $this->hasMany(Inscricao::class, 'turma_id')->where('status', StatusInscricao::APROVADA->value);
    }

    public function cronogramas(): HasMany
    {
        return $this->hasMany(CursoCronograma::class, 'turma_id');
    }

    // Scopes

    public function scopeAtivas(Builder $query): Builder
    {
        return $query->whereNull('cancelada_em');
    }

    /** Aulas mais cedo primeiro, as sem data por ultimo; empate pelo id. */
    public function scopeNaOrdem(Builder $query): Builder
    {
        return $query->orderByRaw('aulas_inicio IS NULL')->orderBy('aulas_inicio')->orderBy('id');
    }

    // Business Logic

    public function estaCancelada(): bool
    {
        return $this->cancelada_em !== null;
    }

    /** Pausa e do gestor e reversivel: sem inscricao nova e com a sala fechada ate retomar. */
    public function estaPausada(): bool
    {
        return $this->pausada_em !== null;
    }

    /**
     * So pausa antes de as aulas comecarem pela data: depois disso o aluno ja esta na sala.
     * Turma padrao sem inicio abre na hora, entao nunca pausa. Turma extra ainda sem datas ja
     * esta fechada (aguardaDatas): nao ha o que pausar.
     */
    public function podeSerPausada(?CarbonInterface $agora = null): bool
    {
        return ! $this->estaCancelada() && ! $this->estaPausada() && ! $this->aguardaDatas()
            && ! $this->chegouOInicioDasAulas($agora);
    }

    /**
     * Turma extra criada sem as datas das aulas (o gestor ainda nao as tem): nao recebe
     * inscricao e a sala nao abre ate as datas chegarem, senao abriria na hora, em paralelo
     * com a turma em andamento. A padrao nao entra aqui: sem datas ela segue o curso, aberta
     * desde a publicacao (o curso "no proprio ritmo").
     */
    public function aguardaDatas(): bool
    {
        return ! $this->padrao && ($this->aulas_inicio === null || $this->aulas_fim === null);
    }

    /** inscricoes_fim, ou o fim das aulas quando a turma nao definiu o prazo (decisao igual a de hoje). */
    public function fimDasInscricoes(): ?CarbonImmutable
    {
        $fim = $this->inscricoes_fim ?? $this->aulas_fim;

        return $fim === null ? null : CarbonImmutable::parse($fim)->startOfDay();
    }

    public function inscricoesAbertas(?CarbonInterface $agora = null): bool
    {
        if ($this->estaCancelada() || $this->estaPausada() || $this->aguardaDatas()) {
            return false;
        }

        if ($this->inscricoesNaoAbriram($agora)) {
            return false;
        }

        $fim = $this->fimDasInscricoes();

        return $fim === null || $fim->greaterThanOrEqualTo(self::hoje($agora));
    }

    /** inscricoes_inicio definido e ainda no futuro (sem ele, a turma abre na publicacao). */
    public function inscricoesNaoAbriram(?CarbonInterface $agora = null): bool
    {
        return $this->inscricoes_inicio !== null
            && CarbonImmutable::parse($this->inscricoes_inicio)->startOfDay()->greaterThan(self::hoje($agora));
    }

    public function inscricoesEncerradas(?CarbonInterface $agora = null): bool
    {
        $fim = $this->fimDasInscricoes();

        return $fim !== null && self::hoje($agora)->greaterThan($fim);
    }

    /** O ultimo dia de aula ja passou (o proprio dia ainda conta); sem data de fim, nunca termina. */
    public function aulasTerminaram(?CarbonInterface $agora = null): bool
    {
        return $this->aulas_fim !== null
            && self::hoje($agora)->greaterThan(CarbonImmutable::parse($this->aulas_fim)->startOfDay());
    }

    /** Turma que ainda nao terminou as aulas em $hoje (Y-m-d): a mesma regra de aulasTerminaram(), em SQL. */
    public function scopeEmAndamentoEm(Builder $query, string $hoje): Builder
    {
        return $query->ativas()->where(fn (Builder $q) => $q->whereNull('aulas_fim')->orWhere('aulas_fim', '>=', $hoje));
    }

    /** A sala abre para o aluno: chegou o inicio das aulas e a turma nao esta pausada. */
    public function aulasComecaram(?CarbonInterface $agora = null): bool
    {
        return ! $this->estaPausada() && $this->chegouOInicioDasAulas($agora);
    }

    /**
     * So a data: turma padrao sem inicio conta como ja comecada; turma extra ainda sem
     * datas (aguardaDatas) nao comeca.
     */
    public function chegouOInicioDasAulas(?CarbonInterface $agora = null): bool
    {
        if ($this->aguardaDatas()) {
            return false;
        }

        if ($this->aulas_inicio === null) {
            return true;
        }

        return self::hoje($agora)->greaterThanOrEqualTo(CarbonImmutable::parse($this->aulas_inicio)->startOfDay());
    }

    /** Usa o withCount('inscricoesAprovadas') quando veio na consulta; senao conta. */
    public function totalDeAprovadas(): int
    {
        return array_key_exists('inscricoes_aprovadas_count', $this->attributes)
            ? (int) $this->attributes['inscricoes_aprovadas_count']
            : $this->inscricoesAprovadas()->count();
    }

    /** Inscrito ativo = pendente ou aprovado; so sem eles a turma extra pode ser cancelada. */
    public function temInscritosAtivos(): bool
    {
        if ($this->totalDeAprovadas() > 0) {
            return true;
        }

        return $this->inscricoes()->where('status', StatusInscricao::PENDENTE->value)->exists();
    }

    /** null = ilimitada. */
    public function vagasRestantes(): ?int
    {
        return $this->vagas === null ? null : max(0, $this->vagas - $this->totalDeAprovadas());
    }

    public function temVaga(): bool
    {
        $restantes = $this->vagasRestantes();

        return $restantes === null || $restantes > 0;
    }

    public function recebeInscricao(?CarbonInterface $agora = null): bool
    {
        return $this->inscricoesAbertas($agora) && $this->temVaga();
    }

    public function situacao(?CarbonInterface $agora = null): SituacaoTurma
    {
        return SituacaoTurma::de($this, $agora ?? now());
    }

    /**
     * Unico formatador de data curta da turma ("As aulas comecam em 05/12.",
     * rotulos): dia/mes no ano corrente, com o ano fora dele.
     */
    public static function dataCurta(?CarbonInterface $data): ?string
    {
        if ($data === null) {
            return null;
        }

        return $data->year === now()->year ? $data->format('d/m') : $data->format('d/m/Y');
    }

    private static function hoje(?CarbonInterface $agora): CarbonImmutable
    {
        return CarbonImmutable::parse($agora ?? now())->startOfDay();
    }
}
