<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Enums;

/**
 * Modalidade do treinamento.
 *
 * PRESENCIAL       encontros no local informado.
 * SEMI_PRESENCIAL  parte presencial e parte a distancia: exige local (ha
 *                  encontro presencial) e nao abre sala de aula EAD - o
 *                  conteudo a distancia fica no cronograma do curso.
 * ONLINE           LEGADO: igual ao EAD para o usuario, nao e mais oferecido
 *                  no cadastro. O case fica para ler registros antigos e as
 *                  regras que o citam (presenca autoconfirmavel).
 * EAD              curso com trilha e sala de aula, continuo.
 */
enum ModalidadeTreinamento: string
{
    case PRESENCIAL = 'PRESENCIAL';
    case SEMI_PRESENCIAL = 'SEMI_PRESENCIAL';
    case ONLINE = 'ONLINE';
    case EAD = 'EAD';

    public function getLabel(): string
    {
        return match ($this) {
            self::PRESENCIAL => 'Presencial',
            self::SEMI_PRESENCIAL => 'Semi-presencial',
            self::ONLINE => 'Online',
            self::EAD => 'EAD (curso com trilha)',
        };
    }

    public function getBadgeColor(): string
    {
        return 'blue';
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::PRESENCIAL => 'users',
            // Mesmo icone do presencial de proposito: a modalidade e nova e o
            // mapa de icones das telas nao muda neste bloco.
            self::SEMI_PRESENCIAL => 'users',
            self::ONLINE => 'computer-desktop',
            self::EAD => 'academic-cap',
        };
    }

    /** Ha encontro no mundo fisico: o local passa a fazer falta. */
    public function requerLocal(): bool
    {
        return $this === self::PRESENCIAL || $this === self::SEMI_PRESENCIAL;
    }

    /**
     * Abre sala de aula com trilha, itens, prova e certificado por conclusao.
     * So o EAD: o semi-presencial tem parte a distancia, mas ela e conduzida
     * pelo cronograma do curso, nao pela sala de aula do EAD.
     */
    public function temSalaDeAula(): bool
    {
        return $this === self::EAD;
    }

    /**
     * Tipos que o usuario pode escolher ao cadastrar ou editar. ONLINE ficou
     * de fora: e o mesmo que EAD para a operacao.
     *
     * @return list<self>
     */
    public static function escolhiveis(): array
    {
        return [self::PRESENCIAL, self::SEMI_PRESENCIAL, self::EAD];
    }

    /**
     * Opcoes do select de cadastro/edicao e do filtro dos indicadores. Na edicao
     * de um curso legado ONLINE, `$atual` mantem essa opcao para o select nao
     * ficar em branco.
     */
    public static function toSelectArrayEscolhiveis(?self $atual = null): array
    {
        $modalidades = self::escolhiveis();

        if ($atual !== null && ! in_array($atual, $modalidades, true)) {
            $modalidades[] = $atual;
        }

        return self::paraSelect($modalidades);
    }

    public static function toSelectArray(): array
    {
        return self::paraSelect(self::cases());
    }

    /** @param list<self> $modalidades */
    private static function paraSelect(array $modalidades): array
    {
        return array_map(
            fn (self $modalidade) => [
                'value' => $modalidade->value,
                'label' => $modalidade->getLabel(),
                'color' => $modalidade->getBadgeColor(),
                'icon' => $modalidade->getIcon(),
            ],
            $modalidades
        );
    }
}
