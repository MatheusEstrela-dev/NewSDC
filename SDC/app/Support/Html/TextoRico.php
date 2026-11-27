<?php

declare(strict_types=1);

namespace App\Support\Html;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Texto rico dos campos editados com a barra de formatacao (descricao do item do Treinamento).
 *
 * Lista fechada: so a formatacao que a barra produz sobrevive (negrito, italico, sublinhado,
 * tachado, subscrito, sobrescrito, listas, paragrafo e quebra). Cor, realce e tamanho sao classes
 * de uma paleta fixa, nunca estilo inline; link, imagem e evento nao passam. Script, estilo e
 * embutidos saem com o conteudo; as demais tags viram so o que tem dentro. Texto puro (descricoes
 * antigas) vira paragrafos escapados, um por linha. Roda ao gravar e ao exibir.
 */
final class TextoRico
{
    /** Paletas da barra: o editor (EditorDeTexto) e o CSS (.texto-rico) usam os mesmos nomes. */
    public const CORES = ['vermelho', 'laranja', 'verde', 'azul', 'roxo', 'cinza'];

    public const REALCES = ['amarelo', 'verde', 'azul', 'rosa'];

    public const TAMANHOS = ['pequeno', 'grande', 'maior'];

    private const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'ul', 'ol', 'li', 'span', 'mark'];

    /** Saem inteiras, com o que tiverem dentro. */
    private const DESCARTADAS = [
        'script', 'style', 'iframe', 'frame', 'object', 'embed', 'template', 'noscript', 'svg', 'math',
        'img', 'picture', 'video', 'audio', 'canvas', 'form', 'input', 'button', 'select', 'textarea',
        'link', 'meta', 'base', 'head', 'title',
    ];

    public static function limpar(?string $texto): string
    {
        $texto = trim((string) $texto);

        if ($texto === '') {
            return '';
        }

        // HTML so com tag fechada por ">": a descricao antiga em texto puro com "x<y" nao perde o resto.
        if (! preg_match('/<[a-zA-Z\/!][^<>]*>/', $texto)) {
            return self::deTextoPuro($texto);
        }

        $documento = HTMLDocument::createFromString('<!DOCTYPE html><body>'.$texto.'</body>', LIBXML_NOERROR, 'UTF-8');
        $corpo = $documento->body;
        self::limparFilhos($corpo);

        $html = '';
        foreach ($corpo->childNodes as $no) {
            $html .= $documento->saveHtml($no);
        }

        return trim(strip_tags($html)) === '' ? '' : $html;
    }

    private static function deTextoPuro(string $texto): string
    {
        $linhas = array_filter(array_map('trim', preg_split('/\R/u', $texto) ?: []), fn (string $linha) => $linha !== '');

        return implode('', array_map(
            fn (string $linha) => '<p>'.htmlspecialchars($linha, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8').'</p>',
            $linhas,
        ));
    }

    private static function limparFilhos(Node $pai): void
    {
        // Copia: o laco remove e substitui filhos.
        foreach (iterator_to_array($pai->childNodes) as $no) {
            if ($no instanceof Text) {
                continue;
            }

            if (! $no instanceof Element) {
                $no->remove();

                continue;
            }

            $tag = strtolower($no->localName);

            if (in_array($tag, self::DESCARTADAS, true)) {
                $no->remove();

                continue;
            }

            self::limparFilhos($no);

            if (! in_array($tag, self::TAGS, true)) {
                self::desembrulhar($no);

                continue;
            }

            self::limparAtributos($no, $tag);
        }
    }

    /** Nenhum atributo fica, so a classe da paleta em span/mark; sem ela, o span/mark vira o texto. */
    private static function limparAtributos(Element $elemento, string $tag): void
    {
        $comPaleta = $tag === 'span' || $tag === 'mark';
        $classes = $comPaleta ? self::classesDaPaleta($elemento, $tag) : [];

        foreach (iterator_to_array($elemento->attributes) as $atributo) {
            $elemento->removeAttribute($atributo->name);
        }

        if (! $comPaleta) {
            return;
        }

        if ($classes === []) {
            self::desembrulhar($elemento);

            return;
        }

        $elemento->setAttribute('class', implode(' ', $classes));
    }

    /** @return list<string> */
    private static function classesDaPaleta(Element $elemento, string $tag): array
    {
        $permitidas = $tag === 'mark'
            ? array_map(fn (string $nome) => "tt-realce-{$nome}", self::REALCES)
            : [
                ...array_map(fn (string $nome) => "tt-cor-{$nome}", self::CORES),
                ...array_map(fn (string $nome) => "tt-tam-{$nome}", self::TAMANHOS),
            ];

        $declaradas = preg_split('/\s+/', trim((string) $elemento->getAttribute('class'))) ?: [];

        return array_values(array_intersect($declaradas, $permitidas));
    }

    private static function desembrulhar(Element $elemento): void
    {
        $elemento->replaceWith(...iterator_to_array($elemento->childNodes));
    }
}
