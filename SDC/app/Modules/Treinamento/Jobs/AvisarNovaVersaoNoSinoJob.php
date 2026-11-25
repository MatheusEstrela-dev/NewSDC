<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Jobs;

use App\Modules\Notificacoes\Services\NotificacaoDispatcher;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\Versoes\AvisoDeNovaVersao;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Leva ao sino o aviso de versao nova, para os mesmos destinatarios do e-mail
 * (AvisoDeNovaVersao), fora do request de publicar.
 *
 * Carrega so ids: o curso e relido no worker e o card sai pelo
 * NotificacaoDispatcher, que aplica a preferencia de cada um e o filtro de
 * canais da spec. Um job cobre o leque inteiro, nunca um por pessoa.
 * afterCommit: o worker nunca ve uma publicacao que ainda pode ser desfeita.
 */
class AvisarNovaVersaoNoSinoJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    /**
     * @param  list<int>  $usuarios  ids de App\Models\User
     */
    public function __construct(
        public readonly int $treinamentoId,
        public readonly array $usuarios,
    ) {
        $this->onQueue((string) config('notificacoes.entrega.fila', 'notificacoes'));
        $this->afterCommit();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return (array) config('notificacoes.entrega.backoff_segundos', [10, 30, 60]);
    }

    public function handle(AvisoDeNovaVersao $aviso, NotificacaoDispatcher $dispatcher): void
    {
        $nova = Treinamento::query()->find($this->treinamentoId);

        if ($nova === null || $this->usuarios === []) {
            return;
        }

        $dispatcher->enviar($aviso->cardDoSino($nova), $this->usuarios);
    }
}
