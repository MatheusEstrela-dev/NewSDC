<?php

declare(strict_types=1);

namespace App\Modules\Pae\Requests;

use App\Modules\Pae\Enums\MetodoConstrutivo;
use App\Modules\Pae\Enums\NivelEmergencia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class IdentificarPaeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('pae.protocolos.edit') ?? false;
    }

    public function rules(): array
    {
        return [
            'barragem_nome' => ['nullable', 'string', 'max:255'],
            'empreendedor_nome' => ['nullable', 'string', 'max:255'],
            'municipio_id' => ['nullable', 'integer', 'exists:municipios,id'],
            'coord_pae_nome' => ['nullable', 'string', 'max:255'],
            'coord_pae_email' => ['nullable', 'email', 'max:255'],
            'coord_mun_def_civ' => ['nullable', 'string', 'max:255'],
            'coord_mun_compdec' => ['nullable', 'string', 'max:255'],
            // O valor que ja estava gravado segue aceito: o campo era de texto livre.
            'metodo_construtivo' => ['nullable', 'string', Rule::in([
                ...array_column(MetodoConstrutivo::cases(), 'value'), $this->route('paeProtocolo')?->metodo_construtivo,
            ])],
            'num_zas' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'nivel_emergencia' => ['nullable', 'integer', Rule::enum(NivelEmergencia::class)],
        ];
    }

    public function attributes(): array
    {
        return [
            'barragem_nome' => 'barragem',
            'empreendedor_nome' => 'empreendedor',
            'municipio_id' => 'município',
            'coord_pae_nome' => 'coordenador do PAE',
            'coord_pae_email' => 'e-mail do coordenador',
            'coord_mun_def_civ' => 'coordenador municipal de defesa civil',
            'coord_mun_compdec' => 'coordenador municipal (COMPDEC)',
            'metodo_construtivo' => 'método construtivo',
            'num_zas' => 'número de ZAS',
            'nivel_emergencia' => 'nível de emergência',
        ];
    }
}
