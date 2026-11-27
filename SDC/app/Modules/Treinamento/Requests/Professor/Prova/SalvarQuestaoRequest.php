<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Requests\Professor\Prova;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Criacao e edicao de questao. "Exatamente uma correta" e regra do servico
 * (ProvaConteudoService), que e quem protege o gabarito.
 */
class SalvarQuestaoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::regrasDaQuestao();
    }

    public function messages(): array
    {
        return self::mensagensDaQuestao();
    }

    /**
     * Regras de uma questao; com prefixo ("questoes.*.") valem para cada questao de um lote
     * (importar de PDF/Word), com os mesmos limites da questao avulsa.
     *
     * @return array<string, list<string>>
     */
    public static function regrasDaQuestao(string $prefixo = ''): array
    {
        return [
            "{$prefixo}enunciado" => ['required', 'string', 'max:5000'],
            "{$prefixo}alternativas" => ['required', 'array', 'min:2', 'max:10'],
            "{$prefixo}alternativas.*.id" => ['sometimes', 'nullable', 'integer'],
            "{$prefixo}alternativas.*.texto" => ['required', 'string', 'max:2000'],
            "{$prefixo}alternativas.*.correta" => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public static function mensagensDaQuestao(string $prefixo = ''): array
    {
        return [
            "{$prefixo}alternativas.min" => 'Informe ao menos duas alternativas.',
            "{$prefixo}alternativas.max" => 'Use no maximo dez alternativas.',
        ];
    }
}
