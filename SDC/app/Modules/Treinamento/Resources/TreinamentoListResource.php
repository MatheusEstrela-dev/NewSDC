<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Resources;

use App\Modules\Treinamento\Support\AtalhoDeNovaVersao;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TreinamentoListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'titulo' => $this->titulo,
            'tipo' => $this->tipo->value,
            'tipo_label' => $this->tipo->getLabel(),
            'eh_evento' => $this->tipo->ehEvento(),
            'modalidade' => $this->modalidade->value,
            'modalidade_label' => $this->modalidade->getLabel(),
            'modalidade_color' => $this->modalidade->getBadgeColor(),
            'publico_alvo' => $this->publico_alvo?->value,
            'publico_alvo_label' => $this->publico_alvo?->getLabel(),
            'inscricao_aprovacao_automatica' => (bool) $this->inscricao_aprovacao_automatica,
            'modo_acesso' => $this->modo_acesso->value,
            'modo_acesso_label' => $this->modo_acesso->getLabel(),
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'status_color' => $this->status->getBadgeColor(),
            'instrutor' => $this->instrutor,
            'local' => $this->local,
            'data_inicio' => $this->data_inicio?->toDateString(),
            'data_fim' => $this->data_fim?->toDateString(),
            'numero_vagas' => $this->numero_vagas,
            'vagas_disponiveis' => $this->vagas_disponiveis,
            // Vagas e turmas da versao inteira (turmas ativas); numero_vagas segue sendo a coluna do curso.
            'vagas_total' => $this->vagasDaOferta(),
            'turmas_total' => $this->turmasAtivas()->count(),
            'admite_varias_turmas' => $this->admiteVariasTurmas(),
            'total_inscricoes' => $this->total_inscricoes,
            'total_modulos' => $this->whenLoaded('modulos', fn () => $this->modulos->count(), 0),
            'link_publico_slug' => $this->link_publico_slug,
            'esta_publicado' => $this->estaPublicado(),
            'situacao' => $this->situacaoEfetiva()->value,
            'situacao_label' => $this->situacaoEfetiva()->getLabel(),
            'situacao_variant' => $this->situacaoEfetiva()->getVariant(),
            'pode_receber_inscricao' => $this->podeReceberInscricao(),
        ] + $this->atalhoDeVersao($request);
    }

    /**
     * Atalho "Nova versao" / "Continuar rascunho" da linha (regra unica em AtalhoDeNovaVersao).
     *
     * @return array{rascunho_id: ?int, pode_criar_versao: bool, pode_continuar_rascunho: bool}
     */
    private function atalhoDeVersao(Request $request): array
    {
        return app(AtalhoDeNovaVersao::class)->para($this->resource, $request->user());
    }
}
