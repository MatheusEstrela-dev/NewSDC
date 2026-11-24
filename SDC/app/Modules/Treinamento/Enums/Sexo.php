<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

/**
 * Sexo declarado na inscricao, usado so nos indicadores das Capacitacoes.
 * Ausencia (NULL na coluna) = nao informado; nao ha caso para isso.
 *
 * NAO_BINARIO ('N') e LEGADO: nao e mais oferecido na inscricao nem aceito na
 * validacao, mas o case fica para ler as inscricoes antigas. Nos indicadores
 * essas inscricoes contam como Outro.
 */
enum Sexo: string
{
    case FEMININO = 'F';
    case MASCULINO = 'M';
    case NAO_BINARIO = 'N';
    case OUTRO = 'O';

    public function getLabel(): string
    {
        return match ($this) {
            self::FEMININO => 'Feminino',
            self::MASCULINO => 'Masculino',
            self::NAO_BINARIO => 'Não-binário',
            self::OUTRO => 'Outro',
        };
    }

    /**
     * Sexos que podem ser escolhidos na inscricao (sem o legado NAO_BINARIO).
     *
     * @return list<self>
     */
    public static function escolhiveis(): array
    {
        return [self::FEMININO, self::MASCULINO, self::OUTRO];
    }

    public static function toSelectArray(): array
    {
        return array_map(
            fn (self $sexo) => [
                'value' => $sexo->value,
                'label' => $sexo->getLabel(),
            ],
            self::escolhiveis()
        );
    }
}
