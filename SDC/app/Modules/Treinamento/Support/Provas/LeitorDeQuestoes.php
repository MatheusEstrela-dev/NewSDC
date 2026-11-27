<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Support\Provas;

/**
 * Monta questoes de multipla escolha a partir do texto de um PDF ou Word (importar prova).
 *
 * Pensado sobre as provas da CEDEC (pdftotext de arquivos do Word), sem depender delas:
 *  - questao: "Questao N" (com ou sem tema entre parenteses); sem esse padrao no texto, "N." ou
 *    "N)" com o numero seguinte, para listas dentro do enunciado nao virarem questao;
 *  - alternativas: "a)" a "j)", sempre a letra seguinte, juntando as linhas quebradas;
 *  - correta: marca na alternativa ("(X)", "*", "(correta)"), "Resposta: B" depois da questao ou o
 *    gabarito no fim ("1. Gabarito: B Justificativa: ...", "Gabarito: 1-B, 2-C");
 *  - cabecalho e rodape: as linhas iguais que se repetem pelas paginas saem.
 *
 * Nao grava nada: devolve a leitura para o professor conferir, como o "Ler PDF" do PAE.
 */
final class LeitorDeQuestoes
{
    private const REPETICOES_DE_CABECALHO = 3;

    private const TAMANHO_MINIMO_DE_CABECALHO = 12;

    private const QUESTAO_POR_TITULO = '/^\s*quest[ãa]o\s*(?:n[º°o.]?\s*)?(\d{1,3})\b\s*(?:\([^)]*\))?\s*[:.\-–]?\s*(.*)$/iu';

    private const QUESTAO_NUMERADA = '/^\s*(\d{1,3})\s*[.)\-–]\s+(\S.*)$/u';

    private const ALTERNATIVA = '/^\s*\(?([a-jA-J])\s*[).\-–]\s*(.*)$/u';

    private const RESPOSTA_DA_QUESTAO = '/^\s*(?:gabarito|resposta(?:\s+correta)?|alternativa\s+correta|letra\s+correta)\s*:?\s*\(?([a-jA-J])\)?\s*\.?\s*$/iu';

    private const INICIO_DO_GABARITO = '/^\s*(?:gabarito|respostas\b)/iu';

    private const ENTRADA_DO_GABARITO = '/^\s*(\d{1,3})\s*[.)\-–]\s*(?:gabarito|resposta)\s*:?\s*\(?([a-jA-J])\)?(?=[\s.,;]|$)\s*[.,;]?\s*(.*)$/iu';

    private const PAR_DO_GABARITO = '/(?<![\d\p{L}])(\d{1,3})\s*[.)\-–:]\s*\(?([a-jA-J])\)?(?![\p{L}\d])/u';

    /** Item de lista dentro do enunciado: fica em linha propria. */
    private const ITEM_DE_LISTA = '/^\s*(?:\d{1,3}\s*[.)\-–]\s|[IVXLC]{1,5}\s*[.)\-–:]\s|[Ss]itua[çc][ãa]o\s+(?:[IVXLC]{1,5}|\d{1,3})\b|[•▪◦●]\s)/u';

    private const MARCA_NO_INICIO = '/^\s*(?:\(\s*[xX✓✔]\s*\)|\[\s*[xX✓✔]\s*\]|[*✓✔])\s*/u';

    // No fim so a marca explicita: um asterisco ali costuma ser nota de rodape.
    private const MARCA_NO_FIM = '/\s*(?:\(\s*(?:correta|certa|[xX])\s*\)|[✓✔])\s*$/iu';

    /**
     * @return array{
     *     questoes: list<array{numero: int, enunciado: string, alternativas: list<array{texto: string, correta: bool}>, comentario: ?string, avisos: list<string>}>,
     *     avisos: list<string>
     * }
     */
    public static function ler(string $texto): array
    {
        $linhas = self::linhasSemCabecalho($texto);
        [$corpo, $secaoDoGabarito] = self::separarGabarito($linhas);
        [$gabarito, $comentarios] = self::lerGabarito($secaoDoGabarito);

        $questoes = array_map(
            fn (array $questao) => self::fechar($questao, $gabarito, $comentarios),
            self::lerQuestoes($corpo),
        );

        $avisos = [];
        if ($questoes === []) {
            $avisos[] = 'Nenhuma questão encontrada. As questões precisam estar numeradas ("Questão 1" ou "1.") e as alternativas com letra ("a)").';
        } elseif ($gabarito !== [] && count($gabarito) !== count($questoes)) {
            $avisos[] = 'O gabarito tem '.count($gabarito).' resposta(s) para '.count($questoes).' questão(ões): confira a correta de cada uma.';
        }

        return ['questoes' => $questoes, 'avisos' => $avisos];
    }

