<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Biblioteca;

/** Edicao de material: o arquivo e opcional (sem ele, o atual permanece). */
class MaterialUpdateRequest extends MaterialStoreRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + ['remover_capa' => ['boolean']];
    }

    /** @return list<string> */
    protected function regrasDoArquivo(): array
    {
        return ['nullable', ...array_slice(parent::regrasDoArquivo(), 1)];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return parent::attributes() + ['remover_capa' => 'remover capa'];
    }
}
