<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Requests;

use App\Modules\Alertas\Requests\Concerns\ValidaArquivoDaArea;
use Illuminate\Foundation\Http\FormRequest;

class PreviaAreaRequest extends FormRequest
{
    use ValidaArquivoDaArea;

    public function rules(): array
    {
        return $this->regrasDoArquivo();
    }

    public function messages(): array
    {
        return $this->mensagensDoArquivo();
    }
}
