<?php

declare(strict_types=1);

namespace App\Modules\Alertas\Services;

use App\Modules\Alertas\Contracts\ProvedorDeDisparo;
use App\Modules\Alertas\Enums\CanalAlerta;
use App\Modules\Alertas\Models\Alerta;
use App\Modules\Alertas\Services\Provedores\ProvedorNaoConfigurado;
use InvalidArgumentException;

/**
 * Resolve o provedor de cada canal a partir de config('alertas.disparo').
 *
 * Por canal, e nao um binding unico da interface: SMS 40199 e DCA sao
 * fornecedores diferentes, com contratos diferentes, e um pode entrar antes do
 * outro. Trocar de fornecedor e mudar a env ALERTAS_{CANAL}_PROVEDOR e
 * registrar a classe em alertas.disparo.provedores; nenhum chamador muda.
 *
 * Sem estado e sem guardar o container: o provedor e montado a cada chamada
 * pelo app() corrente, que sob Octane e o sandbox do request.
 */
final class ProvedoresDeDisparo
{
    public function para(CanalAlerta $canal): ProvedorDeDisparo
    {
        $chave = (string) config("alertas.disparo.canal.{$canal->value}", 'nao_configurado');
        $classe = config("alertas.disparo.provedores.{$chave}", ProvedorNaoConfigurado::class);

        if (! is_string($classe) || ! is_subclass_of($classe, ProvedorDeDisparo::class)) {
            // Erro de deploy (env com chave que nao existe): melhor falhar alto
            // do que cair em silencio no "nao configurado".
            throw new InvalidArgumentException("Provedor de disparo '{$chave}' do canal {$canal->value} nao esta registrado em alertas.disparo.provedores.");
        }

        return app()->make($classe, ['canal' => $canal]);
    }

    /**
     * Por que o botao de disparo deste alerta esta travado; null quando nada
     * impede. Hoje sempre devolve motivo: mesmo com provedor configurado, a
     * rota de disparo ainda nao existe.
     */
    public function motivoDoBloqueio(Alerta $alerta): ?string
    {
        if (! $alerta->status->podeDisparar()) {
            return "Alerta com status '{$alerta->status->rotulo()}' nao pode ser disparado de novo.";
        }

        $semIntegracao = [];

        foreach ((array) $alerta->canais as $valor) {
            $canal = CanalAlerta::tryFrom((string) $valor);

            if ($canal !== null && ! $this->para($canal)->disponivel()) {
                $semIntegracao[] = $canal->rotulo();
            }
        }

        if ($semIntegracao !== []) {
            return 'Integracao com a API de disparo ainda nao configurada para: '.implode(', ', $semIntegracao).'.';
        }

        return 'Disparo pela tela ainda nao implementado: aguardando a documentacao da API.';
    }
}
