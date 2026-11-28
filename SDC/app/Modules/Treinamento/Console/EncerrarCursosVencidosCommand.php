<?php

declare(strict_types=1);

namespace App\Modules\Treinamento\Console;

use App\Modules\Treinamento\Enums\StatusTreinamento;
use App\Modules\Treinamento\Models\Treinamento;
use App\Modules\Treinamento\Services\Video\AutorizacaoVideoService;
use App\Modules\Treinamento\Support\AvisoDeCursos;
use Illuminate\Console\Command;

/**
 * Encerramento pela data (agendado todo dia): grava encerrado_em nos cursos com a data de fim
 * vencida e reabre os que a data tinha encerrado e tiveram o prazo estendido. O acesso do aluno
 * ja olha a data na hora (Treinamento::estaEncerrado); aqui fica o registro. Idempotente.
 */
class EncerrarCursosVencidosCommand extends Command
{
    protected $signature = 'treinamento:encerrar-vencidos';

    protected $description = 'Grava o encerramento dos cursos com a data de fim vencida e reabre os que tiveram o prazo estendido (idempotente).';

    public function handle(AutorizacaoVideoService $video): int
    {
        $hoje = today()->toDateString();
        // Tutoria: a data de fim e a da turma padrao; turma extra que termina depois segura o curso aberto.
        $turmaEmAndamento = fn ($turmas) => $turmas->emAndamentoEm($hoje);

        $vencidos = Treinamento::query()
            ->whereNull('encerrado_em')
            ->whereNotNull('data_fim')
            ->where('data_fim', '<', $hoje)
            ->whereDoesntHave('turmas', $turmaEmAndamento)
            ->pluck('id');

        if ($vencidos->isNotEmpty()) {
            Treinamento::query()->whereKey($vencidos)->whereNull('encerrado_em')->update(['encerrado_em' => now(), 'encerrado_por' => null]);
            // O video autoriza por sessao com cache: corta agora, nao ao fim do TTL.
            $vencidos->each(fn ($id) => $video->revogarAutorizacoesDoCurso((int) $id));
        }

        // So o encerramento da data (sem autor) volta; concluido e cancelado ficam encerrados.
        $reabertos = Treinamento::query()
            ->whereNotNull('encerrado_em')
            ->whereNull('encerrado_por')
            ->whereNotIn('status', [StatusTreinamento::CONCLUIDO->value, StatusTreinamento::CANCELADO->value])
            ->where(fn ($q) => $q->whereNull('data_fim')->orWhere('data_fim', '>=', $hoje)->orWhereHas('turmas', $turmaEmAndamento))
            ->update(['encerrado_em' => null]);

        // Update por query nao dispara evento de model: as telas abertas so sabem por este aviso.
        if ($vencidos->isNotEmpty() || $reabertos > 0) {
            AvisoDeCursos::avisar();
        }

        $this->info('Encerrados pela data: '.$vencidos->count());
        $this->info('Reabertos (prazo estendido): '.$reabertos);

        return self::SUCCESS;
    }
}
