<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Rules;

use App\Modules\Treinamento\Services\CatalogoService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Um curso do catalogo tem um unico EAD por vez; as demais edicoes sao versoes
 * ("Nova versao" na tela do curso). Aqui o curso e o do titulo informado.
 */
final class CursoSemOutroEad implements ValidationRule
{
    public const MENSAGEM = 'Já existe um EAD com este título. Para uma nova edição, use "Nova versão" na tela do curso.';

    public function __construct(private readonly CatalogoService $catalogo) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $curso = $this->catalogo->cursoPorTitulo((string) $value);

        if ($curso !== null && $this->catalogo->cursoTemEad($curso->id)) {
            $fail(self::MENSAGEM);
        }
    }
}
