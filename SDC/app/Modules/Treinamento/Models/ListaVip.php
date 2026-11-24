<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Models;

use App\Models\User;
use App\Modules\Treinamento\Enums\StatusInscricao;
use App\Modules\Treinamento\Enums\TipoPessoaListaVip;
use App\Support\Database\UsaConexaoDeTreinamento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * CPF liberado para a turma no modo LISTA_VIP. A pessoa sai pelo CPF, em consulta
 * separada em cada banco (User no sdc, Cidadao aqui): nunca JOIN entre os dois.
 */
class ListaVip extends Model
{
    use UsaConexaoDeTreinamento;

    protected $table = 'treinamento.lista_vip';

    protected $fillable = ['treinamento_id', 'cpf', 'adicionado_por'];

    protected $casts = [
        'treinamento_id' => 'integer',
        'adicionado_por' => 'integer',
    ];

    public function treinamento(): BelongsTo
    {
        return $this->belongsTo(Treinamento::class, 'treinamento_id');
    }

    public function adicionadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adicionado_por');
    }

    public function servidor(): HasOne
    {
        return $this->hasOne(User::class, 'cpf', 'cpf');
    }

    /** O soft delete do Cidadao ja tira o excluido. */
    public function cidadao(): HasOne
    {
        return $this->hasOne(Cidadao::class, 'cpf', 'cpf');
    }

    /** Servidor vence cidadao; sem nenhum dos dois (ou so cidadao excluido), SEM_CONTA. Espera as relacoes carregadas. */
    public function tipoDePessoa(): TipoPessoaListaVip
    {
        return match (true) {
            $this->servidor !== null => TipoPessoaListaVip::SERVIDOR,
            $this->cidadao !== null => TipoPessoaListaVip::CIDADAO,
            default => TipoPessoaListaVip::SEM_CONTA,
        };
    }

    /**
     * Inscricao ativa neste curso por qualquer das duas contas. Filtra a colecao ja
     * carregada (servidor.inscricoesTreinamento e cidadao.inscricoes): nenhuma consulta por linha.
     */
    public function inscritoNoCurso(): bool
    {
        $ativa = fn ($inscricao) => (int) $inscricao->treinamento_id === (int) $this->treinamento_id
            && in_array($inscricao->status?->value, StatusInscricao::valoresAtivos(), true);

        return (bool) $this->servidor?->inscricoesTreinamento->contains($ativa)
            || (bool) $this->cidadao?->inscricoes->contains($ativa);
    }
}
