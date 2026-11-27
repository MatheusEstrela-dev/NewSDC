<?php

declare(strict_types=1);

namespace App\Support\Documentos;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Numeracao automatica de listas do Word (numbering.xml): no .docx o "a)" ou o "1." de um item
 * nao esta no texto do paragrafo, so na definicao da lista. Conta os itens por lista e por nivel,
 * na ordem do documento, e devolve o rotulo que o Word mostraria. Marcadores (bullet) nao tem
 * rotulo de texto.
 */
final class NumeracaoDoWord
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    /** `w:start` maior que isso so vem de arquivo forjado. */
    private const INICIO_MAXIMO = 100000;

    /** @var array<string, array<int, array{formato: string, texto: string, inicio: int}>> numId => nivel => definicao */
    private array $niveis = [];

    /** @var array<string, array<int, int>> numId => nivel => item atual */
    private array $contadores = [];

    /** @var array<string, array{0: string, 1: int}> styleId => [numId, nivel] (numeracao herdada do estilo) */
    private array $estilos = [];

    public function __construct(?DOMDocument $numeracao, ?DOMDocument $estilos = null)
    {
        if ($numeracao === null) {
            return;
        }

        if ($estilos !== null) {
            $xs = TextoDoDocumento::xpath($estilos);
            foreach ($xs->query('//w:style[w:pPr/w:numPr/w:numId]') ?: [] as $estilo) {
                /** @var DOMElement $estilo */
                $numPr = $xs->query('w:pPr/w:numPr', $estilo)->item(0);
                $this->estilos[$estilo->getAttributeNS(self::W, 'styleId')] = [
                    (string) self::valor($xs, 'w:numId', $numPr),
                    (int) (self::valor($xs, 'w:ilvl', $numPr) ?? 0),
                ];
            }
        }

        $xpath = TextoDoDocumento::xpath($numeracao);
        $abstratas = [];

        foreach ($xpath->query('//w:abstractNum') ?: [] as $abstrata) {
            /** @var DOMElement $abstrata */
            $id = $abstrata->getAttributeNS(self::W, 'abstractNumId');
            foreach ($xpath->query('w:lvl', $abstrata) ?: [] as $nivel) {
                /** @var DOMElement $nivel */
                $ilvl = (int) $nivel->getAttributeNS(self::W, 'ilvl');
                $abstratas[$id][$ilvl] = [
                    'formato' => self::valor($xpath, 'w:numFmt', $nivel) ?? 'decimal',
                    'texto' => self::valor($xpath, 'w:lvlText', $nivel) ?? '%'.($ilvl + 1).'.',
                    'inicio' => max(0, min(self::INICIO_MAXIMO, (int) (self::valor($xpath, 'w:start', $nivel) ?? 1))),
                ];
            }
        }

        foreach ($xpath->query('//w:num') ?: [] as $lista) {
            /** @var DOMElement $lista */
            $abstrata = self::valor($xpath, 'w:abstractNumId', $lista);
            if ($abstrata !== null && isset($abstratas[$abstrata])) {
                $this->niveis[$lista->getAttributeNS(self::W, 'numId')] = $abstratas[$abstrata];
            }
        }
    }

    /** Rotulo do paragrafo ("a)", "1.") ou null quando ele nao e item numerado. */
    public function rotuloDe(DOMXPath $xpath, DOMElement $paragrafo): ?string
    {
        $propriedades = $xpath->query('w:pPr/w:numPr', $paragrafo)?->item(0);
        if ($propriedades instanceof DOMElement) {
            $lista = self::valor($xpath, 'w:numId', $propriedades);
            $nivel = (int) (self::valor($xpath, 'w:ilvl', $propriedades) ?? 0);
        } else {
            $estilo = $this->estilos[self::valor($xpath, 'w:pPr/w:pStyle', $paragrafo) ?? ''] ?? null;
            if ($estilo === null) {
                return null;
            }
            [$lista, $nivel] = $estilo;
        }
        if ($lista === null || ! isset($this->niveis[$lista][$nivel])) {
            return null;
        }

        $definicoes = $this->niveis[$lista];
        $this->contadores[$lista][$nivel] = ($this->contadores[$lista][$nivel] ?? $definicoes[$nivel]['inicio'] - 1) + 1;

        // Item de um nivel recomeca a contagem dos niveis de baixo (a questao 2 volta para "a").
        foreach (array_keys($this->contadores[$lista]) as $outro) {
            if ($outro > $nivel) {
                unset($this->contadores[$lista][$outro]);
            }
        }

        if (in_array($definicoes[$nivel]['formato'], ['bullet', 'none'], true)) {
            return null;
        }

        return (string) preg_replace_callback('/%(\d)/', function (array $partes) use ($lista, $definicoes): string {
            $indice = (int) $partes[1] - 1;
            $item = $this->contadores[$lista][$indice] ?? ($definicoes[$indice]['inicio'] ?? 1);

            return self::formatar($item, $definicoes[$indice]['formato'] ?? 'decimal');
        }, $definicoes[$nivel]['texto']);
    }

    private static function valor(DOMXPath $xpath, string $caminho, DOMElement $contexto): ?string
    {
        $no = $xpath->query($caminho, $contexto)?->item(0);

        return $no instanceof DOMElement && $no->hasAttributeNS(self::W, 'val') ? $no->getAttributeNS(self::W, 'val') : null;
    }

    private static function formatar(int $item, string $formato): string
    {
        return match ($formato) {
            'lowerLetter' => self::letra($item),
            'upperLetter' => strtoupper(self::letra($item)),
            'lowerRoman' => strtolower(self::romano($item)),
            'upperRoman' => self::romano($item),
            default => (string) $item,
        };
    }

    private static function letra(int $item): string
    {
        return chr(ord('a') + (max(1, $item) - 1) % 26);
    }

    private static function romano(int $item): string
    {
        // Fora do que o romano escreve (I a MMMCMXCIX) vai em algarismos: sem laco de milhoes de "M".
        if ($item < 1 || $item > 3999) {
            return (string) $item;
        }

        $valores = ['M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90, 'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1];
        $romano = '';

        foreach ($valores as $simbolo => $valor) {
            while ($item >= $valor) {
                $romano .= $simbolo;
                $item -= $valor;
            }
        }

        return $romano;
    }
}
