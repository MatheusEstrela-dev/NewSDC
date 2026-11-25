<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Checklist de analise da Segunda Secao do PAE (GMG 83/2024): pastas da lista
 * do protocolo, itens (perguntas) e uma resposta por item e protocolo.
 *
 * Ajuste de redacao muda o texto do item; mudanca de sentido desativa o item e
 * cria outro codigo, para a resposta antiga nao mudar de significado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pae_checklist_pastas', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('nome', 60);
            $table->string('titulo', 120);
            $table->unsignedSmallInteger('ordem');
            $table->timestamps();
        });

        Schema::create('pae_checklist_itens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pasta_id')->constrained('pae_checklist_pastas')->restrictOnDelete();
            $table->string('codigo', 10)->unique();
            $table->string('grupo', 150);
            $table->text('texto');
            $table->string('base_legal', 500);
            $table->string('gravidade', 20)->nullable();
            $table->string('artigos', 120)->nullable();
            $table->string('tipo', 20);
            $table->unsignedSmallInteger('ordem');
            $table->boolean('ativo')->default(true);
            $table->timestamps();
            $table->index(['pasta_id', 'ordem'], 'pae_checklist_item_pasta_ordem_idx');
        });

        Schema::create('pae_checklist_respostas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('protocolo_id')->constrained('pae_protocolos')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('pae_checklist_itens')->restrictOnDelete();
            $table->string('resposta', 20)->nullable();
            $table->text('observacao')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['protocolo_id', 'item_id'], 'pae_checklist_resposta_unique');
            $table->index('item_id', 'pae_checklist_resposta_item_idx');
        });

        DB::statement("ALTER TABLE pae_checklist_itens ADD CONSTRAINT pae_checklist_item_tipo_check CHECK (tipo IN ('resposta', 'marcacao', 'texto'))");
        DB::statement("ALTER TABLE pae_checklist_itens ADD CONSTRAINT pae_checklist_item_gravidade_check CHECK (gravidade IS NULL OR gravidade IN ('sumaria', 'reprovacao', 'ccpae'))");
        DB::statement("ALTER TABLE pae_checklist_respostas ADD CONSTRAINT pae_checklist_resposta_check CHECK (resposta IS NULL OR resposta IN ('sim', 'nao', 'nao_aplicavel'))");
        DB::statement('ALTER TABLE pae_checklist_respostas ADD CONSTRAINT pae_checklist_preenchida_check CHECK (resposta IS NOT NULL OR observacao IS NOT NULL)');

        $this->carregarCatalogo();
    }

    public function down(): void
    {
        Schema::dropIfExists('pae_checklist_respostas');
        Schema::dropIfExists('pae_checklist_itens');
        Schema::dropIfExists('pae_checklist_pastas');
    }

    private function carregarCatalogo(): void
    {
        $agora = now();

        foreach (require database_path('data/pae_checklist_gmg83.php') as $posicao => $pasta) {
            $pastaId = DB::table('pae_checklist_pastas')->insertGetId([
                'slug' => $pasta['slug'],
                'nome' => $pasta['nome'],
                'titulo' => $pasta['titulo'],
                'ordem' => $posicao + 1,
                'created_at' => $agora,
                'updated_at' => $agora,
            ]);

            $itens = [];
            foreach ($pasta['itens'] as $ordem => [$codigo, $grupo, $texto, $base, $gravidade, $artigos, $tipo]) {
                $itens[] = [
                    'pasta_id' => $pastaId,
                    'codigo' => $codigo,
                    'grupo' => $grupo,
                    'texto' => $texto,
                    'base_legal' => $base,
                    'gravidade' => $gravidade,
                    'artigos' => $artigos,
                    'tipo' => $tipo,
                    'ordem' => $ordem + 1,
                    'created_at' => $agora,
                    'updated_at' => $agora,
                ];
            }
            DB::table('pae_checklist_itens')->insert($itens);
        }
    }
};
