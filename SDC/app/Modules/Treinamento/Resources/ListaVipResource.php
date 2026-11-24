<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Resources;

use App\Modules\Treinamento\Support\PessoaPorCpf;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Uma linha da lista VIP; espera servidor, cidadao, inscricoes e adicionadoPor carregados. */
class ListaVipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $tipo = $this->tipoDePessoa();

        return [
            'id' => $this->id,
            'cpf_mascarado' => PessoaPorCpf::mascarar((string) $this->cpf),
            'nome' => $this->servidor?->name ?? $this->cidadao?->name,
            'tipo' => $tipo->value,
            'tipo_label' => $tipo->getLabel(),
            'inscrito' => $this->inscritoNoCurso(),
            'adicionado_em' => $this->created_at?->format('d/m/Y'),
            'adicionado_por' => $this->adicionadoPor?->name,
        ];
    }
}
