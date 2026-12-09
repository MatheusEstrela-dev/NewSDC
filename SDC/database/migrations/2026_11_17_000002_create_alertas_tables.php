<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modulo Alertas a populacao (SMS 40199 e DCA). Migration principal do modulo:
 * toda mudanca de schema dele e consolidada aqui.
 *
 * Fica na conexao DEFAULT (sdc), e nao no banco geo: o alerta e registro
 * operacional com autoria (FK em users), recorte por municipio (FK em
 * municipios) e trilha de envio que precisa nascer na mesma transacao. O sdc
 * ja tem PostGIS (2026_05_05_000001), entao a geometria mora junto.
 *
 * - alertas: cabecalho. Nasce 'rascunho'; o disparo muda o status.
 * - alerta_feicoes: os poligonos do KML, como o PostGIS os leu. E o que o DCA
 *   vai mandar para as operadoras, entao fica gravado e nao recalculado.
 * - alerta_municipios: retrato dos municipios atingidos NO MOMENTO do salvamento
 *   (nome e IBGE copiados): a lista do boletim nao pode mudar porque a malha ou
 *   o cadastro de municipios mudou depois.
 * - alerta_envios: trilha por canal e operacao (envio ou cancelamento). Uma
 *   linha por par, com contador de tentativas; o retry atualiza a linha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alertas', function (Blueprint $table) {
            $table->id();
            // Vocabulario de config('geoespacial.dominios'): validado no
            // FormRequest, sem CHECK aqui para nao duplicar a lista.
            $table->string('dominio', 20);
            $table->string('nivel', 20);
            // Lista de CanalAlerta (sms, dca). jsonb e nao tabela porque sao
            // dois valores fixos; o envio de cada um vive em alerta_envios.
            $table->jsonb('canais');
            $table->string('severidade_dca', 20)->nullable();
            $table->text('mensagem');
            $table->timestampTz('vigencia_inicio');
            $table->timestampTz('vigencia_fim');
            $table->string('status', 20)->default('rascunho');

            // Documento original, como foi enviado (inclusive KMZ). O hash
            // prova depois que a area disparada e a do arquivo guardado.
            $table->string('arquivo_nome', 255);
            $table->char('arquivo_hash', 64);
            $table->string('arquivo_path', 500);
            // <name> do KML (ex.: "ALERTA MODERADO2802"): o geologo identifica
            // o boletim por ele, nao pelo nome do arquivo.
            $table->string('nome_documento', 255)->nullable();

            $table->decimal('area_km2', 12, 2)->default(0);
            $table->unsignedInteger('total_municipios')->default(0);
            // 'sede' (ponto da sede dentro da area) ou 'territorio' (malha do
            // IBGE). Gravado porque muda o significado da lista: alerta salvo
            // pela sede tem lista-piso, e isso precisa continuar legivel depois.
            // Sem CHECK: o vocabulario e da AreaDoAlerta, que muda quando a
            // malha do IBGE entrar.
            $table->string('criterio_municipios', 20)->default('sede');

            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('disparado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('disparado_em')->nullable();
            $table->foreignId('cancelado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('cancelado_em')->nullable();
            $table->text('motivo_cancelamento')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
            $table->index('created_at');
            $table->index('arquivo_hash');
        });

        Schema::create('alerta_feicoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alerta_id')->constrained('alertas')->cascadeOnDelete();
            // Ordem do KML: o operador reconhece "Area 3" na tela e no boletim.
            $table->unsignedInteger('ordem');
            $table->string('nome', 255)->nullable();
            $table->decimal('area_km2', 12, 2)->default(0);
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['alerta_id', 'ordem']);
        });

        Schema::create('alerta_municipios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alerta_id')->constrained('alertas')->cascadeOnDelete();
            // SET NULL: o retrato (nome, IBGE) continua contando a historia
            // mesmo se o cadastro do municipio sumir.
            $table->foreignId('municipio_id')->nullable()->constrained('municipios')->nullOnDelete();
            $table->string('codigo_ibge', 7);
            $table->string('nome', 255);
            // Parte do territorio coberta pela area (0-100). Nulo quando o
            // municipio entrou pela sede, sem malha para medir.
            $table->decimal('percentual', 5, 2)->nullable();

            $table->unique(['alerta_id', 'codigo_ibge']);
            $table->index('municipio_id');
        });

        Schema::create('alerta_envios', function (Blueprint $table) {
            $table->id();
            // RESTRICT: alerta com envio registrado e prova de que a populacao
            // foi avisada. Nao se apaga em cascata.
            $table->foreignId('alerta_id')->constrained('alertas')->restrictOnDelete();
            $table->string('canal', 10);
            // 'envio' ou 'cancelamento' (o DCA aceita cancelar alerta vigente).
            $table->string('operacao', 15)->default('envio');
            $table->string('status', 20)->default('pendente');
            // Chave de config('alertas.disparo.provedores') que atendeu: troca
            // de fornecedor nao pode apagar quem enviou o que.
            $table->string('provedor', 60)->nullable();
            $table->string('protocolo_externo', 120)->nullable();
            $table->jsonb('requisicao')->nullable();
            $table->jsonb('resposta')->nullable();
            $table->text('erro')->nullable();
            $table->unsignedSmallInteger('tentativas')->default(0);
            $table->foreignId('solicitado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('enviado_em')->nullable();
            $table->timestampTz('concluido_em')->nullable();
            $table->timestampsTz();

            $table->unique(['alerta_id', 'canal', 'operacao']);
            $table->index(['status', 'updated_at']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Geometry generico, e nao MultiPolygon: KML do Google Earth pode vir
        // com linha ou ponto junto, e o ST_MakeValid devolve GeometryCollection
        // em anel degenerado. Recusar aqui derrubaria o salvamento por um
        // detalhe que o PostGIS sabe tratar.
        DB::statement('ALTER TABLE alerta_feicoes ADD COLUMN geom geometry(Geometry, 4326) NOT NULL');
        DB::statement('CREATE INDEX idx_alerta_feicoes_geom ON alerta_feicoes USING GIST (geom)');

        // Listas fechadas pelo dominio do proprio modulo (StatusAlerta,
        // CanalAlerta). Dominio e nivel ficam de fora: vem da config do
        // geoespacial, que pode crescer sem migration.
        DB::statement("ALTER TABLE alertas ADD CONSTRAINT ck_alertas_status CHECK (status IN ('rascunho', 'disparando', 'disparado', 'parcial', 'falhou', 'cancelado'))");
        DB::statement('ALTER TABLE alertas ADD CONSTRAINT ck_alertas_vigencia CHECK (vigencia_fim > vigencia_inicio)');
        DB::statement("ALTER TABLE alertas ADD CONSTRAINT ck_alertas_canais CHECK (jsonb_typeof(canais) = 'array' AND jsonb_array_length(canais) > 0)");
        DB::statement("ALTER TABLE alerta_envios ADD CONSTRAINT ck_alerta_envios_canal CHECK (canal IN ('sms', 'dca'))");
        DB::statement("ALTER TABLE alerta_envios ADD CONSTRAINT ck_alerta_envios_operacao CHECK (operacao IN ('envio', 'cancelamento'))");
        DB::statement("ALTER TABLE alerta_envios ADD CONSTRAINT ck_alerta_envios_status CHECK (status IN ('pendente', 'enviando', 'aceito', 'falhou'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('alerta_envios');
        Schema::dropIfExists('alerta_municipios');
        Schema::dropIfExists('alerta_feicoes');
        Schema::dropIfExists('alertas');
    }
};
