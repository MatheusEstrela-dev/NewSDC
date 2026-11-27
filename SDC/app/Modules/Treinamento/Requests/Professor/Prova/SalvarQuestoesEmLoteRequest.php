<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Professor\Prova;

use Illuminate\Foundation\Http\FormRequest;

/** Questoes conferidas na previa do "Importar de PDF ou Word": cada uma com as regras da questao avulsa. */
class SalvarQuestoesEmLoteRequest extends FormRequest
{
    private const MAXIMO = 100;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['questoes' => ['required', 'array', 'min:1', 'max:'.self::MAXIMO]]
            + SalvarQuestaoRequest::regrasDaQuestao('questoes.*.');
    }

    public function messages(): array
    {
        return SalvarQuestaoRequest::mensagensDaQuestao('questoes.*.');
    }

    /** O erro aparece no cartao da questao: basta o nome do campo, sem o caminho do lote. */
    public function attributes(): array
    {
        return [
            'questoes.*.enunciado' => 'enunciado',
            'questoes.*.alternativas' => 'alternativas',
            'questoes.*.alternativas.*.texto' => 'texto da alternativa',
        ];
    }
}
