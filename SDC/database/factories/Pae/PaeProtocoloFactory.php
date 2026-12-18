<?php

declare(strict_types=1);

namespace Database\Factories\Pae;

use App\Models\User;
use App\Modules\Pae\Enums\PaeProtocoloStatus;
use App\Modules\Pae\Models\PaeChecklistItem;
use App\Modules\Pae\Models\PaeProtocolo;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaeProtocoloFactory extends Factory
{
    protected $model = PaeProtocolo::class;

    public function definition(): array
    {
        return [
            'num_protocolo' => $this->faker->unique()->numerify('2024.##.##.####'),
            'sigibar' => $this->faker->unique()->numerify('SIGIBAR-######'),
            'status' => PaeProtocoloStatus::NOVO->value,
            'arquivado' => false,
            'dt_entrada' => now()->toDateString(),
        ];
    }

    /** Admitido e com analista: o checklist inteiro esta liberado. */
    public function comAnalista(): static
    {
        return $this->state(fn (): array => [
            'status' => PaeProtocoloStatus::GERENCIAMENTO->value,
            'analista_atual_id' => User::factory(),
        ]);
    }

    /** Responde itens do checklist: [codigo => resposta] ou [codigo => [resposta, observacao]]. */
    public function comChecklist(array $respostas): static
    {
        return $this->afterCreating(function (PaeProtocolo $protocolo) use ($respostas): void {
            $itens = PaeChecklistItem::query()->whereIn('codigo', array_keys($respostas))->pluck('id', 'codigo');
            foreach ($respostas as $codigo => $resposta) {
                [$valor, $observacao] = array_pad((array) $resposta, 2, null);
                $protocolo->checklistRespostas()->updateOrCreate(
                    ['item_id' => $itens[$codigo]],
                    ['resposta' => $valor, 'observacao' => $observacao],
                );
            }
        });
    }

    /** Checklist todo favoravel ao PAE, concluido como "apta" (CP.1). */
    public function comChecklistFavoravel(array $ajustes = []): static
    {
        $favoravel = PaeChecklistItem::query()->avaliaveis()->get(['codigo', 'resposta_desfavoravel'])
            ->mapWithKeys(fn (PaeChecklistItem $item): array => [
                // R.2 e R.3 sao conclusoes: no checklist em ordem, nada a notificar e nenhuma inconsistencia.
                $item->codigo => $item->resposta_desfavoravel === 'sim' || in_array($item->codigo, ['R.2', 'R.3'], true) ? 'nao' : 'sim',
            ])->all();

        return $this->comChecklist([...$favoravel, 'CP.1' => 'sim', ...$ajustes]);
    }

    public function comPendencia(string $codigo = 'A.1', string $observacao = 'Corrigir as placas.'): static
    {
        return $this->comChecklist([$codigo => ['nao', $observacao]]);
    }
}
