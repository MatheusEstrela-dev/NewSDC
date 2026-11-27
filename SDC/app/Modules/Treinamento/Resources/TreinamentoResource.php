<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Resources;

use App\Models\Municipio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TreinamentoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'titulo' => $this->titulo,
            'descricao' => $this->descricao,
            'carga_horaria' => $this->carga_horaria,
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
            // So no item unico: na lista seria uma consulta por linha.
            'redec_ids' => $this->redecsDeAcesso->pluck('redec_id')->sort()->values()->all(),
            'compdec_ids' => $this->compdecsDeAcesso->pluck('municipio_id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'status_color' => $this->status->getBadgeColor(),
            // Transicoes so para quem opera o ciclo do curso: nao e dado da vitrine.
            'status_transicoes' => $this->when(
                $this->podeOperarCiclo($request),
                fn () => array_map(fn ($s) => $s->value, $this->status->getAllowedTransitions()),
            ),
            // Status de exibicao da Area do Gestor (Planejado/Publicado/Em
            // andamento/Concluido/Cancelado): deriva status + publicacao, sem
            // coluna propria. Pausado/Desativado continuam vindo de `situacao`.
            'status_exibicao' => $this->statusDeExibicao()->value,
            'status_exibicao_label' => $this->statusDeExibicao()->getLabel(),
            'status_exibicao_variant' => $this->statusDeExibicao()->getVariant(),
            'status_exibicao_color' => $this->statusDeExibicao()->getBadgeColor(),
            'instrutor' => $this->instrutor,
            'local' => $this->local,
            'pasta_id' => $this->pasta_id,
            'pasta_nome' => $this->pasta?->nome,
            'curso_id' => $this->curso_id,
            'curso_nome' => $this->curso?->nome,
            'municipio_id' => $this->municipio_id,
            'municipio_nome' => $this->municipio_id
                ? Municipio::catalogo()->firstWhere('id', $this->municipio_id)['nome'] ?? null
                : null,
            'data_inicio' => $this->data_inicio?->toDateString(),
            'data_fim' => $this->data_fim?->toDateString(),
            'hora_inicio' => $this->hora_inicio ? substr($this->hora_inicio, 0, 5) : null,
            'numero_vagas' => $this->numero_vagas,
            'vagas_disponiveis' => $this->vagas_disponiveis,
            // Vagas e turmas da versao inteira (turmas ativas); numero_vagas segue sendo a coluna do curso.
            'vagas_total' => $this->vagasDaOferta(),
            'turmas_total' => $this->turmasAtivas()->count(),
            'admite_varias_turmas' => $this->admiteVariasTurmas(),
            // Contador interno: so para quem ve inscricoes.
            'total_inscricoes' => $this->when($request->user()?->can('treinamento.inscricoes.view'), fn () => $this->total_inscricoes),
            'percentual_frequencia_minimo' => (float) $this->percentual_frequencia_minimo,
            'link_publico_slug' => $this->link_publico_slug,
            'capa_url' => $this->capaUrl(),
            'esta_publicado' => $this->estaPublicado(),
            'situacao' => $this->situacaoEfetiva()->value,
            'situacao_label' => $this->situacaoEfetiva()->getLabel(),
            'situacao_variant' => $this->situacaoEfetiva()->getVariant(),
            'usa_controle_presenca' => $this->usaControleDePresenca(),
            'presenca_liberada' => (bool) $this->presenca_liberada,
            'presenca_autoconfirmavel' => (bool) $this->presenca_autoconfirmavel,
            'com_tutoria' => (bool) $this->com_tutoria,
            'finalizado_em' => $this->finalizado_em?->toIso8601String(),
            'pode_receber_inscricao' => $this->podeReceberInscricao(),
            'pode_registrar_frequencia' => $this->status->podeRegistrarFrequencia(),
            'modulos' => $this->whenLoaded('modulos', fn () => $this->modulos->map(fn ($modulo) => [
                'id' => $modulo->id,
                'titulo' => $modulo->titulo,
                'descricao' => $modulo->descricao,
                'ordem' => $modulo->ordem,
                'carga_horaria' => $modulo->carga_horaria,
                'data_prevista' => $modulo->data_prevista?->toDateString(),
            ])),
            // Nome, e-mail e CPF dos inscritos (LGPD): so com a permissao de ver inscricoes.
            'inscricoes' => $this->when(
                $this->relationLoaded('inscricoes') && $request->user()?->can('treinamento.inscricoes.view'),
                fn () => InscricaoResource::collection($this->inscricoes),
            ),
        ];
    }

    private function podeOperarCiclo(Request $request): bool
    {
        $user = $request->user();

        return $user !== null
            && ($user->can('treinamento.cursos.configurar') || $user->can('treinamento.cursos.cancelar'));
    }
}
