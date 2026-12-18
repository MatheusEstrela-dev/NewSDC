<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PAE so com checklist GMG 83 e anexos: cria o modelo novo e converte os dados.
 * Migration principal da refatoracao; mudanca de schema dela fica aqui.
 *
 * - Anexos passam a pertencer ao protocolo (antes, a um formulario intermediario).
 * - As informacoes basicas (empreendedor, barragem, municipio, contatos e dados da
 *   barragem) saem do formulario e vao para o protocolo.
 * - As regras do checklist ganham onde morar: resposta desfavoravel por item e o
 *   retrato do que foi cobrado (notificacao) e do que sustentou o certificado.
 *
 * So acrescenta, nao apaga nada: no deploy o codigo antigo convive com o novo e o
 * rollback volta a ele (Jenkinsfile.onprem). As tabelas antigas saem num deploy
 * seguinte, pela migration 2026_12_15_130000_remove_tabelas_antigas_do_pae.
 */
return new class extends Migration
{
    /** Texto que a tela antiga ja trazia escrito: nao e informacao do analista. */
    private const OBJETIVO_PADRAO = 'Analisar os requisitos necessários para a aprovação da Segunda Seção do Plano de Ação de Emergência, relativos à competência do órgão Estadual de Proteção e Defesa Civil, expressa no Decreto Estadual n. 48.078, de 05 de novembro de 2020 e notificar o empreendedor sobre as inconsistências observadas para devida correção.';

    private const CONTEXTO_PADRAO = 'O PAE é analisado conforme a Resolução GMG n. 83/2024, além da legislação estadual e federal vigentes. Após a sua aprovação, será emitido o Certificado de Conformidade do Plano de Ação de Emergência (CCPAE) pelo Coordenador Estadual de Defesa Civil de Minas Gerais. A emissão do CCPAE está vinculada à análise de um cenário hipotético, no qual os detalhes específicos serão descritos em um relatório relacionado à estrutura analisada. A barragem poderá ser vistoriada a qualquer tempo pelos órgãos fiscalizadores federais e estaduais e caso sejam constatadas irregularidades previstas em legislação, o CCPAE poderá ser revogado.';

    /** Os nove itens da triagem antiga; o Anexo J agora e respondido no checklist. */
    private const TRIAGEM_ANTIGA = [
        'pasta_vermelha' => 'PAE impresso em pasta fichário vermelha, formato A4',
        'assinaturas_originais' => 'Fichas de assinaturas originais preenchidas',
        'pae_fisico_digital' => 'PAE entregue em formato físico e digital',
        'treinamentos_internos' => 'Relatório da realização de treinamentos internos',
        'protocolo_compdecs' => 'PAE protocolado nas COMPDECs dos municípios da ZAS e ZSS',
        'mapas_fisicos_digitais' => 'Mapas impressos e digitais nos padrões exigidos',
        'anexo_b' => 'Anexo B entregue (PAE)',
        'anexo_c' => 'Anexo C entregue (relatório de exercício simulado)',
        'anexo_d' => 'Anexo D entregue (plano de abastecimento de água potável)',
    ];

    private const RESPOSTAS = ['sim' => 'Sim', 'nao' => 'Não', 'nao_aplicavel' => 'Não se aplica'];

    public function up(): void
    {
        // Nada entra nas tabelas de origem enquanto sao copiadas. Espera curta: se o
        // uso real segurar a trava, a migration falha inteira e nada muda.
        DB::statement("SET LOCAL lock_timeout = '5s'");
        DB::statement('LOCK TABLE pae_forms, pae_form_anexos, pae_form_apontamentos, pae_form_conclusao, pae_admissibilidade_itens IN SHARE MODE');

        $this->identificarProtocolos();
        $this->levarAnexosAoProtocolo();
        $this->ajustarChecklist();
        $this->preservarTextos();
        $this->ajustarRegistrosDoFluxo();
        $this->conciliarNotificacoes();
    }

    /** Desfaz enquanto nada novo depende do modelo. O status conciliado dos protocolos fica. */
    public function down(): void
    {
        $novos = DB::table('pae_anexos as n')
            ->whereNotExists(fn ($q) => $q->from('pae_form_anexos as a')->whereColumn('a.path', 'n.path'))
            ->count();
        if ($novos > 0) {
            throw new RuntimeException("Ha {$novos} anexo(s) do PAE enviados depois desta migration, que so existem em pae_anexos. Leve-os para pae_form_anexos antes de desfazer.");
        }

        Schema::dropIfExists('pae_anexos');
        Schema::table('pae_ccpae', fn (Blueprint $table) => $table->dropColumn('checklist_snapshot'));
        Schema::table('pae_notificacoes', fn (Blueprint $table) => $table->dropColumn(['pendencias', 'dt_encerramento']));
        Schema::table('pae_checklist_itens', fn (Blueprint $table) => $table->dropColumn('resposta_desfavoravel'));
        Schema::table('pae_protocolos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('municipio_id');
            $table->dropColumn([
                'barragem_nome', 'empreendedor_nome', 'coord_pae_nome', 'coord_pae_email', 'coord_mun_def_civ',
                'metodo_construtivo', 'num_zas', 'nivel_emergencia',
            ]);
        });
    }

    private function identificarProtocolos(): void
    {
        Schema::table('pae_protocolos', function (Blueprint $table): void {
            $table->string('barragem_nome', 255)->nullable();
            $table->string('empreendedor_nome', 255)->nullable();
            $table->foreignId('municipio_id')->nullable()->index()->constrained('municipios')->nullOnDelete();
            $table->string('coord_pae_nome', 255)->nullable();
            $table->string('coord_pae_email', 255)->nullable();
            $table->string('coord_mun_def_civ', 255)->nullable();
            $table->string('metodo_construtivo', 100)->nullable();
            $table->integer('num_zas')->nullable();
            $table->smallInteger('nivel_emergencia')->nullable()->comment('0 sem emergencia, 1 alerta, 2 a 4 niveis 1 a 3');
        });

        // Campo a campo, o valor preenchido mais recente: dois envios simultaneos
        // podiam criar um segundo formulario, vazio. Faltando, vale o cadastro de
        // empreendimentos. O formulario criado pelo primeiro anexo copiava a coluna
        // de busca ("Empreendedor - Barragem") no empreendedor: essa copia nao serve.
        // O coordenador da COMPDEC e o mesmo da Defesa Civil municipal: completa a
        // Defesa Civil quando ela falta; diferente, vai para Observacoes gerais.
        DB::statement(<<<'SQL'
            WITH ficha AS (
                SELECT f.pae_protocolo_id,
                    (ARRAY_AGG(TRIM(f.barragem_nome) ORDER BY f.id DESC) FILTER (WHERE TRIM(f.barragem_nome) <> ''))[1] AS barragem,
                    (ARRAY_AGG(TRIM(f.emp_responsavel_nome) ORDER BY f.id DESC) FILTER (WHERE TRIM(f.emp_responsavel_nome) <> ''
                        AND (p.pae_empnto_id IS NULL OR TRIM(f.emp_responsavel_nome) IS DISTINCT FROM TRIM(p.empnto_search))))[1] AS empreendedor,
                    (ARRAY_AGG(f.municipio_id ORDER BY f.id DESC) FILTER (WHERE f.municipio_id IS NOT NULL))[1] AS municipio_id,
                    (ARRAY_AGG(TRIM(f.coord_pae_nome) ORDER BY f.id DESC) FILTER (WHERE TRIM(f.coord_pae_nome) <> ''))[1] AS coordenador,
                    (ARRAY_AGG(TRIM(f.coord_pae_email) ORDER BY f.id DESC) FILTER (WHERE TRIM(f.coord_pae_email) <> ''))[1] AS email,
                    (ARRAY_AGG(TRIM(f.coord_mun_def_civ) ORDER BY f.id DESC) FILTER (WHERE TRIM(f.coord_mun_def_civ) <> ''))[1] AS def_civ,
                    (ARRAY_AGG(TRIM(f.coord_mun_compdec) ORDER BY f.id DESC) FILTER (WHERE TRIM(f.coord_mun_compdec) <> ''))[1] AS compdec,
                    (ARRAY_AGG(TRIM(f.metodo_construtivo) ORDER BY f.id DESC) FILTER (WHERE TRIM(f.metodo_construtivo) <> ''))[1] AS metodo,
                    (ARRAY_AGG(f.num_zas ORDER BY f.id DESC) FILTER (WHERE f.num_zas IS NOT NULL))[1] AS zas,
                    (ARRAY_AGG(f.nivel_emergencia ORDER BY f.id DESC) FILTER (WHERE f.nivel_emergencia IS NOT NULL))[1] AS nivel
                FROM pae_forms f
                JOIN pae_protocolos p ON p.id = f.pae_protocolo_id
                WHERE f.deleted_at IS NULL
                GROUP BY f.pae_protocolo_id
            )
            UPDATE pae_protocolos p
            SET barragem_nome = LEFT(COALESCE(ficha.barragem, NULLIF(TRIM(e.nome), '')), 255),
                empreendedor_nome = LEFT(COALESCE(ficha.empreendedor, NULLIF(TRIM(d.nome), '')), 255),
                municipio_id = COALESCE(ficha.municipio_id, e.municipio_id),
                coord_pae_nome = LEFT(COALESCE(ficha.coordenador, NULLIF(TRIM(e.coordenador), '')), 255),
                coord_pae_email = LEFT(COALESCE(ficha.email, NULLIF(TRIM(e.email_coord), '')), 255),
                coord_mun_def_civ = LEFT(COALESCE(ficha.def_civ, ficha.compdec), 255),
                metodo_construtivo = ficha.metodo,
                num_zas = ficha.zas,
                nivel_emergencia = ficha.nivel
            FROM pae_protocolos alvo
            LEFT JOIN ficha ON ficha.pae_protocolo_id = alvo.id
            LEFT JOIN pae_empntos e ON e.id = alvo.pae_empnto_id
            LEFT JOIN pae_empdors d ON d.id = e.pae_empdor_id
            WHERE alvo.id = p.id AND (ficha.pae_protocolo_id IS NOT NULL OR e.id IS NOT NULL)
            SQL);

        // Coluna de apoio a busca. Com um nome so, o texto que ja existia e mais completo.
        DB::statement(<<<'SQL'
            UPDATE pae_protocolos
            SET empnto_search = LEFT(CONCAT_WS(' - ', empreendedor_nome, barragem_nome), 255)
            WHERE (empreendedor_nome IS NOT NULL AND barragem_nome IS NOT NULL)
                OR (NULLIF(TRIM(empnto_search), '') IS NULL AND COALESCE(empreendedor_nome, barragem_nome) IS NOT NULL)
            SQL);
    }

    private function levarAnexosAoProtocolo(): void
    {
        Schema::create('pae_anexos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('protocolo_id')->constrained('pae_protocolos')->cascadeOnDelete();
            $table->string('categoria', 20)->default('outros');
            $table->string('nome_original', 255);
            $table->string('nome_arquivo', 255)->comment('UUID.ext no storage');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('tamanho_bytes');
            $table->string('path', 500);
            $table->string('disk', 50)->default('pae');
            $table->text('descricao')->nullable();
            $table->foreignId('uploaded_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('removido_por')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['protocolo_id', 'categoria'], 'pae_anexos_protocolo_categoria_idx');
        });

        // Anexo de formulario excluido segue fora da tela, como removido.
        DB::statement(<<<'SQL'
            INSERT INTO pae_anexos (id, protocolo_id, categoria, nome_original, nome_arquivo, mime_type,
                tamanho_bytes, path, disk, descricao, uploaded_by, created_at, updated_at, deleted_at)
            SELECT a.id, f.pae_protocolo_id, a.categoria, a.nome_original, a.nome_arquivo, a.mime_type,
                a.tamanho_bytes, a.path, a.disk, a.descricao, a.uploaded_by, a.created_at, a.updated_at,
                COALESCE(a.deleted_at, f.deleted_at)
            FROM pae_form_anexos a
            JOIN pae_forms f ON f.id = a.pae_form_id
            WHERE f.pae_protocolo_id IS NOT NULL
            SQL);
        DB::statement("SELECT setval(pg_get_serial_sequence('pae_anexos', 'id'), GREATEST((SELECT MAX(id) FROM pae_form_anexos), 1))");
    }

    /**
     * Nem sempre "Nao" e a resposta ruim: em R.4 e R.5 a pendencia esta no "Sim".
     * R.1 a R.3 resumem o proprio checklist, entao nunca sao pendencia (R.3 com Sim
     * leva a notificacao: ver AvaliacaoChecklist).
     */
    private function ajustarChecklist(): void
    {
        Schema::table('pae_checklist_itens', function (Blueprint $table): void {
            $table->string('resposta_desfavoravel', 20)->nullable()->default('nao');
        });
        DB::table('pae_checklist_itens')->whereIn('codigo', ['R.4', 'R.5'])->update(['resposta_desfavoravel' => 'sim']);
        DB::table('pae_checklist_itens')
            ->where(static fn ($q) => $q->whereIn('codigo', ['R.1', 'R.2', 'R.3'])->orWhere('tipo', '<>', 'resposta'))
            ->update(['resposta_desfavoravel' => null]);

        DB::statement("ALTER TABLE pae_checklist_itens ADD CONSTRAINT pae_checklist_item_desfavoravel_check CHECK (resposta_desfavoravel IS NULL OR resposta_desfavoravel IN ('sim', 'nao'))");
    }

    /** O que o analista escreveu nas telas antigas segue legivel em "Observacoes gerais". */
    private function preservarTextos(): void
    {
        foreach (DB::table('pae_forms')->whereNull('deleted_at')->whereNotNull('pae_protocolo_id')->orderBy('id')->get() as $form) {
            $this->anotarNoProtocolo(
                (int) $form->pae_protocolo_id,
                'Relatório de análise anterior',
                $this->linhasDoRelatorio($form),
                $form->updated_by ?? $form->created_by,
            );
        }

        // Triagem ja decidida tem o retrato na propria decisao; aqui, so a que ficou no meio.
        $triagens = DB::table('pae_admissibilidade_itens as i')
            ->whereNotExists(fn ($q) => $q->from('pae_admissibilidade_decisoes as d')->whereColumn('d.protocolo_id', 'i.protocolo_id'))
            ->orderBy('i.id')->get()->groupBy('protocolo_id');
        foreach ($triagens as $protocoloId => $itens) {
            $linhas = [];
            foreach ($itens as $item) {
                $linhas[self::TRIAGEM_ANTIGA[$item->chave] ?? $item->chave] = trim((self::RESPOSTAS[$item->resultado] ?? $item->resultado).'. '.$item->justificativa);
            }
            $this->anotarNoProtocolo((int) $protocoloId, 'Triagem anterior do Anexo J', $linhas, $itens->last()->updated_by);
        }
    }

    /** @return array<string, string> */
    private function linhasDoRelatorio(object $form): array
    {
        $protocolo = DB::table('pae_protocolos')->where('id', $form->pae_protocolo_id)->first();
        $municipio = static fn ($id): ?string => $id === null ? null : DB::table('municipios')->where('id', $id)->value('nome');

        // Informacoes basicas: so o que difere do que foi para o protocolo (segundo formulario).
        $divergentes = array_filter([
            'Barragem' => [$form->barragem_nome, $protocolo->barragem_nome],
            'Empreendedor' => [
                $this->normalizar($form->emp_responsavel_nome) === $this->normalizar($protocolo->empnto_search) ? null : $form->emp_responsavel_nome,
                $protocolo->empreendedor_nome,
            ],
            'Município' => [$municipio($form->municipio_id), $municipio($protocolo->municipio_id)],
            'Coordenador do PAE' => [$form->coord_pae_nome, $protocolo->coord_pae_nome],
            'E-mail do coordenador' => [$form->coord_pae_email, $protocolo->coord_pae_email],
            'Coordenador Municipal de Defesa Civil' => [$form->coord_mun_def_civ, $protocolo->coord_mun_def_civ],
            'Coordenador Municipal (Compdec)' => [$form->coord_mun_compdec, $protocolo->coord_mun_def_civ],
            'Método construtivo' => [$form->metodo_construtivo, $protocolo->metodo_construtivo],
            'Número de ZAS' => [$form->num_zas, $protocolo->num_zas],
            'Nível de emergência' => [$form->nivel_emergencia, $protocolo->nivel_emergencia],
        ], fn (array $par): bool => $this->normalizar($par[0]) !== $this->normalizar($par[1]));

        return array_filter(array_map(static fn ($valor): string => trim((string) $valor), [
            ...array_map(static fn (array $par) => $par[0], $divergentes),
            'Objetivo' => $this->normalizar($form->objetivo) === $this->normalizar(self::OBJETIVO_PADRAO) ? null : $form->objetivo,
            'Contextualização' => $this->normalizar($form->contexto) === $this->normalizar(self::CONTEXTO_PADRAO) ? null : $form->contexto,
            'Apontamentos técnicos' => $this->textoDosItens('pae_form_apontamentos', (int) $form->id),
            'Conclusão' => $this->textoDosItens('pae_form_conclusao', (int) $form->id),
        ]), static fn (string $valor): bool => $valor !== '');
    }

    /** @param array<string, string> $linhas */
    private function anotarNoProtocolo(int $protocoloId, string $titulo, array $linhas, mixed $autorId): void
    {
        if ($linhas === []) {
            return;
        }

        $itemId = DB::table('pae_checklist_itens')->where('codigo', 'OG')->value('id')
            ?? throw new RuntimeException('O item OG ("Observacoes gerais") nao existe no catalogo do checklist: sem ele os textos do PAE antigo se perderiam.');
        $texto = $titulo."\n".implode("\n", array_map(
            static fn (string $rotulo, string $valor): string => "{$rotulo}: {$valor}",
            array_keys($linhas),
            $linhas,
        ));

        DB::statement(<<<'SQL'
            INSERT INTO pae_checklist_respostas (protocolo_id, item_id, observacao, updated_by, created_at, updated_at)
            VALUES (?, ?, ?, ?, now(), now())
            ON CONFLICT (protocolo_id, item_id) DO UPDATE
            SET observacao = CONCAT_WS(E'\n\n', pae_checklist_respostas.observacao, EXCLUDED.observacao), updated_at = now()
            WHERE POSITION(EXCLUDED.observacao IN COALESCE(pae_checklist_respostas.observacao, '')) = 0
            SQL, [$protocoloId, $itemId, $texto, $autorId]);
    }

    private function textoDosItens(string $tabela, int $formId): string
    {
        return DB::table($tabela)->where('pae_form_id', $formId)->orderBy('ordem')->orderBy('id')
            ->pluck('conteudo')
            ->map(static fn ($texto): string => trim((string) $texto))
            ->filter()
            ->implode('; ');
    }

    private function normalizar(mixed $texto): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $texto));
    }

    private function ajustarRegistrosDoFluxo(): void
    {
        Schema::table('pae_notificacoes', function (Blueprint $table): void {
            $table->jsonb('pendencias')->nullable()->comment('Itens do checklist cobrados nesta notificacao');
            $table->date('dt_encerramento')->nullable()->comment('Deixou de aguardar o empreendedor sem devolutiva propria');
        });

        // A observacao aceita 500 caracteres na tela e nao cabia em varchar(100).
        DB::statement('ALTER TABLE pae_tramit_prot ALTER COLUMN obs TYPE TEXT');

        Schema::table('pae_ccpae', function (Blueprint $table): void {
            $table->jsonb('checklist_snapshot')->nullable()->comment('Respostas do checklist que sustentaram a emissao');
        });
    }

    /**
     * Antes, atribuir o analista levava direto a Notificacao e a devolutiva nao
     * levava a Analise. O status volta a dizer com quem esta o protocolo.
     */
    private function conciliarNotificacoes(): void
    {
        foreach (DB::table('pae_protocolos')->where('status', 'notificacao')->pluck('id') as $id) {
            $ultima = DB::table('pae_notificacoes as n')
                ->join('pae_analises as a', 'a.id', '=', 'n.pae_analise_id')
                ->where('a.pae_protocolo_id', $id)
                ->whereNull('a.deleted_at')
                ->whereNull('n.deleted_at')
                ->orderByDesc('n.dt_notificacao')->orderByDesc('n.id')
                ->first(['n.dt_devolutiva']);

            $status = match (true) {
                $ultima === null => 'gerenciamento',
                $ultima->dt_devolutiva !== null => 'analise',
                default => null,
            };
            if ($status === null) {
                continue;
            }

            DB::table('pae_protocolos')->where('id', $id)->update(['status' => $status]);
            DB::table('pae_tramit_prot')->insert([
                'protocolo_id' => $id,
                'status' => $status,
                'obs' => $ultima === null
                    ? 'Ajuste do fluxo: nenhuma notificação foi emitida neste protocolo.'
                    : 'Ajuste do fluxo: a última notificação já foi respondida.',
            ]);
        }
    }
};
