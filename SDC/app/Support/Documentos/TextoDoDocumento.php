<?php

declare(strict_types=1);

namespace App\Support\Documentos;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

/**
 * Texto de um PDF ou de um Word (.docx), uma linha por paragrafo.
 *
 * PDF: `pdftotext` (poppler, presente na imagem do app, o mesmo do "Ler PDF" do PAE); PDF
 * escaneado volta vazio. Word: o XML do .docx, com a numeracao automatica de listas ("a)", "1.")
 * escrita no comeco do paragrafo, porque no Word ela nao faz parte do texto. Null quando o formato
 * nao e lido ou a leitura falha.
 */
final class TextoDoDocumento
{
    private const TEMPO_LIMITE_SEGUNDOS = 30;

    /** Prova nao passa disso; o resto do PDF nem e lido (tempo e memoria do worker). */
    private const PAGINAS_MAXIMAS = 200;

    /** Teto de cada parte XML descompactada (contra .docx que infla); a de uma prova tem poucas centenas de KB. */
    private const XML_MAXIMO_BYTES = 10 * 1024 * 1024;

    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public static function extrair(string $caminho, string $extensao): ?string
    {
        return match (strtolower($extensao)) {
            'pdf' => self::doPdf($caminho),
            'docx' => self::doDocx($caminho),
            default => null,
        };
    }

    public static function doPdf(string $caminho): ?string
    {
        $binario = (new ExecutableFinder())->find('pdftotext');
        if ($binario === null) {
            return null;
        }

        $processo = new Process([$binario, '-enc', 'UTF-8', '-nopgbrk', '-l', (string) self::PAGINAS_MAXIMAS, $caminho, '-']);
        $processo->setTimeout(self::TEMPO_LIMITE_SEGUNDOS);

        try {
            $processo->run();
        } catch (Throwable) {
            return null;
        }

        return $processo->isSuccessful() ? $processo->getOutput() : null;
    }

    public static function doDocx(string $caminho): ?string
    {
        $zip = new ZipArchive();
        if ($zip->open($caminho) !== true) {
            return null;
        }

        $documento = self::parteDoZip($zip, 'word/document.xml');
        $numeracao = self::parteDoZip($zip, 'word/numbering.xml');
        $zip->close();

        if ($documento === null) {
            return null;
        }

        $xml = self::xml($documento);
        if ($xml === null) {
            return null;
        }

        $rotulos = new NumeracaoDoWord($numeracao === null ? null : self::xml($numeracao));
        $xpath = self::xpath($xml);
        $linhas = [];

        foreach ($xpath->query('//w:body//w:p') ?: [] as $paragrafo) {
            /** @var DOMElement $paragrafo */
            $texto = self::textoDoParagrafo($xpath, $paragrafo);
            $rotulo = $rotulos->rotuloDe($xpath, $paragrafo);
            $linhas[] = $rotulo !== null && trim($texto) !== '' ? $rotulo.' '.$texto : $texto;
        }

        return implode("\n", $linhas);
    }

    private static function parteDoZip(ZipArchive $zip, string $nome): ?string
    {
        $info = $zip->statName($nome);
        if ($info === false || $info['size'] > self::XML_MAXIMO_BYTES) {
            return null;
        }

        $conteudo = $zip->getFromName($nome);

        return $conteudo === false ? null : $conteudo;
    }

    /**
     * XML sem DTD e sem rede. O Word nunca grava DOCTYPE; com ele, uma entidade interna se expande a
     * cada referencia ao ler o texto (mesmo sem LIBXML_NOENT) e o documento incha ate derrubar o worker.
     */
    public static function xml(string $conteudo): ?DOMDocument
    {
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $conteudo) === 1) {
            return null;
        }

        $documento = new DOMDocument();
        $anterior = libxml_use_internal_errors(true);
        $ok = $documento->loadXML($conteudo, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);

        return $ok ? $documento : null;
    }

    public static function xpath(DOMDocument $documento): DOMXPath
    {
        $xpath = new DOMXPath($documento);
        $xpath->registerNamespace('w', self::W);

        return $xpath;
    }

    private static function textoDoParagrafo(DOMXPath $xpath, DOMElement $paragrafo): string
    {
        $texto = '';

        foreach ($xpath->query('.//w:t | .//w:tab | .//w:br | .//w:cr', $paragrafo) ?: [] as $no) {
            $texto .= match ($no->localName) {
                't' => $no->textContent,
                'tab' => "\t",
                default => "\n",
            };
        }

        return $texto;
    }
}
