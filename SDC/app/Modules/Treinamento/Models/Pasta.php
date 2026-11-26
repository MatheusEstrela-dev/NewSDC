<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Models;

use App\Support\Database\UsaConexaoDeTreinamento;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pasta em que a capacitacao aparece nas vitrines (Meus cursos, Area do Gestor e
 * portal). Quem cadastra escolhe; nenhuma regra de inscricao, presenca ou
 * certificado depende dela.
 */
class Pasta extends Model
{
    use UsaConexaoDeTreinamento;

    /** Pastas que nascem com o sistema (migration). */
    public const LIVRE = 'LIVRE';

    public const TUTORIA = 'TUTORIA';

    public const PRESENCIAL = 'PRESENCIAL';

    public const EVENTO = 'EVENTO';

    public const INTEGRACAO_SABERES = 'INTEGRACAO_SABERES';

    protected $table = 'treinamento.pastas';

    protected $fillable = ['chave', 'nome', 'descricao', 'icone', 'cor', 'ordem', 'em_breve', 'created_by'];

    protected $casts = [
        'ordem' => 'integer',
        'em_breve' => 'boolean',
    ];

    public function treinamentos(): HasMany
    {
        return $this->hasMany(Treinamento::class, 'pasta_id');
    }

    /** Ordem das vitrines: as "em breve" por ultimo. */
    public function scopeNaOrdem(Builder $query): Builder
    {
        return $query->orderBy('em_breve')->orderBy('ordem')->orderBy('id');
    }

    /**
     * Pasta que recebe capacitacao (fora as "em breve"). A Biblioteca nao recebe
     * capacitacao: o card dela leva a pagina da Biblioteca.
     */
    public function scopeEscolhivel(Builder $query): Builder
    {
        return $query->where('em_breve', false)->where('chave', '!=', self::INTEGRACAO_SABERES);
    }

    /** "1 capacitação", "26 capacitações", "3 eventos". */
    public function rotuloDoTotal(int $total): string
    {
        [$singular, $plural] = match ($this->chave) {
            self::EVENTO => ['evento', 'eventos'],
            self::INTEGRACAO_SABERES => ['material', 'materiais'],
            default => ['capacitação', 'capacitações'],
        };

        return $total.' '.($total === 1 ? $singular : $plural);
    }
}
