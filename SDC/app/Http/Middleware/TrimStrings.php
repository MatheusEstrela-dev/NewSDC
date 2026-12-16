<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TrimStrings as Middleware;

class TrimStrings extends Middleware
{
    /**
     * The names of the attributes that should not be trimmed.
     *
     * @var array<int, string>
     */
    protected $except = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Tira tambem o caractere nulo (U+0000) do meio do texto. O PostgreSQL nao o guarda:
     * corta o texto ali, sem erro, e a tela responde que salvou. Ele vem de texto
     * copiado ou lido de PDF. Senha segue intocada.
     */
    protected function transform($key, $value)
    {
        $value = parent::transform($key, $value);

        return is_string($value) && ! $this->shouldSkip($key, $this->except)
            ? str_replace("\0", '', $value)
            : $value;
    }
}
