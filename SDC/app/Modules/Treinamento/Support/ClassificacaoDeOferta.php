<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Treinamento\Enums\ModalidadeTreinamento;
use App\Modules\Treinamento\Enums\TipoTreinamento;
use App\Modules\Treinamento\Models\Pasta;

/**
 * Regras que saem do tipo, da modalidade e da tutoria. A pasta e escolhida por
 * quem cadastra; aqui so fica a pasta padrao de quem nao escolheu (nova turma por
 * comando, seeder ou dado antigo).
 */
final class ClassificacaoDeOferta
{
    /** Modalidades que sao tutoria por natureza, sem depender do com_tutoria. */
    private const MODALIDADES_SEMPRE_TUTORIA = [ModalidadeTreinamento::ONLINE, ModalidadeTreinamento::SEMI_PRESENCIAL];

    /** Chave da pasta padrao. A migration preenche os dados antigos com a mesma regra. */
    public static function chavePadrao(?TipoTreinamento $tipo, ?ModalidadeTreinamento $modalidade, bool $comTutoria): string
    {
        return match (true) {
            $tipo?->ehEvento() ?? false => Pasta::EVENTO,
            // Presencial e o padrao da coluna: sem modalidade informada, e ele que sera gravado.
            $modalidade === null, $modalidade === ModalidadeTreinamento::PRESENCIAL => Pasta::PRESENCIAL,
            $comTutoria, in_array($modalidade, self::MODALIDADES_SEMPRE_TUTORIA, true) => Pasta::TUTORIA,
            default => Pasta::LIVRE,
        };
    }

    /**
     * A opcao "com tutoria" so existe para EAD fora de evento: ONLINE e
     * semi-presencial ja sao tutoria por natureza, e presencial e evento gravam false.
     */
    public static function admiteTutoria(?TipoTreinamento $tipo, ?ModalidadeTreinamento $modalidade): bool
    {
        return ! ($tipo?->ehEvento() ?? false) && $modalidade === ModalidadeTreinamento::EAD;
    }

    /**
     * Varias turmas por versao: todo EAD fora de evento, com ou sem tutoria (issue #88: quem
     * define o fluxo e a modalidade; a tutoria so acrescenta o tutor). Presencial, online e
     * semipresencial ficam com turma unica: a presenca e por oferta.
     */
    public static function admiteVariasTurmas(?TipoTreinamento $tipo, ?ModalidadeTreinamento $modalidade): bool
    {
        return self::admiteTutoria($tipo, $modalidade);
    }

    /**
     * Capacitacao livre: EAD fora de evento e sem tutoria. Decide a pasta padrao e a inscricao
     * aprovada na hora; turmas e calendario sao os mesmos do EAD com tutoria (a Turma 1 sem
     * datas e que deixa o curso "no proprio ritmo").
     */
    public static function ehLivre(?TipoTreinamento $tipo, ?ModalidadeTreinamento $modalidade, bool $comTutoria): bool
    {
        return self::admiteTutoria($tipo, $modalidade) && ! $comTutoria;
    }
}
