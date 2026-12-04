<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support;

use App\Modules\Treinamento\Models\Treinamento;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;

/**
 * Trava do conteudo do curso EAD (issue #88, regra 14): a versao publicada, ou a que
 * ja foi substituida por outra mais nova, nao muda mais. Qualquer adicao ou alteracao
 * de pasta, item, ordem ou prova exige uma nova versao (NovaVersaoDoCursoService), que
 * preserva o historico das turmas da versao anterior.
 *
 * Fica de fora o que nao e conteudo: datas do cronograma, turmas, Gestao e dados do
 * curso. O presencial nao tem versao e nunca trava.
 *
 * Estatico e sem estado, seguro sob Octane.
 */
final class TravaDoConteudo
{
    public const PUBLICADA = 'Esta versão está publicada. Para alterar o conteúdo, crie uma nova versão.';

    public const SUBSTITUIDA = 'Esta versão foi substituída por uma mais nova. O conteúdo dela não pode mais ser alterado.';

    /** Por que o conteudo nao pode mudar; null quando pode. */
    public static function motivo(Treinamento $curso): ?string
    {
        if (! $curso->isEad()) {
            return null;
        }

        // Antiga antes de publicada: a versao substituida nao gera nova versao.
        if (! $curso->eVigente()) {
            return self::SUBSTITUIDA;
        }

        return $curso->publicado_em !== null ? self::PUBLICADA : null;
    }

    /**
     * Recusa a mudanca de conteudo com 422 (JSON) ou volta com o erro (Inertia), como
     * as demais regras de negocio do modulo.
     *
     * @throws ValidationException
     */
    public static function garantirEditavel(Treinamento $curso): void
    {
        $motivo = self::motivo($curso);

        if ($motivo !== null) {
            throw ValidationException::withMessages(['conteudo' => $motivo]);
        }
    }

    /**
     * O que as telas de Conteudo e Provas precisam para ficar so leitura e oferecer a
     * nova versao (ou continuar o rascunho) pelo mesmo atalho da tela do curso.
     *
     * @return array{travada: bool, motivo: ?string, situacao: ?string, rascunho_id: ?int, pode_criar_versao: bool, pode_continuar_rascunho: bool}
     */
    public static function paraTela(Treinamento $curso, ?Authenticatable $usuario): array
    {
        $motivo = self::motivo($curso);
        $atalho = $motivo === self::PUBLICADA
            ? app(AtalhoDeNovaVersao::class)->para($curso, $usuario)
            : ['rascunho_id' => null, 'pode_criar_versao' => false, 'pode_continuar_rascunho' => false];

        return [
            'travada' => $motivo !== null,
            'motivo' => $motivo,
            'situacao' => match ($motivo) {
                self::PUBLICADA => 'PUBLICADA',
                self::SUBSTITUIDA => 'SUBSTITUIDA',
                default => null,
            },
        ] + $atalho;
    }
}