    /**
     * Linhas do texto sem o cabecalho e o rodape das paginas: as linhas iguais que aparecem
     * varias vezes. Linha que comeca como questao ou alternativa nunca sai ("e) Nenhuma das
     * anteriores" pode se repetir de verdade).
     *
     * @return list<string>
     */
    private static function linhasSemCabecalho(string $texto): array
    {
        $texto = str_replace(["\r\n", "\r", "\f", "\u{00A0}"], ["\n", "\n", "\n", ' '], $texto);
        // O marcador de lista do Word (fontes Symbol e Wingdings) chega como caractere de uso
        // privado; no PDF ele costuma vir numa linha sozinha, longe do texto, e vira linha em branco.
        $texto = (string) preg_replace('/\p{Co}/u', '•', $texto);
        $linhas = array_map(
            fn (string $linha) => preg_match('/^[\s•▪◦●]*$/u', $linha) === 1 ? '' : rtrim($linha),
            explode("\n", $texto),
        );

        $vezes = [];
        foreach ($linhas as $linha) {
            $chave = trim($linha);
            if (mb_strlen($chave) >= self::TAMANHO_MINIMO_DE_CABECALHO) {
                $vezes[$chave] = ($vezes[$chave] ?? 0) + 1;
            }
        }

        $repetidas = [];
        foreach ($vezes as $chave => $quantas) {
            if ($quantas >= self::REPETICOES_DE_CABECALHO && ! self::comecaQuestaoOuAlternativa((string) $chave)) {
                $repetidas[(string) $chave] = true;
            }
        }

        return array_values(array_filter($linhas, fn (string $linha) => ! isset($repetidas[trim($linha)])));
    }

    private static function comecaQuestaoOuAlternativa(string $linha): bool
    {
        return preg_match(self::QUESTAO_POR_TITULO, $linha) === 1
            || preg_match(self::QUESTAO_NUMERADA, $linha) === 1
            || preg_match(self::ALTERNATIVA, $linha) === 1;
    }

    /**
     * O gabarito comeca na primeira linha "Gabarito..."/"Respostas..." depois da primeira questao
     * que nao seja a resposta de uma questao so ("Gabarito: B").
     *
     * @param  list<string>  $linhas
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function separarGabarito(array $linhas): array
    {
        $viuQuestao = false;

        foreach ($linhas as $indice => $linha) {
            if (! $viuQuestao) {
                $viuQuestao = preg_match(self::QUESTAO_POR_TITULO, $linha) === 1 || preg_match(self::QUESTAO_NUMERADA, $linha) === 1;

                continue;
            }

            if (preg_match(self::INICIO_DO_GABARITO, $linha) === 1 && preg_match(self::RESPOSTA_DA_QUESTAO, $linha) !== 1) {
                return [array_slice($linhas, 0, $indice), array_slice($linhas, $indice)];
            }
        }

        return [$linhas, []];
    }

    /**
     * Gabarito comentado ("1. Gabarito: B Justificativa: ...", o comentario vai ate a linha em
     * branco) ou compacto ("1-B, 2-C").
     *
     * @param  list<string>  $linhas
     * @return array{0: array<int, string>, 1: array<int, string>} letra e comentario por numero
     */
    private static function lerGabarito(array $linhas): array
    {
        $letras = [];
        $comentarios = [];
        $atual = null;

        foreach ($linhas as $linha) {
            if (preg_match(self::ENTRADA_DO_GABARITO, $linha, $partes) === 1) {
                $atual = (int) $partes[1];
                $letras[$atual] = strtolower($partes[2]);
                $comentarios[$atual] = trim((string) preg_replace('/^\s*justificativa\s*:?\s*/iu', '', $partes[3]));

                continue;
            }

            if (trim($linha) === '') {
                $atual = null;

                continue;
            }

            if ($atual !== null) {
                $comentarios[$atual] = trim($comentarios[$atual].' '.trim($linha));
            }
        }

        if ($letras === [] && $linhas !== []) {
            preg_match_all(self::PAR_DO_GABARITO, implode("\n", $linhas), $pares, PREG_SET_ORDER);
            foreach ($pares as $par) {
                $letras[(int) $par[1]] ??= strtolower($par[2]);
            }
        }

        return [$letras, array_filter($comentarios, fn (string $comentario) => $comentario !== '')];
    }

    /**
     * @param  list<string>  $linhas
     * @return list<array{numero: int, enunciado: list<string>, alternativas: list<array{letra: string, texto: string}>, resposta: ?string}>
     */
    private static function lerQuestoes(array $linhas): array
    {
        $porTitulo = preg_grep(self::QUESTAO_POR_TITULO, $linhas) !== [];
        $questoes = [];
        $atual = null;
        $quebra = false;

        foreach ($linhas as $linha) {
            $inicio = self::inicioDeQuestao($linha, $porTitulo, $atual);
            if ($inicio !== null) {
                if ($atual !== null) {
                    $questoes[] = $atual;
                }
                $atual = ['numero' => $inicio[0], 'enunciado' => [], 'alternativas' => [], 'resposta' => null];
                if ($inicio[1] !== '') {
                    $atual['enunciado'][] = $inicio[1];
                }
                $quebra = false;

                continue;
            }

            if ($atual === null) {
                continue;
            }

            if (trim($linha) === '') {
                $quebra = true;

                continue;
            }

            if (preg_match(self::RESPOSTA_DA_QUESTAO, $linha, $partes) === 1) {
                $atual['resposta'] = strtolower($partes[1]);
                $quebra = false;

                continue;
            }

            $esperada = chr(ord('a') + count($atual['alternativas']));
            if (preg_match(self::ALTERNATIVA, $linha, $partes) === 1 && strtolower($partes[1]) === $esperada) {
                $atual['alternativas'][] = ['letra' => $esperada, 'texto' => trim($partes[2])];
                $quebra = false;

                continue;
            }

            $atual = $atual['alternativas'] === []
                ? self::continuarEnunciado($atual, $linha, $quebra)
                : self::continuarAlternativa($atual, $linha, $quebra);
            $quebra = false;
        }

        if ($atual !== null) {
            $questoes[] = $atual;
        }

        return $questoes;
    }

