<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Support;

/**
 * Contagem de SMS como a operadora conta. Espelho EXATO de
 * resources/js/Composables/useContadorSms.js: se a tela diz "1 mensagem" e o
 * servidor recusa (ou o contrario), o operador perde a confianca nos dois.
 * Mudou um, mude o outro.
 *
 * Um unico caractere fora do alfabeto GSM 03.38 (o "O" acentuado de
 * GEOLOGICO, o "c" cedilha) troca a mensagem INTEIRA para UCS-2, e o segmento
 * cai de 160 para 70 caracteres.
 */
final class ContadorSms
{
    private const GSM_BASICO = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?"
        .'¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';

    // Tabela de extensao: cada um ocupa 2 posicoes (ESC + caractere).
    private const GSM_EXTENSAO = "^{}\\[~]|€\f";

    private const LIMITES = [
        'GSM-7' => ['unico' => 160, 'parte' => 153],
        'UCS-2' => ['unico' => 70, 'parte' => 67],
    ];

    /** @var array<string, true>|null */
    private static ?array $basico = null;

    /** @var array<string, true>|null */
    private static ?array $extensao = null;

    /**
     * @return array{codificacao: string, unidades: int, segmentos: int}
     */
    public static function analisar(string $texto): array
    {
        self::$basico ??= array_fill_keys(mb_str_split(self::GSM_BASICO), true);
        self::$extensao ??= array_fill_keys(mb_str_split(self::GSM_EXTENSAO), true);

        $unidadesGsm = 0;
        $ehGsm = true;

        foreach (mb_str_split($texto) as $caractere) {
            if (isset(self::$basico[$caractere])) {
                $unidadesGsm += 1;
            } elseif (isset(self::$extensao[$caractere])) {
                $unidadesGsm += 2;
            } else {
                $ehGsm = false;
                break;
            }
        }

        $codificacao = $ehGsm ? 'GSM-7' : 'UCS-2';
        // UCS-2 conta unidade UTF-16 (o .length do JS): emoji ocupa 2.
        $unidades = $ehGsm ? $unidadesGsm : self::unidadesUtf16($texto);
        $limite = self::LIMITES[$codificacao];

        $segmentos = match (true) {
            $unidades === 0 => 0,
            $unidades <= $limite['unico'] => 1,
            default => (int) ceil($unidades / $limite['parte']),
        };

        return ['codificacao' => $codificacao, 'unidades' => $unidades, 'segmentos' => $segmentos];
    }

    /** Tamanho como o String.length do JS conta (unidades UTF-16). */
    public static function unidadesUtf16(string $texto): int
    {
        return intdiv(strlen(mb_convert_encoding($texto, 'UTF-16LE', 'UTF-8')), 2);
    }
}
