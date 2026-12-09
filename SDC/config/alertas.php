<?php

declare(strict_types=1);

/*
 * Modulo de Alertas a populacao (SMS e DCA).
 *
 * Tipo de risco e nivel NAO estao aqui: vem de config('geoespacial.dominios'),
 * a mesma lista que classifica as camadas de risco. Um alerta geologico e uma
 * camada geologica falam do mesmo dominio, e duas listas divergiriam.
 */
return [
    'canais' => [
        // SMS 40199: chega a quem cadastrou o CEP. Limites do padrao GSM; o
        // contador da tela troca para UCS-2 quando ha acento.
        'sms' => [
            'rotulo' => 'SMS 40199',
            'descricao' => 'Mensagem de texto para quem cadastrou o CEP no 40199.',
            'max_segmentos' => (int) env('ALERTAS_SMS_MAX_SEGMENTOS', 1),
        ],
        // Defesa Civil Alerta (cell broadcast): toca em todo aparelho dentro do
        // poligono, sem cadastro. Limite provisorio ate o contrato da API.
        'dca' => [
            'rotulo' => 'Defesa Civil Alerta (DCA)',
            'descricao' => 'Cell broadcast: alerta sonoro em todo celular dentro da area, sem cadastro.',
            'max_caracteres' => (int) env('ALERTAS_DCA_MAX_CARACTERES', 1000),
            'severidades' => [
                'extrema' => 'Alerta extremo',
                'severa' => 'Alerta severo',
            ],
        ],
    ],

    /*
     * Texto inicial por dominio. {nivel} vira o rotulo do nivel escolhido.
     * O geologico e o texto em uso nos boletins da CEDEC; os demais sao ponto
     * de partida e o operador ajusta na tela.
     */
    'modelos_mensagem' => [
        'geologico' => 'ALERTA DE RISCO GEOLÓGICO: Risco {nivel} de Deslizamentos. Atente-se a locais de encostas, quedas de muro e desabamentos.',
        'hidro' => 'ALERTA DE RISCO HIDROLÓGICO: Risco {nivel} de Inundações e Enxurradas. Evite margens de rios e córregos.',
        'meteorologico' => 'ALERTA METEOROLÓGICO: Risco {nivel} de Chuvas Intensas e Ventos Fortes. Procure abrigo seguro.',
    ],

    'niveis_rotulo' => [
        'baixo' => 'Baixo',
        'moderado' => 'Moderado',
        'alto' => 'Alto',
        'muito_alto' => 'Muito Alto',
    ],

    // Disco do KML/KMZ original de cada alerta (config/filesystems.php). E a
    // prova do que foi disparado: o hash gravado no alerta aponta para ele.
    'disco' => env('ALERTAS_DISCO', 'alertas'),

    /*
     * Disparo: qual provedor atende cada canal (Services\ProvedoresDeDisparo).
     *
     * Fora de 'canais' de proposito: aquele bloco desce inteiro para a tela
     * (CanalAlerta::paraTela), e qual fornecedor esta ligado nao e assunto do
     * navegador. Ate a doc das APIs chegar, os dois canais ficam em
     * 'nao_configurado'. Integracao nova = classe que implementa
     * Contracts\ProvedorDeDisparo, registrada em 'provedores', e a env do canal
     * apontando para a chave dela.
     */
    'disparo' => [
        'canal' => [
            'sms' => env('ALERTAS_SMS_PROVEDOR', 'nao_configurado'),
            'dca' => env('ALERTAS_DCA_PROVEDOR', 'nao_configurado'),
        ],
        'provedores' => [
            'nao_configurado' => App\Modules\Alertas\Services\Provedores\ProvedorNaoConfigurado::class,
        ],
    ],
];
