<?php

declare(strict_types=1);

namespace App\Modules\Rat\Services;

use App\Modules\Rat\DTOs\RatBoDTO;
use App\Modules\Rat\Models\RatOcorrencia;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RatOcorrenciaService
{
    public function __construct(private readonly RatProtocoloService $protocoloService) {}

    /**
     * Cria o RAT de POST /rat/bo e POST /rat/v1/ocorrencias.
     *
     * O protocolo e SEMPRE do servidor (RatProtocoloService), na mesma transacao do
     * INSERT. O numero_bos mandado pelo cliente e ignorado: antes ele era a chave de
     * um updateOrCreate, e N usuarios com o mesmo numero caiam no MESMO RAT (o
     * ultimo virava o autor e podia finalizar o RAT do outro); sem numero, o RAT
     * nascia sem protocolo. O autor e sempre quem esta logado.
     */
    public function manageOcorrencia(RatBoDTO $dto): RatOcorrencia
    {
        $userId = Auth::id();

        return DB::transaction(fn () => RatOcorrencia::create(array_filter([
            'numero_bos'     => $this->protocoloService->generate(),
            'sequencial_ano' => now()->year,
            'prazo_edicao'   => $dto->prazoEdicao,
            'status'         => $dto->status ?? 0,
            'created_by'     => $userId,
            'updated_by'     => $userId,
        ], fn ($v) => $v !== null)));
    }

    public function findOrFail(int $id): RatOcorrencia
    {
        return RatOcorrencia::findOrFail($id);
    }

    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return RatOcorrencia::orderByDesc('created_at')->paginate($perPage);
    }
}
