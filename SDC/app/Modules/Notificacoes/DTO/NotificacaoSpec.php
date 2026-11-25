<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\DTO;

use InvalidArgumentException;

/**
 * Descreve UMA notificacao a ser entregue, sem saber quem recebe nem por qual
 * canal. E o contrato que os gatilhos de dominio preenchem: eles nao conhecem
 * inbox, fila, websocket ou preferencia de usuario.
 *
 * No maximo o gatilho restringe os canais (canais), no vocabulario da tela de
 * preferencias; quem traduz isso em canal de entrega e o despachante.
 *
 * O payload e deliberadamente enxuto (titulo, mensagem curta e referencia de
 * acao). Icone e cor sao responsabilidade do frontend, a partir de tipo.
 */
final readonly class NotificacaoSpec
{
    public const TIPOS = ['info', 'success', 'warning', 'error', 'urgent'];

    /**
     * @param  string  $modulo    slug de config('notificacoes.modulos'), define preferencia e janela
     * @param  string|null  $groupKey  assunto para agrupamento, no formato "modulo:identificador".
     *                                 Null desliga o agrupamento desta notificacao.
     * @param  list<string>|null  $canais  filtro opcional, nas chaves de config('notificacoes.canais')
     *                                     (canal_sistema, canal_email...). So restringe o que a
     *                                     preferencia do destinatario liga, nunca amplia. Null = todos.
     */
    public function __construct(
        public string $modulo,
        public string $titulo,
        public string $mensagem,
        public string $tipo = 'info',
        public ?string $groupKey = null,
        public ?string $acaoUrl = null,
        public ?string $acaoTexto = null,
        public ?array $canais = null,
    ) {
        if (!in_array($this->tipo, self::TIPOS, true)) {
            throw new InvalidArgumentException(
                "Tipo de notificacao invalido: {$this->tipo}. Esperado um de: ".implode(', ', self::TIPOS)
            );
        }

        if ($this->titulo === '' || $this->mensagem === '') {
            throw new InvalidArgumentException('Notificacao exige titulo e mensagem.');
        }

        if ($this->canais !== null) {
            $this->validarCanais($this->canais);
        }
    }

    /**
     * Notificacao urgente entra na fila de maior prioridade.
     */
    public function ehUrgente(): bool
    {
        return $this->tipo === 'urgent';
    }

    /**
     * Copia da spec com outro group_key. Usado quando a janela do modulo e zero:
     * o dispatcher zera a chave para que a linha nunca seja agrupada.
     */
    public function semAgrupamento(): self
    {
        return new self(
            modulo: $this->modulo,
            titulo: $this->titulo,
            mensagem: $this->mensagem,
            tipo: $this->tipo,
            groupKey: null,
            acaoUrl: $this->acaoUrl,
            acaoTexto: $this->acaoTexto,
            canais: $this->filtroDeCanais(),
        );
    }

    /**
     * Filtro de canais, ou null quando nao ha. Le com ?? porque a spec viaja
     * serializada nos jobs: a enfileirada antes deste campo existir chega sem
     * ele, e o acesso direto a propriedade nao inicializada derrubaria o job.
     *
     * @return list<string>|null
     */
    public function filtroDeCanais(): ?array
    {
        return $this->canais ?? null;
    }

    /**
     * Filtro vazio nao entregaria nada, e canal fora do vocabulario (erro de
     * digitacao) seria ignorado em silencio: falha aqui, no gatilho, e nao na fila.
     *
     * @param  array<mixed>  $canais
     */
    private function validarCanais(array $canais): void
    {
        $conhecidos = array_keys((array) config('notificacoes.canais', []));
        $desconhecidos = array_diff($canais, $conhecidos);

        if ($canais === [] || $desconhecidos !== []) {
            throw new InvalidArgumentException(
                'Filtro de canais invalido: ['.implode(', ', $canais).']. Esperado um ou mais de: '.implode(', ', $conhecidos)
            );
        }
    }
}
