<?php

declare(strict_types=1);

namespace App\Modules\Pae\Support;

use App\Modules\Pae\DTOs\IdentificacaoPaeDTO;
use App\Modules\Pae\Models\PaeChecklistPasta;
use App\Modules\Pae\Models\PaeProtocolo;
use App\Modules\Pae\Support\Checklist\AvaliacaoChecklist;
use App\Modules\Pae\Support\Checklist\LeitorChecklist;
use Illuminate\Validation\ValidationException;

/**
 * O que a triagem precisa ter para a CEDEC decidir a admissibilidade. Falta de
 * documento nao impede a decisao: basta estar respondida no Anexo J.
 */
final class TriagemPae
{
    public const AGUARDA_DECISAO = 'Triagem completa: aguardando a decisão da CEDEC.';

    /** Informacoes basicas sem as quais a CEDEC nao admite. */
    private const IDENTIFICACAO_OBRIGATORIA = [
        'barragem_nome' => 'barragem',
        'empreendedor_nome' => 'empreendedor',
        'municipio_id' => 'município',
    ];

    public static function avaliacao(PaeProtocolo $protocolo): AvaliacaoChecklist
    {
        return LeitorChecklist::avaliar($protocolo, PaeChecklistPasta::SLUG_TRIAGEM);
    }

    /**
     * `tela` leva a pessoa aonde a falta se resolve, quando nao e um item do checklist.
     *
     * @return list<array{mensagem: string, itens: list<array{codigo: string, pasta: string, pasta_slug: string}>, tela?: string}>
     */
    public static function impedimentos(PaeProtocolo $protocolo, AvaliacaoChecklist $anexoJ, bool $paraAdmitir = true): array
    {
        $impedimentos = $anexoJ->impedimentosDaTriagem();

        if (! $protocolo->municipiosImpactados()->exists()
            || $protocolo->municipiosImpactados()->whereNull('confirmado_em')->exists()) {
            $impedimentos[] = ['mensagem' => 'Informe os municípios da ZAS e da ZSS.', 'itens' => [], 'tela' => 'informacoes'];
        }

        $faltam = self::informacoesQueFaltam($protocolo);
        if ($paraAdmitir && $faltam !== []) {
            $impedimentos[] = ['mensagem' => 'Preencha as informações básicas: '.implode(', ', $faltam).'.', 'itens' => [], 'tela' => 'informacoes'];
        }

        return $impedimentos;
    }

    /** @return list<string> */
    public static function informacoesQueFaltam(PaeProtocolo $protocolo): array
    {
        return array_keys(array_filter(
            array_flip(self::IDENTIFICACAO_OBRIGATORIA),
            static fn (string $campo): bool => $protocolo->getAttribute($campo) === null,
        ));
    }

    /** Depois da admissao a identificacao pode ser corrigida, nao apagada. */
    public static function exigirIdentificacaoMantida(PaeProtocolo $protocolo, IdentificacaoPaeDTO $dados): void
    {
        if ($protocolo->status->ehEntrada()) {
            return;
        }

        $erros = [];
        foreach (array_keys(self::IDENTIFICACAO_OBRIGATORIA) as $campo) {
            if ($protocolo->getAttribute($campo) !== null && $dados->toArray()[$campo] === null) {
                $erros[$campo] = 'Este campo não pode ficar vazio depois da admissão.';
            }
        }

        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }
    }
}