    /** @return array{0: int, 1: string}|null numero e o resto da linha (comeco do enunciado) */
    private static function inicioDeQuestao(string $linha, bool $porTitulo, ?array $atual): ?array
    {
        if ($porTitulo) {
            return preg_match(self::QUESTAO_POR_TITULO, $linha, $partes) === 1 ? [(int) $partes[1], trim($partes[2])] : null;
        }

        if (preg_match(self::QUESTAO_NUMERADA, $linha, $partes) !== 1) {
            return null;
        }

        // Sem "Questao N", so e questao nova o numero seguinte depois das alternativas da anterior.
        $numero = (int) $partes[1];
        if ($atual !== null && ($atual['alternativas'] === [] || $numero !== $atual['numero'] + 1)) {
            return null;
        }

        return [$numero, trim($partes[2])];
    }

    private static function continuarEnunciado(array $questao, string $linha, bool $quebra): array
    {
        $texto = trim($linha);
        $anterior = end($questao['enunciado']);

        if ($anterior === false || $quebra || preg_match(self::ITEM_DE_LISTA, $texto) === 1 || str_ends_with($anterior, ':')) {
            $questao['enunciado'][] = $texto;
        } else {
            $questao['enunciado'][array_key_last($questao['enunciado'])] = $anterior.' '.$texto;
        }

        return $questao;
    }

    /**
     * Linha que nao abre alternativa continua a ultima. Depois de linha em branco, se a anterior ja
     * terminou a frase, e outra coisa (titulo de bloco, sobra de pagina) e fica de fora.
     */
    private static function continuarAlternativa(array $questao, string $linha, bool $quebra): array
    {
        $ultima = array_key_last($questao['alternativas']);
        $texto = $questao['alternativas'][$ultima]['texto'];

        if ($quebra && preg_match('/[.?!;:]$/u', $texto) === 1) {
            return $questao;
        }

        $questao['alternativas'][$ultima]['texto'] = trim($texto.' '.trim($linha));

        return $questao;
    }

    /**
     * Texto final da questao, a correta (marca na alternativa, resposta logo depois, gabarito) e
     * os avisos para o professor conferir.
     *
     * @param  array<int, string>  $gabarito
     * @param  array<int, string>  $comentarios
     * @return array{numero: int, enunciado: string, alternativas: list<array{texto: string, correta: bool}>, comentario: ?string, avisos: list<string>}
     */
    private static function fechar(array $questao, array $gabarito, array $comentarios): array
    {
        $alternativas = [];
        $marcadas = [];

        foreach ($questao['alternativas'] as $indice => $alternativa) {
            $texto = $alternativa['texto'];
            $semMarca = (string) preg_replace([self::MARCA_NO_INICIO, self::MARCA_NO_FIM], '', $texto);
            if ($semMarca !== $texto) {
                $marcadas[] = $indice;
            }
            $alternativas[] = ['texto' => self::espacos($semMarca), 'correta' => false];
        }

        $letra = $marcadas !== [] ? null : ($questao['resposta'] ?? ($gabarito[$questao['numero']] ?? null));
        $indiceDaLetra = $letra === null ? null : ord($letra) - ord('a');

        $avisos = [];
        if (count($alternativas) < 2) {
            $avisos[] = 'Menos de duas alternativas: confira se a questão foi lida inteira.';
        }

        if (count($marcadas) > 1) {
            $avisos[] = 'Mais de uma alternativa marcada como correta: deixe só uma.';
        } elseif (count($marcadas) === 1) {
            $alternativas[$marcadas[0]]['correta'] = true;
        } elseif ($indiceDaLetra !== null && isset($alternativas[$indiceDaLetra])) {
            $alternativas[$indiceDaLetra]['correta'] = true;
        } elseif ($letra !== null) {
            $avisos[] = 'O gabarito aponta a letra '.strtoupper($letra).', que esta questão não tem: marque a correta.';
        } else {
            $avisos[] = 'Sem resposta correta no arquivo: marque a correta.';
        }

        return [
            'numero' => $questao['numero'],
            'enunciado' => implode("\n", array_map(fn (string $paragrafo) => self::espacos($paragrafo), $questao['enunciado'])),
            'alternativas' => $alternativas,
            'comentario' => $comentarios[$questao['numero']] ?? null,
            'avisos' => $avisos,
        ];
    }

    private static function espacos(string $texto): string
    {
        return trim((string) preg_replace('/[ \t]+/u', ' ', $texto));
    }
}
