<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Requests;

use App\Modules\Alertas\Enums\CanalAlerta;
use App\Modules\Alertas\Requests\Concerns\ValidaArquivoDaArea;
use App\Modules\Alertas\Support\ContadorSms;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Salvamento do alerta como rascunho.
 *
 * O limite por canal e checado aqui e nao so na tela: rascunho salvo e o que
 * o disparo vai mandar, e um texto que estoura o SMS viraria 2 cobrancas (ou
 * mensagem cortada) sem ninguem ter visto.
 */
class SalvarAlertaRequest extends FormRequest
{
    use ValidaArquivoDaArea;

    public function rules(): array
    {
        $dominios = (array) config('geoespacial.dominios', []);
        $dominio = $this->input('dominio');
        // Nivel valido depende do dominio escolhido; dominio invalido ja tem o
        // proprio erro, e a lista vazia so acrescenta o do nivel.
        $niveis = is_string($dominio) ? (array) ($dominios[$dominio]['niveis'] ?? []) : [];

        return $this->regrasDoArquivo() + [
            'dominio' => ['required', 'string', Rule::in(array_keys($dominios))],
            'nivel' => ['required', 'string', Rule::in($niveis)],
            'canais' => ['required', 'array', 'min:1'],
            'canais.*' => ['required', 'distinct', Rule::enum(CanalAlerta::class)],
            'severidade_dca' => [
                Rule::requiredIf(fn (): bool => $this->temCanal(CanalAlerta::Dca)),
                'nullable', 'string',
                Rule::in(array_keys((array) config('alertas.canais.dca.severidades', []))),
            ],
            'mensagem' => ['required', 'string'],
            'vigencia_inicio' => ['required', 'date'],
            'vigencia_fim' => ['required', 'date', 'after:vigencia_inicio'],
        ];
    }

    public function messages(): array
    {
        return $this->mensagensDoArquivo() + [
            'dominio.in' => 'Tipo de risco invalido.',
            'nivel.in' => 'Nivel invalido para o tipo de risco escolhido.',
            'canais.required' => 'Escolha ao menos um canal.',
            'canais.min' => 'Escolha ao menos um canal.',
            'canais.*.enum' => 'Canal desconhecido.',
            'severidade_dca.required' => 'Escolha a severidade do DCA.',
            'mensagem.required' => 'Escreva a mensagem.',
            'vigencia_inicio.required' => 'Informe o inicio da vigencia.',
            'vigencia_fim.required' => 'Informe o fim da vigencia.',
            'vigencia_fim.after' => 'O fim da vigencia precisa ser depois do inicio.',
        ];
    }

    /** Limites por canal, so para os canais marcados. */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $mensagem = $this->input('mensagem');

                if (! is_string($mensagem) || $mensagem === '') {
                    return;
                }

                if ($this->temCanal(CanalAlerta::Sms)) {
                    $this->checarSms($validator, $mensagem);
                }

                if ($this->temCanal(CanalAlerta::Dca)) {
                    $this->checarDca($validator, $mensagem);
                }
            },
        ];
    }

    private function checarSms(Validator $validator, string $mensagem): void
    {
        $maximo = (int) config('alertas.canais.sms.max_segmentos', 1);
        $sms = ContadorSms::analisar($mensagem);

        if ($sms['segmentos'] <= $maximo) {
            return;
        }

        $dica = $sms['codificacao'] === 'UCS-2'
            ? ' Acentos e cedilha trocam a codificacao para UCS-2 e reduzem o limite de 160 para 70 caracteres.'
            : '';

        $validator->errors()->add('mensagem', sprintf(
            'No SMS a mensagem ocupa %d mensagens (%d caracteres, %s); o limite e %d.%s',
            $sms['segmentos'], $sms['unidades'], $sms['codificacao'], $maximo, $dica,
        ));
    }

    private function checarDca(Validator $validator, string $mensagem): void
    {
        $maximo = (int) config('alertas.canais.dca.max_caracteres', 1000);
        // Mesma contagem da tela (String.length), para os dois nunca divergirem.
        $tamanho = ContadorSms::unidadesUtf16($mensagem);

        if ($tamanho > $maximo) {
            $validator->errors()->add('mensagem', "No DCA a mensagem tem {$tamanho} caracteres; o limite e {$maximo}.");
        }
    }

    private function temCanal(CanalAlerta $canal): bool
    {
        $canais = $this->input('canais');

        return is_array($canais) && in_array($canal->value, $canais, true);
    }
}
