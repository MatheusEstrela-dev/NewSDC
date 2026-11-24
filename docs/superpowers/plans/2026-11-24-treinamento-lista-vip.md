# Lista VIP das capacitacoes - Plano de implementacao

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** o gestor escolhe, por turma, quem (servidor ou cidadao, pelo CPF) ve e se inscreve num curso; com a lista ligada ninguem mais ve o curso em lugar nenhum, e quem ja esta inscrito nunca perde o acesso.

**Architecture:** tabela `treinamento.lista_vip` (CPF por turma) e chave `treinamentos.acesso_lista_vip` na migration principal; uma regra unica `VisibilidadeDoCurso` (escopo SQL para listas e `podeVer()` para um curso, os dois saindo da mesma consulta) aplicada em todos os pontos de leitura e de inscricao; a lista e cuidada numa tela nova do menu do curso, com consulta e comandos separados no padrao de `Services/Gestao`.

**Tech Stack:** Laravel 12 + Octane (PHP 8.4), Postgres (`sdc` e `sdc_treinamento`, sem JOIN entre eles), Inertia 1 + Vue 3 + Tailwind 3 (`darkMode: 'class'`), Spatie Permission, PHPUnit 11 com `DatabaseTransactions`.

**Spec:** `docs/superpowers/specs/2026-11-24-treinamento-lista-vip-design.md` (ler inteiro). As abreviacoes dele valem aqui: **M** = `SDC/app/Modules/Treinamento/`, **MIG** = `SDC/database/migrations/treinamento/2026_11_05_210000_create_treinamento_schemas_tables.php`.

## Global Constraints

- Testes criados neste trabalho NAO entram em commit (regra do usuario). Eles ficam em `SDC/tests/Feature/Treinamento/ListaVip/` sem rastrear; todo `git add` do plano lista caminhos de producao explicitos, nunca `git add -A` nem a pasta de testes. No fim, os testes sao movidos para o scratchpad.
- Migration so na principal (MIG), idempotente (`IF NOT EXISTS`), com os helpers que ela ja usa (`exec`, `indices`, `chaveEstrangeira`). Nada de migration nova.
- Sem JOIN entre `sdc` e `sdc_treinamento`: pessoa e autor saem em consulta separada (relacao Eloquent no banco de cada model).
- Fora da regra de visibilidade a resposta e 404 (nao revela o curso), em leitura e em POST de inscricao.
- Sem permissao nova: a lista e cuidada sob `treinamentos.professor.*` com `treinamento.gestor.acessar`.
- Codigo:
  - sem emoji;
  - comentarios em pt-BR SEM acento; textos de tela em pt-BR COM acento (inclusive mensagens de `DomainException` e de flash novas);
  - DRY/SOLID: Request valida, Controller delega, Service tem a regra, Resource serializa (nao ha UseCase nem Repository).
- Front:
  - Tailwind so em `.vue`;
  - dark mode por classe: em CSS scoped use `html.dark .x` (NAO `:global(html.dark)`, que compila errado no Vue 3.5); prefira as classes `dark:` do Tailwind;
  - nenhuma pagina rola de lado em 375 e 840px;
  - tabela vira bloco no celular (`ResponsiveTable` ou o padrao do modulo);
  - confirmacao so com o `ConfirmDialog` do projeto (`useConfirmacao`), nunca `confirm()` nativo;
  - `Pagination` so com setas (o componente `Molecules/Navigation/Pagination.vue`, sem paginacao propria).
- Commits:
  - gitmoji + tipo(escopo) + descricao em pt-BR sem acento, por exemplo `✨ feat(treinamento): ...` ou `🗃️ db(treinamento): ...`;
  - SEM trailer `Co-Authored-By`;
  - atomicos: cada commit e uma unidade completa, sem fragmentar a mesma feature arquivo por arquivo (aqui: um commit por tarefa).
- O homolog envia e-mail REAL: nenhum teste ou chamada contra `localhost:8090/8098/8099`.

## Review Focus

1. CPF colado de planilha com mascara, espacos, tab, repetido na mesma colagem ou com 10 digitos (zero a esquerda perdido pelo Excel): cada CPF valido distinto conta uma vez e os invalidos voltam listados como foram colados; nada some calado. Teste na Tarefa 10 (`test_colar_cpfs_de_planilha`).
2. Contagens que entregam o curso escondido: pastas do catalogo do portal, estatisticas da listagem interna e pastas de Meus cursos nao contam curso com lista que a pessoa nao ve. Testes nas Tarefas 4, 5 e 6.
3. Mesmo CPF com conta de servidor e de cidadao, ou so com cidadao excluido: a tabela mostra "Servidor" quando ha servidor, "Sem conta" quando so sobrou o excluido, e "inscrito" olha as duas contas. Teste na Tarefa 10 (`test_tipo_prioriza_servidor_e_cidadao_excluido_vira_sem_conta`).
4. Nova versao de curso com lista: chave e lista vao junto, e quem se formou na versao anterior mas nao esta na lista nova nao ve o card "Versão N disponível" nem recebe o e-mail de versao nova. Testes nas Tarefas 6 e 9.
5. Busca com `%`, `_` ou CPF parcial mascarado (`123.456`): `%` e `_` valem como letra comum e CPF parcial vira prefixo; nada de "trazer todo mundo" nem 500. Teste na Tarefa 10 (`test_busca_por_nome_e_por_cpf`).

---

## Ambiente e atalhos dos passos

- Worktree `C:\Users\x24679188\Documents\Github\NewSDC\.worktrees\lista-vip`, branch `feat/treinamento-lista-vip` (criada do `dev`). App em `SDC/`. Git roda na raiz da worktree, com caminhos `SDC/...`.
- `RODAR "<cmd>"` = `bash C:/Users/X24679~1/AppData/Local/Temp/claude/df7e1173d95a0ecb/604c2982-fa5b-4490-a6e9-9f41064fffba/scratchpad/testes-lista-vip/rodar.sh "<cmd>"`. Container com a worktree em `/s` (caminhos relativos a `SDC/`) e os bancos descartaveis ja migrados `sdc_lista_vip` e `sdc_lista_vip_t`.
- Teste de uma tarefa: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/<Arquivo>.php"`; passou = `OK (N tests, ...)`.
- Regressao (so os testes que ja existiam): `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento --exclude-filter ListaVip"`; passou = `Tests: 55, Assertions: 345, Errors: 4.`, as 4 de `CapacitacoesDemoSeederTest` (o seeder usa `turma_id`, que nao existe). Nenhuma tarefa aumenta essa contagem.
- Reaplicar a MIG no banco descartavel: `docker exec newsdc_dev_db psql -U sdc -d sdc_lista_vip_t -c "DELETE FROM migrations WHERE migration = '2026_11_05_210000_create_treinamento_schemas_tables'"` e depois `RODAR "php artisan migrate --database=pgsql_treinamento --path=database/migrations/treinamento --force"`. O `down()` ja derruba o schema inteiro (nada a mudar nele).
- PHP: `RODAR "php -l <arquivo>"` -> `No syntax errors detected`.
- Front (sem `node_modules` na worktree): `CHECA_SFC <arquivo.vue>` = `node C:/Users/X24679~1/AppData/Local/Temp/claude/df7e1173d95a0ecb/604c2982-fa5b-4490-a6e9-9f41064fffba/scratchpad/checa-sfc.cjs C:/Users/x24679188/Documents/Github/NewSDC/.worktrees/capacitacoes-indicadores/SDC/node_modules/@vue/compiler-sfc <arquivo.vue>`; passou = `ok <nome>.vue`. O build completo do Vite acontece no build da imagem do homolog (usuario).
- Pagina Inertia nova em teste: `withoutVite()` (o manifest de `public/build` e antigo; a base da Tarefa 0 ja chama no `setUp()`) e `component('Treinamento/Professor/ListaVip', false)` (o `false` pula a checagem do `.vue`, que nasce na Tarefa 12).
- Fixtures: titulos `TST-VIP ...`, e-mails `tst-vip-<aleatorio>@example.test`, CPFs validos aleatorios (a base gera). Para achar o proprio curso em listas paginadas, filtrar por `search` com o titulo do curso.

## Notas da conferencia do codigo

Resolvidas neste plano:

1. **Laravel 12**, nao 11 (corrigido no spec). PHPUnit 11.4.
2. **Ordem a -> d da regra.** Lida ao pe da letra, (a) "gestor ve tudo" viria antes de (c) "curso sem lista: regra de hoje" e faria o gestor ver, em "Disponíveis" de Meus cursos e na inscricao, cursos SEM lista de outro publico (hoje nao ve), contra (c) e contra o nao objetivo da listagem. O plano aplica (a) so para levantar a restricao da lista; curso sem lista fica na (c). Formalizacao na Tarefa 3.
3. **Busca de servidores.** `ProfessorCandidatosController` chama `ProfessorService::candidatos()` (`ProfessorService.php:135-146`), que filtra por permissao de professor: nao da para chamar. A busca nova copia o padrao (ILIKE com `\ % _` escapados, ordem por nome, limite) sem o filtro.
4. **Pontos de leitura que a lista do revisor nao tinha**, cobertos aqui por serem aplicacao direta do anti-objetivo "vazar em qualquer tela":
   - card "Versão N disponível" de Meus cursos (`M/Support/NovasVersoesDoAluno.php:64-74` busca a vigente sem filtro): Tarefa 6;
   - e-mail de versao nova (`M/Services/Versoes/AvisoDeNovaVersao.php:34-44`): Tarefa 9;
   - `SDC/resources/js/Pages/Treinamento/TreinamentoShow.vue:85` (`destinadoAoServidor`) esconderia o "Inscrever-se" do servidor da lista em curso com lista e publico CIDADAOS: Tarefa 13;
   - trilha (breadcrumb) da tela nova em `SDC/resources/js/Composables/ui/trilhas/treinamento.js`: Tarefa 12.
5. **404 x 403 na sala.** Tirar o `publico_alvo` de `InscricaoDoAluno` (:27, :51) sem cuidado trocaria o 404 de quem nem ve o curso por 403 (revelaria o curso). O plano: com inscricao APROVADA nao confere publico nem lista; sem ela, 404 para quem nao ve e o 403 de hoje para quem ve. Tarefa 8.
6. **Menu do curso.** `MenuCurso.vue` e usado por 5 paginas (Alunos, Conteúdo, Correções, Gestão, Provas) e cada controller manda o que o menu mostra (`pendentes`). O resumo da lista vai do mesmo jeito (`lista_vip`). Tarefa 11.
7. **FK com CASCADE.** `chaveEstrangeira()` da MIG (:1043-1053) so cria `ON DELETE SET NULL`; a FK de `lista_vip` vai dentro do `CREATE TABLE`, como nas demais tabelas da MIG.
8. **Mascara de CPF repetida.** `CredencialQrService::mascararCpf()` (:186-194) ja faz `***.456.789-**`; vira `PessoaPorCpf::mascarar()` (DRY). Regra de CPF com digito verificador ja existe: `SDC/app/Rules/CpfValido.php`. Tarefa 2.
9. **Sem DTO novo.** `tests/Unit/Dto/ArquiteturaDaCamadaDtoTest.php` cataloga toda classe em pasta `DTOs/`; o plano serializa com Resource sobre o model e arrays tipados no service.
10. **Testes da pasta Ead** nao existem nesta worktree (so em `.worktrees/treinamento-ead` e `.worktrees/treinamento-versao`, fora do git). A base nova estende `TreinamentoGestorTestCase` e copia os helpers de `.worktrees/treinamento-versao/SDC/tests/Feature/Treinamento/Ead/EadTestCase.php` (cidadao, video em `Video/VideoAuthTest.php`) e do `RegrasF1TestCase.php` do scratchpad (inscricao, pasta, item).

Para o usuario decidir (o plano segue o spec ao pe da letra):

11. **Lista VIP so em EAD, na pratica.** As rotas da area do professor passam por `leciona.curso`, que responde 404 para curso nao EAD (`M/Http/Middleware/LecionaCurso.php:31-32`), e o `MenuCurso` so existe no EAD. Com as rotas em `treinamentos.professor.*` (spec 5.5), presencial, online, semipresencial e eventos nao tem onde ligar a lista; a regra vale para qualquer tipo se um dia for ligada. Estender exige um ponto de entrada na gestao nao EAD (`treinamentos.gestor.show`), fora deste plano.
12. **Gestor e inscricao.** Com a regra unica (o `InscricaoService` "repete a regra", spec 5.2), gestor/admin fora da lista ve o curso com lista em "Disponíveis" e consegue se inscrever, aprovado na hora. E coerente (ele pode se por na lista), mas se a intencao for "gestor so gerencia", basta trocar a regra no ponto de inscricao por "estar na lista". O teste `test_gestor_fora_da_lista_se_inscreve` (Tarefa 7) deixa isso visivel.
13. **Pagination com rotulo.** `Pagination.vue` ainda mostra "Anterior"/"Próxima" a partir de `md`, e a skill frontend (regra 10) diz so setas. O plano so consome o componente; corrigi-lo e outra mudanca (20 consumidores).
14. **Skill x regra do usuario.** A skill frontend ainda manda `:global(html.dark)`; o plano segue a regra do usuario (`html.dark .x`).

## Execucao em ondas

| Onda | Tarefas (juntas) | Depende de |
|---|---|---|
| 0 | T0 base de testes e linha de base | - |
| 1 | T1 dados, T2 CPF compartilhado | T0 |
| 2 | T3 regra de visibilidade, T10 gestao da lista (backend), T13 selo e formulario | T1; T3 e T10 tambem T2 |
| 3 | T4 internos, T5 portal, T6 Meus cursos, T7 inscricao, T8 acesso do inscrito, T9 nova versao, T11 menu, T12 tela | T3 (T4 a T9); T10 (T11, T12) |
| 4 | T14 fechamento | todas |

- Nenhum arquivo de producao e tocado por duas tarefas da mesma onda. `Models/Treinamento.php` passa por T1 (onda 1), T3 (onda 2) e T7 (onda 3); `Models/ListaVip.php` por T1 e T10; `Enums/PublicoAlvo.php` por T3 e T14. Cada tarefa tem o proprio arquivo de teste.
- Onda 3 tem 8 tarefas: se faltar folego, rode T4 a T7 e depois T8, T9, T11 e T12 (nao ha dependencia entre os dois lotes).
- Regras para o subagente: mexe so nos arquivos do bloco **Files** da sua tarefa (se precisar de outro, para e descreve a mudanca); roda so o proprio arquivo de teste e a regressao com `--exclude-filter ListaVip` (o teste em andamento de outra tarefa nao entra); NAO roda git.
- Commit: o passo de commit de cada tarefa e do orquestrador, um por vez, depois da revisao da tarefa (a worktree tem um indice git so; dois commits ao mesmo tempo dao `index.lock`).

---

### Task 0: Base de testes e linha de base

**Files:**
- Create: `SDC/tests/Feature/Treinamento/ListaVip/ListaVipTestCase.php` (fora do commit)

**Interfaces:**
- Consumes: `Tests\Feature\Treinamento\TreinamentoGestorTestCase` (transacao nas duas conexoes, CSRF desligado, `usuarioComPermissoes()`, `logarComo()`, `criarCursoEad()`, `designarProfessor()`).
- Produces: `abstract class Tests\Feature\Treinamento\ListaVip\ListaVipTestCase extends TreinamentoGestorTestCase`, com `setUp()` chamando `withoutVite()` e os helpers:
  - `cpfValido(): string` - 9 digitos aleatorios (nunca todos iguais) + os 2 verificadores pela conta de `App\Rules\CpfValido`.
  - `servidor(array $permissoes = ['treinamento.cursos.view'], ?string $cpf = null): User` - CPF valido, `name` `TST-VIP <aleatorio>`, e-mail aleatorio, permissoes dadas.
  - `gestor(): User` - `treinamento.cursos.view`, `treinamento.cursos.edit`, `treinamento.gestor.acessar`.
  - `professorDe(Treinamento $curso): User` - `treinamento.professor.acessar` + `treinamento.cursos.view`, designado no curso.
  - `cidadao(?string $cpf = null): Cidadao` - CPF valido, `aceite_lgpd_em`, ativo, e-mail verificado (`marcarEmailVerificado()`).
  - `cursoEad(array $overrides = []): Treinamento` - EAD, `EM_ANDAMENTO`, `com_tutoria` false (categoria LIVRE), publico `SERVIDORES`, titulo `TST-VIP <aleatorio>`, `publicarNoPortal()`, devolvido com `fresh()`.
  - `ligarLista(Treinamento $curso, bool $ligada = true): Treinamento` - `forceFill(['acesso_lista_vip' => $ligada])->save()`, `fresh()`.
  - `naLista(Treinamento $curso, Model|string $pessoa, ?User $autor = null): ListaVip` - CPF da string ou de `$pessoa->cpf`, `adicionado_por` = id do autor (ou null).
  - `inscrever(Treinamento $curso, Model $pessoa, StatusInscricao $status = StatusInscricao::APROVADA): Inscricao` - como `inscrever()` de `C:/Users/X24679~1/AppData/Local/Temp/claude/df7e1173d95a0ecb/604c2982-fa5b-4490-a6e9-9f41064fffba/scratchpad/testes-novos/RegrasF1TestCase.php`, com o status dado (`data_aprovacao` so quando APROVADA).
  - `comCapa(Treinamento $curso): Treinamento` - `Storage::fake(ArquivoCursoService::DISK)`, grava `capas/tst-vip.jpg`, `forceFill(['capa_path' => ...])->save()`.

- [ ] **Step 1: linha de base**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento"`
Expected: `Tests: 55, Assertions: 345, Errors: 4.` (todas em `CapacitacoesDemoSeederTest`, coluna `turma_id`).

- [ ] **Step 2: escrever `ListaVipTestCase`** com os helpers acima. O `use` de `ListaVip` ja entra: a classe nasce na Tarefa 1 e o PHP so a carrega quando `naLista()` roda.

- [ ] **Step 3: conferir**

Run: `RODAR "php -l tests/Feature/Treinamento/ListaVip/ListaVipTestCase.php"`
Expected: `No syntax errors detected`

- [ ] **Step 4: commit dos documentos** (spec e plano juntos; a base de testes fica fora)

```bash
git add docs/superpowers/specs/2026-11-24-treinamento-lista-vip-design.md docs/superpowers/plans/2026-11-24-treinamento-lista-vip.md
git commit -m "📝 docs(treinamento): desenho e plano da lista VIP"
```

### Task 1: Dados da lista VIP

**Files:**
- Modify: MIG (`up()` :61-86 chama `criarListaVip()` por ultimo; metodo novo logo depois de `criarAvaliacaoDoCurso()` :1007-1040; docblock do topo :31-48 passa a citar `lista_vip` e `lista_vip.adicionado_por` sem FK)
- Create: `SDC/app/Modules/Treinamento/Models/ListaVip.php`
- Modify: `SDC/app/Modules/Treinamento/Models/Treinamento.php` (casts :68-89, relacoes :115-133), `SDC/app/Modules/Treinamento/Enums/StatusInscricao.php`
- Test: `SDC/tests/Feature/Treinamento/ListaVip/SchemaListaVipTest.php`

**Interfaces:**
- Consumes: Tarefa 0.
- Produces:
  - `private function criarListaVip(): void` na MIG, com o DDL abaixo via `exec()` e `indices()`.
  - `ListaVip` (`UsaConexaoDeTreinamento`, `$table = 'treinamento.lista_vip'`, `$fillable = ['treinamento_id', 'cpf', 'adicionado_por']`): `treinamento(): BelongsTo`, `adicionadoPor(): BelongsTo` (`User`, `adicionado_por`), `servidor(): HasOne` (`User`, `'cpf'`, `'cpf'`), `cidadao(): HasOne` (`Cidadao`, `'cpf'`, `'cpf'`; o soft delete do Cidadao ja tira o excluido). Eager load de `User` vai ao banco `sdc` (`User::getConnectionName()` fixa a conexao): sem JOIN.
  - `Treinamento`: cast `'acesso_lista_vip' => 'boolean'`, FORA do `$fillable` (so `forceFill`: comando da lista e nova versao); `listaVip(): HasMany`.
  - `StatusInscricao::valoresAtivos(): array` = `['PENDENTE', 'APROVADA']` (a "inscricao ativa" do spec 5.2 b), no estilo de `SituacaoCurso::valoresNoCatalogo()`.

```sql
ALTER TABLE treinamento.treinamentos ADD COLUMN IF NOT EXISTS acesso_lista_vip boolean NOT NULL DEFAULT false;

CREATE TABLE IF NOT EXISTS treinamento.lista_vip (
    id bigserial PRIMARY KEY,
    treinamento_id bigint NOT NULL,
    cpf varchar(11) NOT NULL,
    adicionado_por bigint,
    created_at timestamp(0),
    updated_at timestamp(0),
    CONSTRAINT lista_vip_treinamento_cpf_unique UNIQUE (treinamento_id, cpf),
    CONSTRAINT lista_vip_cpf_check CHECK (cpf ~ '^[0-9]{11}$'),
    CONSTRAINT lista_vip_treinamento_id_foreign
        FOREIGN KEY (treinamento_id) REFERENCES treinamento.treinamentos (id) ON DELETE CASCADE
);
-- indices(): 'lista_vip_cpf_index' => 'cpf', 'lista_vip_adicionado_por_fkidx' => 'adicionado_por'
```

- [ ] **Step 1: escrever os testes** (`SchemaListaVipTest extends ListaVipTestCase`)
  - `test_chave_nasce_desligada`: `assertFalse($this->cursoEad()->acesso_lista_vip)`.
  - `test_mesmo_cpf_uma_vez_por_curso`: o segundo `naLista($curso, $cpf)` lanca `UniqueConstraintViolationException`; o mesmo CPF em outro curso entra.
  - `test_cpf_so_com_digitos`: `ListaVip::create(['treinamento_id' => $curso->id, 'cpf' => '529.982.247-25'])` lanca `QueryException`.
  - `test_pessoa_e_autor_saem_pelo_cpf`: na lista do curso (`naLista(..., $gestor)`), os CPFs de um servidor, de um cidadao, de um cidadao excluido (`delete()`) e um CPF sem conta; `ListaVip::with(['servidor', 'cidadao', 'adicionadoPor'])->where('treinamento_id', $curso->id)->get()->keyBy('cpf')`: ids certos em `servidor` e `cidadao`, `null` nas duas relacoes do excluido e do sem conta, `adicionadoPor->id` do gestor.
  - `test_curso_conhece_a_lista`: dois `naLista()` -> `$curso->listaVip()->count() === 2`.
  - `test_inscricao_ativa_e_pendente_ou_aprovada`: `assertSame(['PENDENTE', 'APROVADA'], StatusInscricao::valoresAtivos())`.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/SchemaListaVipTest.php"`
Expected: FAIL/ERRORS com `Class "App\Modules\Treinamento\Models\ListaVip" not found` e `acesso_lista_vip` nulo.

- [ ] **Step 3: implementar** o DDL, o model, o cast, a relacao e o enum.

- [ ] **Step 4: reaplicar a MIG duas vezes** (comandos de "Ambiente"; a segunda prova a idempotencia)

Expected nas duas: `2026_11_05_210000_create_treinamento_schemas_tables ... DONE`, sem erro. Conferir: `docker exec newsdc_dev_db psql -U sdc -d sdc_lista_vip_t -tAc "SELECT count(*) FROM information_schema.tables WHERE table_schema = 'treinamento' AND table_name = 'lista_vip'"` -> `1`.

- [ ] **Step 5: ver passar**

Run: o teste do Step 2 -> `OK (6 tests, ...)`; regressao -> linha de base.

- [ ] **Step 6: commit**

```bash
git add SDC/database/migrations/treinamento/2026_11_05_210000_create_treinamento_schemas_tables.php SDC/app/Modules/Treinamento/Models/ListaVip.php SDC/app/Modules/Treinamento/Models/Treinamento.php SDC/app/Modules/Treinamento/Enums/StatusInscricao.php
git commit -m "🗃️ db(treinamento): lista VIP do curso (tabela, chave na turma e model)"
```

### Task 2: CPF compartilhado

**Files:**
- Create: `SDC/app/Modules/Treinamento/Support/PessoaPorCpf.php`
- Modify: `SDC/app/Modules/Treinamento/Services/RegraDeReinscricaoService.php` (usos em :29, :67, :79; sai o bloco privado :125-147), `SDC/app/Modules/Treinamento/Services/CredencialQrService.php` (usos em :45 e :102; sai `mascararCpf()` :186-194), `SDC/app/Rules/CpfValido.php`
- Test: `SDC/tests/Feature/Treinamento/ListaVip/PessoaPorCpfTest.php`

**Interfaces:**
- Consumes: Tarefa 0.
- Produces (`final class PessoaPorCpf`, estaticos, sem estado):
  - `somenteDigitos(string $valor): string`
  - `cpfDe(Model|string $pessoa): string` - string: os digitos dela; model: os digitos de `->cpf` (vazio sem CPF).
  - `identidades(string $cpf): array` (`array<class-string, list<int>>`) - igual ao `identidadesDoCpf()` de hoje: `User` e `Cidadao::withTrashed()` (a regra das 3 inscricoes conta o cidadao excluido).
  - `mascarar(string $cpf): string` - `52998224725` -> `***.982.247-**`; sem 11 digitos -> `''`.
  - `App\Rules\CpfValido::valido(string $valor): bool` (estatico); `validate()` passa a chama-lo, mesma mensagem.

- [ ] **Step 1: escrever os testes** (`PessoaPorCpfTest extends ListaVipTestCase`)
  - `test_digitos_e_cpf_da_pessoa`: `somenteDigitos('529.982.247-25') === '52998224725'`; `cpfDe($servidor) === $servidor->cpf`; `cpfDe(' 529.982.247-25 ') === '52998224725'`.
  - `test_mascara`: `mascarar('52998224725') === '***.982.247-**'`; `mascarar('123') === ''`.
  - `test_cpf_valido_pelo_digito`: `CpfValido::valido()` true para `'529.982.247-25'`, `'11144477735'`, `'01234567890'`; false para `'111.111.111-11'`, `'52998224724'`, `'1234567890'`, `''`.
  - `test_identidades_contam_cidadao_excluido`: servidor e cidadao com o mesmo CPF, cidadao `delete()` -> `[User::class => [$servidor->id], Cidadao::class => [$cidadao->id]]`.
  - `test_regra_das_3_continua_igual`: `Curso` do catalogo com 3 turmas PRESENCIAL (`curso_id`), cidadao com inscricao PENDENTE nas 3 e depois excluido; `app(RegraDeReinscricaoService::class)->situacao($curso->id, <CPF dele com mascara>)` -> `bloqueado === true`, `contagem === 3`.
  - `test_credencial_mascara_como_antes`: `app(CredencialQrService::class)->paraServidor($servidor)['cpf_mascarado'] === PessoaPorCpf::mascarar($servidor->cpf)`.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/PessoaPorCpfTest.php"`
Expected: ERRORS com `Class "App\Modules\Treinamento\Support\PessoaPorCpf" not found`.

- [ ] **Step 3: implementar** `PessoaPorCpf` e `CpfValido::valido()`; os dois servicos trocam os privados por `PessoaPorCpf`, sem mudar comportamento.

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (6 tests, ...)`; regressao -> linha de base; `php -l` nos 4 arquivos de producao.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Support/PessoaPorCpf.php SDC/app/Modules/Treinamento/Services/RegraDeReinscricaoService.php SDC/app/Modules/Treinamento/Services/CredencialQrService.php SDC/app/Rules/CpfValido.php
git commit -m "♻️ refactor(treinamento): CPF compartilhado em PessoaPorCpf e CpfValido reaproveitavel"
```

### Task 3: Regra unica de visibilidade

**Files:**
- Create: `SDC/app/Modules/Treinamento/Support/VisibilidadeDoCurso.php`
- Modify: `SDC/app/Modules/Treinamento/Models/Treinamento.php` (escopo novo junto de `scopeParaPublico()` :401-404), `SDC/app/Modules/Treinamento/Enums/PublicoAlvo.php` (`de()`; `aceita()` :24-30 passa a delegar a ele)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/VisibilidadeDoCursoTest.php`

**Interfaces:**
- Consumes: T1 (`acesso_lista_vip`, `lista_vip`, `StatusInscricao::valoresAtivos()`), T2 (`PessoaPorCpf::cpfDe()`), `ProfessorService::PERMISSAO_ADMIN`.
- Produces (`final class VisibilidadeDoCurso`, estaticos, sem estado, seguro sob Octane):
  - `gerenciaTudo(?Model $pessoa): bool` - `User` com `treinamento.gestor.acessar` ou `treinamento.cursos.edit`.
  - `restringir(Builder $query, ?Model $pessoa, ?PublicoAlvo $publico = null): Builder`
  - `podeVer(Treinamento $curso, ?Model $pessoa, ?PublicoAlvo $publico = null): bool`
  - `exigir(Treinamento $curso, ?Model $pessoa, ?PublicoAlvo $publico = null): void` - `abort(404)` quando `podeVer()` e false.
  - `Treinamento::scopeVisivelPara($query, ?Model $pessoa, ?PublicoAlvo $publico = null)` -> delega a `restringir()` (como `scopeDaCategoriaOferta()` :407-410).
  - `PublicoAlvo::de(Model $pessoa): self` - `User` -> `SERVIDORES`; demais -> `CIDADAOS`.
  - `$publico` e a regra de hoje do ponto: `null` onde hoje nao ha filtro de publico; `SERVIDORES` em Meus cursos; `CIDADAOS` no portal; `PublicoAlvo::de($inscrito)` na inscricao e na sala.

A regra (qualquer clausula basta; (a) nunca alcanca curso sem lista, ver Notas 2):

```
(b) pessoa com inscricao em valoresAtivos(), deleted_at nulo, neste curso (inscrito_type = getMorphClass(), inscrito_id = getKey())
(c) acesso_lista_vip = false E (publico nulo OU publico_alvo = publico)       -- reusa scopeParaPublico()
(a) acesso_lista_vip = true  E gerenciaTudo(pessoa)                           -- decidido em PHP antes de montar a consulta
(a) acesso_lista_vip = true  E pessoa User designada em treinamento_professores
(d) acesso_lista_vip = true  E PessoaPorCpf::cpfDe(pessoa) em lista_vip deste curso
pessoa nula: so (c). Sem CPF e sem ser User: (a professor) e (d) nao casam.
```

- `restringir()`: as clausulas num `where` aninhado unico; colunas qualificadas por `$query->getModel()->getTable()`; (b), (a professor) e (d) com `whereExists` correlacionado (tudo no `sdc_treinamento`).
- `podeVer()`: atalho sem consulta para (c) e para (a) gestao; senao `restringir(Treinamento::query()->whereKey($curso->getKey()), ...)->exists()`. PHP e SQL saem da mesma regra. O model precisa vir com todas as colunas.

- [ ] **Step 1: escrever os testes** (`VisibilidadeDoCursoTest extends ListaVipTestCase`). Todo caso confere as duas formas com o helper:

```php
private function assertVe(bool $esperado, Treinamento $curso, ?Model $pessoa, ?PublicoAlvo $publico = null): void
{
    $this->assertSame($esperado, VisibilidadeDoCurso::podeVer($curso, $pessoa, $publico), 'podeVer');
    $this->assertSame($esperado, Treinamento::query()->whereKey($curso->id)->visivelPara($pessoa, $publico)->exists(), 'escopo');
}
```

  - `test_curso_sem_lista_segue_o_publico_do_ponto`: curso SERVIDORES sem lista: servidor + `SERVIDORES` -> true; servidor + `CIDADAOS` -> false; servidor + null -> true; pessoa null + null -> true.
  - `test_curso_com_lista_so_para_quem_esta_nela` (o publico do curso deixa de importar): curso A com lista e publico CIDADAOS: servidor na lista + `SERVIDORES` -> true; servidor fora + `SERVIDORES` -> false. Curso B com lista e publico SERVIDORES: cidadao na lista + `CIDADAOS` -> true; cidadao fora -> false. Pessoa null -> false nos dois.
  - `test_gestao_e_professor_designado_veem_curso_com_lista`: so `treinamento.gestor.acessar` -> true; so `treinamento.cursos.edit` -> true; `professorDe($curso)` -> true; `treinamento.professor.acessar` sem designacao -> false.
  - `test_inscricao_ativa_mantem_o_curso`: fora da lista, com inscricao PENDENTE -> true; APROVADA -> true; CANCELADA -> false; REPROVADA -> false; APROVADA excluida (`delete()`) -> false; cidadao APROVADO em curso SERVIDORES sem lista + `CIDADAOS` -> true.
  - `test_cpf_sem_conta_passa_a_ver_ao_criar_a_conta`: `naLista($curso, $cpf)` antes de existir conta; depois `servidor(cpf: $cpf)` -> true.
  - `test_exigir_responde_404`: `exigir()` fora da regra lanca `HttpException` com `getStatusCode() === 404`.
  - `test_publico_da_pessoa`: `PublicoAlvo::de($servidor) === PublicoAlvo::SERVIDORES`, `de($cidadao) === PublicoAlvo::CIDADAOS`. (Nao testar `aceita()`: a Tarefa 14 pode remove-lo.)

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/VisibilidadeDoCursoTest.php"`
Expected: ERRORS com `Class "App\Modules\Treinamento\Support\VisibilidadeDoCurso" not found`.

- [ ] **Step 3: implementar** a classe, o escopo e `PublicoAlvo::de()`.

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (7 tests, ...)`; regressao -> linha de base; `php -l` nos 3 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Support/VisibilidadeDoCurso.php SDC/app/Modules/Treinamento/Models/Treinamento.php SDC/app/Modules/Treinamento/Enums/PublicoAlvo.php
git commit -m "✨ feat(treinamento): regra unica de visibilidade do curso com lista VIP"
```

### Task 4: Listagem, detalhe, capa e divulgacao internos

**Files:**
- Modify: `M/Services/TreinamentoService.php` (`list()` :19-44, `getStatistics()` :129-137, `export()` :139-148), `M/Controllers/TreinamentoIndexController.php` (:26-28), `M/Controllers/TreinamentoExportController.php` (:19-21), `M/Controllers/TreinamentoShowController.php` (logo depois do 404 :36-38), `M/Controllers/CapaController.php` (:17-20), `M/Controllers/TreinamentoDivulgacaoImagemController.php` (:23)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/PontosInternosTest.php`

**Interfaces:**
- Consumes: T3 (`visivelPara`, `exigir`, `podeVer`).
- Produces: `TreinamentoService::list(array $filters = [], int $perPage = 15, ?Model $usuario = null): LengthAwarePaginator`, `getStatistics(?Model $usuario = null): array`, `export(array $filters = [], ?Model $usuario = null): array` - os tres com `->visivelPara($usuario)` e publico null (a listagem interna continua sem filtro de publico: nao objetivo do spec). Usuario null = so cursos sem lista.
- Pontos:
  - index e export passam `$request->user()`;
  - show: `VisibilidadeDoCurso::exigir($treinamento, $user)` logo depois do 404 de inexistente;
  - capa do SDC recebe `Request` e chama `exigir($treinamento, $request->user())` antes de responder (acrescimo: hoje nao confere nada);
  - divulgacao: `abort_unless($treinamento->estaPublicado() && VisibilidadeDoCurso::podeVer($treinamento, null), 404)` (rota publica: curso com lista responde 404 para todo mundo).

- [ ] **Step 1: escrever os testes** (`PontosInternosTest extends ListaVipTestCase`)
  - `test_listagem_esconde_o_curso_e_nao_conta_nas_estatisticas` [Review Focus 2]: curso com lista e curso sem lista; servidor fora: `treinamentos.index` com `search` do titulo de cada um -> so o sem lista aparece; guarda `statistics.total`; `naLista()` do servidor -> o com lista aparece e `statistics.total` sobe exatamente 1.
  - `test_gestor_ve_e_professor_designado_abre`: gestor acha o curso com lista na listagem; `professorDe($curso)` abre `treinamentos.show` (200).
  - `test_detalhe_404_fora_200_na_lista_e_200_inscrito_fora`: fora -> 404; na lista -> 200; outro servidor fora da lista com inscricao PENDENTE -> 200.
  - `test_capa_interna_segue_a_lista`: `comCapa()`; `treinamentos.capa` fora -> 404; na lista -> 200.
  - `test_divulgacao_de_curso_com_lista_responde_404_a_todos`: servidor na lista, logado, `treinamentos.divulgacao` -> 404.
  - `test_export_nao_leva_o_curso_de_quem_esta_fora`: servidor com `treinamento.cursos.export`, fora da lista: os `id` do JSON de `treinamentos.export` nao tem o curso.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/PontosInternosTest.php"`
Expected: FAILURES (curso aparece para quem esta fora; 200 onde se espera 404).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (6 tests, ...)`; regressao -> linha de base; `php -l` nos 6 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Services/TreinamentoService.php SDC/app/Modules/Treinamento/Controllers/TreinamentoIndexController.php SDC/app/Modules/Treinamento/Controllers/TreinamentoExportController.php SDC/app/Modules/Treinamento/Controllers/TreinamentoShowController.php SDC/app/Modules/Treinamento/Controllers/CapaController.php SDC/app/Modules/Treinamento/Controllers/TreinamentoDivulgacaoImagemController.php
git commit -m "✨ feat(treinamento): listagem, detalhe, capa e divulgacao internos respeitam a lista VIP"
```

### Task 5: Portal do cidadao

**Files:**
- Modify: `M/Controllers/Portal/CatalogoController.php` (:36 e :68-73), `M/Controllers/Portal/CapaController.php` (:23-30)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/PortalListaVipTest.php`

**Interfaces:**
- Consumes: T3.
- Produces: nada novo. Catalogo e detalhe: `Treinamento::query()->noCatalogo()->visivelPara($cidadao, PublicoAlvo::CIDADAOS)` no lugar de `paraPublico(PublicoAlvo::CIDADAOS)` (`$cidadao = Auth::guard('cidadao')->user()`; as rotas ja exigem `auth:cidadao`). As pastas (`ClassificacaoDeOferta::totais($query)`) passam a contar ja filtrado. Capa: `$cidadao !== null && $treinamento->estaPublicado() && VisibilidadeDoCurso::podeVer($treinamento, $cidadao, PublicoAlvo::CIDADAOS)`.

- [ ] **Step 1: escrever os testes** (`PortalListaVipTest extends ListaVipTestCase`; `actingAs($cidadao, 'cidadao')`)
  - `test_catalogo_mostra_curso_com_lista_so_ao_cidadao_da_lista`: curso com lista e publico SERVIDORES; `portal.treinamento.catalogo` com `categoria=LIVRE` e `search` do titulo: fora -> ausente; na lista -> presente.
  - `test_pastas_do_catalogo_nao_contam_o_curso_escondido` [Review Focus 2]: mesmo filtro de `search`; pasta `LIVRE` de `categorias` com `total` 0 fora e 1 na lista.
  - `test_detalhe_404_fora_200_na_lista_e_200_inscrito_que_saiu`: `portal.treinamento.eventos.show` fora -> 404; na lista -> 200; cidadao inscrito (APROVADO) e depois tirado da lista (`ListaVip::delete()`) -> 200.
  - `test_capa_do_portal_segue_a_lista`: `comCapa()`; `portal.treinamento.capa` fora -> 404; na lista -> 200.
  - `test_cpf_sem_conta_ve_o_curso_ao_criar_a_conta`: `naLista($curso, $cpf)`; depois `cidadao($cpf)` acha o curso no catalogo.
  - `test_curso_sem_lista_continua_so_para_cidadaos`: curso SERVIDORES sem lista fica ausente do catalogo do cidadao (a (c) nao mudou).

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/PortalListaVipTest.php"`
Expected: FAILURES (curso de publico SERVIDORES nunca aparece; curso com lista e publico CIDADAOS aparece a todos).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (6 tests, ...)`; regressao -> linha de base; `php -l` nos 2 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Controllers/Portal/CatalogoController.php SDC/app/Modules/Treinamento/Controllers/Portal/CapaController.php
git commit -m "✨ feat(treinamento): catalogo, detalhe e capa do portal respeitam a lista VIP"
```

### Task 6: Meus cursos do servidor

**Files:**
- Modify: `M/Controllers/Aluno/MeusCursosController.php` (`__invoke()` :46-78 passa o `User`; `continuar()` :88-112 e `cursos()` :180-193 recebem o `User`; `curso()` :245-272; `disponiveis()` :282-303; `disponivel()` :308-323), `M/Support/NovasVersoesDoAluno.php` (`para()` :26-58, `vigentes()` :64-74)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/MeusCursosListaVipTest.php`

**Interfaces:**
- Consumes: T3.
- Produces (a T13 le no card):
  - `'lista_vip' => (bool) ...->acesso_lista_vip` nos arrays de `curso()` e de `disponivel()`.
  - `disponiveis(User $usuario, Collection $inscricoes)`: `->visivelPara($usuario, PublicoAlvo::SERVIDORES)` no lugar de `->paraPublico(PublicoAlvo::SERVIDORES)`; o resto igual.
  - `NovasVersoesDoAluno::para(Collection $inscricoes, Model $pessoa): array` - `vigentes()` ganha `->visivelPara($pessoa)` (publico null: so a lista muda o card; Notas 4).

- [ ] **Step 1: escrever os testes** (`MeusCursosListaVipTest extends ListaVipTestCase`)
  - `test_disponiveis_mostra_curso_com_lista_de_cidadaos_ao_servidor_da_lista`: curso com lista e publico CIDADAOS; `treinamentos.aluno.index?categoria=LIVRE`: `disponiveis` tem o curso com `lista_vip` true.
  - `test_disponiveis_esconde_o_curso_e_a_pasta_nao_conta` [Review Focus 2]: servidor fora, curso com lista e publico SERVIDORES: ausente de `disponiveis`; na raiz, `total` da pasta `LIVRE` em `categorias` sobe exatamente 1 depois de `naLista()`.
  - `test_card_de_nova_versao_respeita_a_lista_da_versao_nova` [Review Focus 4]: `Curso` do catalogo; v1 (`versao` 1) sem lista, servidor APROVADO e concluido (`forceFill(['concluido_em' => now()])`); v2 (`versao` 2, mesmo `curso_id`) publicada com lista. Em `meus_cursos` (`?categoria=LIVRE`) o card da v1 tem `nova_versao` null; depois de `naLista($v2, $servidor)`, `nova_versao.id === $v2->id`.
  - `test_card_de_curso_inscrito_traz_lista_vip`: inscrito APROVADO em curso com lista -> item de `meus_cursos` com `lista_vip` true.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/MeusCursosListaVipTest.php"`
Expected: FAILURES (curso de publico CIDADAOS ausente; `nova_versao` preenchido; chave `lista_vip` inexistente).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (4 tests, ...)`; regressao -> linha de base; `php -l` nos 2 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Controllers/Aluno/MeusCursosController.php SDC/app/Modules/Treinamento/Support/NovasVersoesDoAluno.php
git commit -m "✨ feat(treinamento): Meus cursos do servidor respeita a lista VIP"
```

### Task 7: Inscricao

**Files:**
- Modify: `M/Controllers/InscricaoSelfStoreController.php` (:24-26), `M/Controllers/Portal/InscricaoController.php` (:22-25), `M/Services/InscricaoService.php` (:82-84), `M/Models/Treinamento.php` (`aprovaInscricaoNaHora()` :212-220)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/InscricaoListaVipTest.php`

**Interfaces:**
- Consumes: T3.
- Produces:
  - SDC: `VisibilidadeDoCurso::exigir($treinamento, $request->user())` antes do service (404).
  - Portal: `->publicado()->visivelPara(Auth::guard('cidadao')->user())->where('link_publico_slug', $slug)->firstOrFail()` (publico null: curso sem lista segue para o service, que da a mensagem de perfil de hoje).
  - Service (:82-84): `if (! VisibilidadeDoCurso::podeVer($treinamento, $inscrito, PublicoAlvo::de($inscrito)))` lanca a `DomainException` de hoje (`'Este treinamento nao e destinado ao seu perfil.'`, texto inalterado). Vale para `inscrever()` e `inscreverParaAtualizacao()` (mesmo `registrarInscricao()`).
  - `aprovaInscricaoNaHora()`: `|| (bool) $this->acesso_lista_vip`; docblock: estar na lista ja e o aval do gestor; reinscricao, vagas, periodo e situacao continuam no `InscricaoService`.

- [ ] **Step 1: escrever os testes** (`InscricaoListaVipTest extends ListaVipTestCase`; cursos com lista de tutoria, `com_tutoria` true e `inscricao_aprovacao_automatica` false, para a aprovacao vir so da lista)
  - `test_post_do_servidor_fora_da_lista_responde_404`: `treinamentos.inscrever` -> 404; nenhuma inscricao criada.
  - `test_servidor_da_lista_se_inscreve_aprovado_na_hora`: 302 com `success` `'Inscricao realizada e aprovada!'`; inscricao APROVADA com `data_aprovacao`.
  - `test_cidadao_fora_404_e_da_lista_aprovado_na_hora`: `portal.treinamento.inscricoes.store` fora -> 404; na lista -> inscricao APROVADA.
  - `test_aprovacao_na_hora_nao_fura_a_regra_das_3`: curso com lista no mesmo `curso_id` de 3 turmas PRESENCIAL em que o servidor tem inscricao PENDENTE: sessao com erro `inscricao` contendo `limite`; nenhuma inscricao nova.
  - `test_aprovacao_na_hora_nao_fura_vagas`: `numero_vagas` 1 ja ocupada por outra inscricao APROVADA: erro `inscricao` contendo `vagas`; nenhuma inscricao nova.
  - `test_servico_recusa_quem_nao_esta_na_lista`: `app(InscricaoService::class)->inscrever($curso, $servidorFora)` lanca `DomainException` `'Este treinamento nao e destinado ao seu perfil.'`.
  - `test_atualizacao_para_versao_com_lista_recusa_quem_nao_esta_nela`: `inscreverParaAtualizacao($cursoComLista, $servidorFora, $inscricaoDeOutroCurso)` lanca a mesma `DomainException`.
  - `test_gestor_fora_da_lista_se_inscreve`: regra (a) ao pe da letra (Notas 12): inscricao APROVADA.
  - `test_curso_sem_lista_mantem_a_mensagem_de_perfil`: servidor em curso CIDADAOS sem lista: 302 com erro `inscricao` `'Este treinamento nao e destinado ao seu perfil.'` (nao 404).

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/InscricaoListaVipTest.php"`
Expected: FAILURES (302 onde se espera 404; inscricao PENDENTE onde se espera APROVADA).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (9 tests, ...)`; regressao -> linha de base; `php -l` nos 4 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Controllers/InscricaoSelfStoreController.php SDC/app/Modules/Treinamento/Controllers/Portal/InscricaoController.php SDC/app/Modules/Treinamento/Services/InscricaoService.php SDC/app/Modules/Treinamento/Models/Treinamento.php
git commit -m "✨ feat(treinamento): inscricao restrita a lista VIP e aprovada na hora"
```

### Task 8: Quem ja esta inscrito nao perde acesso

**Files:**
- Modify: `M/Support/InscricaoDoAluno.php` (`aprovada()` :25-40, `paraAvaliar()` :49-63), `M/Services/Video/AutorizacaoVideoService.php` (:236)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/AcessoDoInscritoTest.php`

**Interfaces:**
- Consumes: T3 (`podeVer`, `PublicoAlvo::de`).
- Produces: nada novo. Sala e avaliacao deixam de conferir `publico_alvo` (e nao conferem lista) quando ha inscricao APROVADA; sem ela: `abort_unless(VisibilidadeDoCurso::podeVer($treinamento, $inscrito, PublicoAlvo::de($inscrito)), 404)` e depois o 403 de hoje (Notas 5). Um metodo privado comum aos dois (DRY). Video :236: elegivel = `$curso->alunoAcessaAgora()`; a inscricao APROVADA logo abaixo decide.

- [ ] **Step 1: escrever os testes** (`AcessoDoInscritoTest extends ListaVipTestCase`; helper privado `pastaComItem(Treinamento $curso, TipoItem $tipo, array $extra = []): ModuloItem` como `RegrasF1TestCase::pasta()`/`itemPdf()`)
  - `test_sala_continua_aberta_depois_de_sair_da_lista`: servidor APROVADO em curso com lista, tirado da lista -> `treinamentos.aluno.sala` 200.
  - `test_sala_continua_com_lista_desligada_e_publico_trocado`: mesmo servidor, `ligarLista($curso, false)` e `publico_alvo` CIDADAOS -> 200 (hoje daria 404).
  - `test_sala_do_portal_continua_para_cidadao_que_saiu_da_lista`: `portal.treinamento.cursos.sala` -> 200.
  - `test_sem_inscricao_404_fora_e_403_na_lista`: servidor sem inscricao: fora da lista -> 404; na lista -> 403.
  - `test_avaliacao_aceita_inscrito_que_saiu_da_lista`: `InscricaoDoAluno::paraAvaliar($curso, $servidor)->id === $inscricao->id`.
  - `test_video_continua_liberado_para_quem_saiu_da_lista`: `Video` (`PRONTO`, `hls_versao` `tst-v1`, `duracao_segundos` 90, dono outro usuario) num item `VIDEO` da primeira pasta; servidor APROVADO tirado da lista e publico trocado -> `app(AutorizacaoVideoService::class)->podeAssistir($video, $servidor, null)` true.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/AcessoDoInscritoTest.php"`
Expected: FAILURES (404 com publico trocado; `podeAssistir` false).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (6 tests, ...)`; regressao -> linha de base; `php -l` nos 2 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Support/InscricaoDoAluno.php SDC/app/Modules/Treinamento/Services/Video/AutorizacaoVideoService.php
git commit -m "🐛 fix(treinamento): inscrito nao perde sala, avaliacao e video ao sair da lista ou do publico"
```

### Task 9: Nova versao leva a lista

**Files:**
- Modify: `M/Services/Versoes/NovaVersaoDoCursoService.php` (docblock :21-28, `criarEmTransacao()` :84-86, `forceFill` de `criarRascunho()` :131-141, metodo novo ao lado de `copiarProfessores()` :152-161), `M/Services/Versoes/AvisoDeNovaVersao.php` (laco :34-44)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/NovaVersaoListaVipTest.php`

**Interfaces:**
- Consumes: T1 (`ListaVip`), T3 (`podeVer`).
- Produces: `criarRascunho()` grava `'acesso_lista_vip' => (bool) $vigente->acesso_lista_vip`; `private copiarListaVip(Treinamento $origem, Treinamento $destino): void`, chamado logo depois de `copiarProfessores()`: um `INSERT ... SELECT` (`ListaVip::query()->insertUsing(...)`) com `cpf` e `adicionado_por` da origem e `created_at`/`updated_at` agora. `AvisoDeNovaVersao::avisar()` pula o inscrito para quem `! VisibilidadeDoCurso::podeVer($nova, $inscrito)` (publico null; Notas 4).

- [ ] **Step 1: escrever os testes** (`NovaVersaoListaVipTest extends ListaVipTestCase`)
  - `test_nova_versao_leva_chave_e_lista`: v1 com lista e 2 CPFs (um com `adicionado_por` do gestor); `app(NovaVersaoDoCursoService::class)->criar($v1, $gestor)->rascunho`: `acesso_lista_vip` true; CPFs iguais aos da v1; `adicionado_por` preservado.
  - `test_nova_versao_de_curso_sem_lista_nasce_sem_lista`: `acesso_lista_vip` false e `listaVip()->count() === 0`.
  - `test_aviso_de_versao_com_lista_so_vai_para_quem_esta_nela` [Review Focus 4]: `Mail::fake()`; dois servidores formados na v1 (`concluido_em`); v2 publicada com lista e so um deles nela; `app(AvisoDeNovaVersao::class)->avisar($v2)` devolve 1; `Mail::assertQueued(NovaVersaoDisponivelMail::class, 1)` e para o e-mail de quem esta na lista.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/NovaVersaoListaVipTest.php"`
Expected: FAILURES (rascunho sem chave e sem lista; 2 e-mails).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (3 tests, ...)`; regressao -> linha de base; `php -l` nos 2 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Services/Versoes/NovaVersaoDoCursoService.php SDC/app/Modules/Treinamento/Services/Versoes/AvisoDeNovaVersao.php
git commit -m "✨ feat(treinamento): nova versao leva a lista VIP e o aviso respeita a lista"
```

### Task 10: Gestao da lista (rotas, servicos, busca)

**Files:**
- Create: `M/Enums/TipoPessoaListaVip.php`, `M/Services/ListaVip/ListaVipConsulta.php`, `M/Services/ListaVip/ListaVipComandos.php`, `M/Resources/ListaVipResource.php`
- Create: `M/Requests/Professor/ListaVip/BuscarPessoasListaVipRequest.php`, `AdicionarPessoaListaVipRequest.php`, `ColarCpfsListaVipRequest.php`, `AcessoListaVipRequest.php`
- Create: `M/Controllers/Professor/ListaVip/ListaVipController.php`, `ListaVipBuscaController.php`, `ListaVipPessoaStoreController.php`, `ListaVipPessoaDestroyController.php`, `ListaVipColarController.php`, `ListaVipAcessoController.php`
- Modify: `M/Models/ListaVip.php` (dois metodos), `SDC/routes/modules/treinamento-professor.php` (`use` no topo; grupo novo dentro do grupo `leciona.curso` :82-115, depois da rota `gestao` :90)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/GestaoDaListaVipTest.php`

**Interfaces:**
- Consumes: T1 (model, relacoes, `valoresAtivos()`), T2 (`PessoaPorCpf`, `CpfValido::valido()`), `AcompanhamentoService::contarPendentes()`, `AvisoDeCursos::avisarCursos()`.
- Produces (T11 e T12 dependem destes nomes):

```php
// Lista VIP do curso: cuida dela quem abre a Gestao (mesma condicao do item no menu).
Route::prefix('/{treinamento}/lista-vip')->name('lista-vip')->middleware('can:treinamento.gestor.acessar')->group(function () {
    Route::get('/', ListaVipController::class);                                   // treinamentos.professor.lista-vip
    Route::get('/pessoas', ListaVipBuscaController::class)->name('.busca');        // JSON, ?q=
    Route::post('/pessoas', ListaVipPessoaStoreController::class)->name('.pessoas.store');
    Route::delete('/pessoas/{entrada}', ListaVipPessoaDestroyController::class)->whereNumber('entrada')->name('.pessoas.destroy');
    Route::post('/colar', ListaVipColarController::class)->name('.colar');         // JSON
    Route::patch('/acesso', ListaVipAcessoController::class)->name('.acesso');
});
```

  - Pagina Inertia `Treinamento/Professor/ListaVip`, props: `curso: {id, titulo, publicado}`, `lista_vip: {ligada: bool, total: int}`, `pessoas: {data, links, meta}` (`ListaVipResource::collection` do paginador, 20 por pagina, `?page=`, `withPath`), `pendentes: int`.
  - `ListaVipResource` (uma linha): `id`, `cpf_mascarado`, `nome` (null = sem conta), `tipo` (`SERVIDOR|CIDADAO|SEM_CONTA`), `tipo_label`, `inscrito` (bool), `adicionado_em` (`d/m/Y`), `adicionado_por` (nome ou null).
  - Busca (JSON, ate 20 itens): `[{tipo: 'SERVIDOR'|'CIDADAO', tipo_label, id, nome, cpf_mascarado, na_lista: bool}]`.
  - Colar (JSON): `{adicionados: int, ja_estavam: int, invalidos: list<string>}`; sem `cpfs` -> 422.
  - Adicionar, remover e acesso: `back()` com flash `success` ou `info`; erro de regra em `errors.pessoa`.
  - `enum TipoPessoaListaVip: string` (`SERVIDOR`, `CIDADAO`, `SEM_CONTA`; `getLabel()`: "Servidor", "Cidadão", "Sem conta").
  - `ListaVip::tipoDePessoa(): TipoPessoaListaVip` (servidor vence cidadao); `ListaVip::inscritoNoCurso(): bool` (inscricao em `valoresAtivos()` neste curso por qualquer das duas contas, filtrando a colecao carregada).
  - `ListaVipConsulta`: `resumo(Treinamento $curso): array` (`{ligada, total}`), `pagina(Treinamento $curso, int $pagina = 1): LengthAwarePaginator`, `buscarPessoas(Treinamento $curso, string $termo): array`.
  - `ListaVipComandos`: `definirAcesso(Treinamento $curso, bool $ligada): void`, `adicionarConta(Treinamento $curso, TipoPessoaListaVip $tipo, int $id, User $autor): bool` (true = entrou, false = ja estava), `colarCpfs(Treinamento $curso, string $texto, User $autor): array` (`{adicionados, ja_estavam, invalidos}`), `remover(Treinamento $curso, int $entradaId): void`.

Regras de cada peca:
- `pagina()`: `created_at desc, id desc`; eager `servidor.inscricoesTreinamento` e `cidadao.inscricoes` restritos a este curso e a `valoresAtivos()`, mais `adicionadoPor`: numero fixo de consultas por pagina, nenhuma por linha.
- `buscarPessoas()`: termo aparado com menos de 3 caracteres -> `[]`; termo so com digitos, `.`, `-` e espaco -> `cpf LIKE '<digitos>%'`; senao `name ILIKE '%termo%'` com `\ % _` escapados (Notas 3); ate 10 `User` e ate 10 `Cidadao` (sem excluidos), ordem por nome; `na_lista` numa consulta so; CPF sempre mascarado.
- `definirAcesso()`: `forceFill(['acesso_lista_vip' => $ligada])->save()` (o observer do curso ja avisa as telas abertas).
- `adicionarConta()`: `User::query()->find()` ou `Cidadao::query()->find()` (excluido nao conta); inexistente ou CPF sem 11 digitos -> `DomainException('Pessoa não encontrada.')`; `firstOrCreate` por (`treinamento_id`, `cpf`) com `adicionado_por`; `AvisoDeCursos::avisarCursos()` quando entrou.
- `colarCpfs()`: pedacos por `preg_split('/[\s,;]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY)`; `CpfValido::valido()` decide; validos sem repetir (pelos digitos); invalidos devolvidos como colados, sem repetir, na ordem; `insertOrIgnore` (corrida com outro gestor nao vira 500); `adicionados` = linhas inseridas; `ja_estavam` = validos distintos - adicionados; aviso quando `adicionados > 0`.
- `remover()`: `ListaVip::query()->where('treinamento_id', $curso->id)->findOrFail($entradaId)->delete()` (entrada de outro curso = 404); aviso.
- Requests (`authorize()` true; a rota autoriza): busca `q` nullable string max:100 com `termo(): string`; adicionar `tipo` `in:SERVIDOR,CIDADAO` e `id` integer min:1 com `tipo(): TipoPessoaListaVip`; colar `cpfs` required string max:20000; acesso `ligada` required boolean.
- Flash: adicionar `success` "Pessoa adicionada à lista VIP." ou `info` "Essa pessoa já estava na lista VIP."; remover "Pessoa removida da lista VIP."; ligar "Lista VIP ligada: só quem está na lista vê o curso."; desligar "Lista VIP desligada: o curso volta a seguir o público."

- [ ] **Step 1: escrever os testes** (`GestaoDaListaVipTest extends ListaVipTestCase`; linhas da pagina lidas por `cpf_mascarado` a partir de `$resposta->viewData('page')['props']['pessoas']['data']`)
  - `test_gestor_abre_a_pagina_com_resumo_e_linhas`: lista ligada com servidor, cidadao inscrito PENDENTE e um CPF sem conta (`adicionado_por` do gestor). `component('Treinamento/Professor/ListaVip', false)`, `lista_vip.ligada` true, `lista_vip.total` 3, 3 linhas; servidor: `tipo` `SERVIDOR`, `nome` dele, `cpf_mascarado` = `PessoaPorCpf::mascarar()`, `inscrito` false; cidadao: `inscrito` true; sem conta: `tipo` `SEM_CONTA`, `nome` null, `adicionado_por` = nome do gestor.
  - `test_tipo_prioriza_servidor_e_cidadao_excluido_vira_sem_conta` [Review Focus 3]: CPF com servidor e cidadao -> `SERVIDOR`, e `inscrito` true quando so o cidadao esta inscrito; CPF so de cidadao excluido -> `SEM_CONTA`.
  - `test_so_quem_abre_a_gestao_cuida_da_lista`: professor designado sem `treinamento.gestor.acessar`: as seis rotas -> 403; gestor em curso PRESENCIAL -> 404 (`leciona.curso`).
  - `test_liga_e_desliga`: PATCH `ligada` true -> `acesso_lista_vip` true e flash `success`; false -> false; sem `ligada` -> erro de validacao `ligada`.
  - `test_adiciona_conta_pela_busca_sem_duplicar`: `SERVIDOR` e `CIDADAO` entram com o CPF da conta e `adicionado_por` do gestor; repetir -> flash `info` e contagem igual; cidadao excluido -> erro `pessoa`.
  - `test_colar_cpfs_de_planilha` [Review Focus 1]:

```php
$curso = $this->ligarLista($this->cursoEad());
[$a, $b] = [$this->cpfValido(), $this->cpfValido()];
$this->naLista($curso, $b);
$mascarado = substr($a, 0, 3).'.'.substr($a, 3, 3).'.'.substr($a, 6, 3).'-'.substr($a, 9);
$this->logarComo($this->gestor());

$this->postJson(route('treinamentos.professor.lista-vip.colar', $curso->id), [
    'cpfs' => "{$mascarado}, {$b}\n {$a}; 52998224724\tabc 1234567890",
])->assertOk()->assertExactJson([
    'adicionados' => 1,
    'ja_estavam' => 1,
    'invalidos' => ['52998224724', 'abc', '1234567890'],
]);
$this->assertSame(2, $curso->listaVip()->count());
```

  - `test_remover_de_outro_curso_responde_404`: DELETE com a entrada de outro curso -> 404; a propria -> flash `success` e some do banco.
  - `test_busca_por_nome_e_por_cpf` [Review Focus 5]: servidor e cidadao com o mesmo trecho aleatorio no nome, o cidadao ja na lista: `?q=<trecho>` traz os dois com `tipo`, `cpf_mascarado` e `na_lista` certos (cidadao true); `?q=` com os 6 primeiros digitos do servidor mascarados (`123.456`) traz o servidor; `?q=%25%25%25` e `?q=_` -> 200 sem nenhuma das pessoas do teste; `?q=ab` -> `[]`.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/GestaoDaListaVipTest.php"`
Expected: ERRORS com `Route [treinamentos.professor.lista-vip] not defined`.

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (8 tests, ...)`; regressao -> linha de base (inclui `GestaoAutorizacaoTest`); `php -l` em cada arquivo novo; `RODAR "php artisan route:list --name=lista-vip"` -> as 6 rotas, todas com `leciona.curso` e `can:treinamento.gestor.acessar`.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Enums/TipoPessoaListaVip.php SDC/app/Modules/Treinamento/Services/ListaVip SDC/app/Modules/Treinamento/Resources/ListaVipResource.php SDC/app/Modules/Treinamento/Requests/Professor/ListaVip SDC/app/Modules/Treinamento/Controllers/Professor/ListaVip SDC/app/Modules/Treinamento/Models/ListaVip.php SDC/routes/modules/treinamento-professor.php
git commit -m "✨ feat(treinamento): gestao da lista VIP (rotas, servicos e busca de pessoas)"
```

### Task 11: Item Lista VIP no menu do curso

**Files:**
- Modify: `SDC/resources/js/Components/Organisms/Treinamento/Professor/MenuCurso.vue` (props :32-36, grupo de gestao :53-60, `Badge` do contador :141 e :165, "Situação do curso" :172-184)
- Modify: paginas em `SDC/resources/js/Pages/Treinamento/Professor/`: `Alunos.vue` (props :18-23, menu :54), `Conteudo.vue` (props :29-33, menu :328), `Correcoes.vue` (props :16-20, menu :65), `Gestao.vue` (props :10-16, menu :29), `Provas.vue` (props :16-20, menu :46)
- Modify: controllers em `M/Controllers/Professor/`: `AlunosController.php` (:22-27), `ConteudoController.php` (:60-70), `CorrecoesController.php` (:21-25), `GestaoController.php` (:28-32), `Prova/ProvasController.php` (:23-27)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/MenuDoCursoListaVipTest.php`

**Interfaces:**
- Consumes: T10 (`ListaVipConsulta::resumo()`, rota `treinamentos.professor.lista-vip`).
- Produces (a T12 usa): prop `listaVip: { type: Object, default: null }` (`{ ligada, total }`) no `MenuCurso`; chave de entrada ativa `'lista-vip'`; prop de pagina `lista_vip` nas cinco paginas.
- Controllers: `'lista_vip' => $this->listaVip->resumo($treinamento)` ao lado de `pendentes`, com `ListaVipConsulta $listaVip` injetado no construtor.
- Paginas: `lista_vip: { type: Object, default: null }` nas props e `:lista-vip="lista_vip"` no `MenuCurso`.
- MenuCurso:
  - no grupo "Gestão da turma", dentro do mesmo `can('treinamento.gestor.acessar')`, depois de "Gestão": `{ chave: 'lista-vip', rotulo: 'Lista VIP', icone: StarIcon, dica: 'Quem pode ver e se inscrever neste curso', href: route('treinamentos.professor.lista-vip', props.curso.id), contador: props.listaVip?.total ?? 0, varianteContador: 'default' }`;
  - os dois `Badge` do contador passam a `:variant="entrada.varianteContador ?? 'warning'"` (Correções segue `warning`);
  - em "Situação do curso", no desktop e no celular, com `listaVip?.ligada`: "Acesso: só a lista VIP (N pessoa/pessoas)", no estilo da linha de rascunho (`text-xs`, cores `slate` com `dark:`).

- [ ] **Step 1: escrever o teste** (`MenuDoCursoListaVipTest extends ListaVipTestCase`)
  - `test_paginas_do_menu_trazem_o_resumo_da_lista` com `#[DataProvider]` das rotas `treinamentos.professor.conteudo`, `.provas`, `.correcoes`, `.alunos`, `.gestao`: gestor, curso com lista ligada e 2 pessoas -> 200, `lista_vip.ligada` true, `lista_vip.total` 2.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/MenuDoCursoListaVipTest.php"`
Expected: FAILURES (`Property [lista_vip] does not exist`), 5 vezes.

- [ ] **Step 3: implementar** controllers, paginas e `MenuCurso`.

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (5 tests, ...)`; regressao -> linha de base; `php -l` nos 5 controllers; `CHECA_SFC` no `MenuCurso.vue` e nas 5 paginas -> 6 linhas `ok`.

- [ ] **Step 5: commit**

```bash
git add SDC/resources/js/Components/Organisms/Treinamento/Professor/MenuCurso.vue SDC/resources/js/Pages/Treinamento/Professor/Alunos.vue SDC/resources/js/Pages/Treinamento/Professor/Conteudo.vue SDC/resources/js/Pages/Treinamento/Professor/Correcoes.vue SDC/resources/js/Pages/Treinamento/Professor/Gestao.vue SDC/resources/js/Pages/Treinamento/Professor/Provas.vue SDC/app/Modules/Treinamento/Controllers/Professor/AlunosController.php SDC/app/Modules/Treinamento/Controllers/Professor/ConteudoController.php SDC/app/Modules/Treinamento/Controllers/Professor/CorrecoesController.php SDC/app/Modules/Treinamento/Controllers/Professor/GestaoController.php SDC/app/Modules/Treinamento/Controllers/Professor/Prova/ProvasController.php
git commit -m "✨ feat(treinamento): item Lista VIP no menu do curso com contador e situacao"
```

### Task 12: Tela da lista VIP

**Files:**
- Create: `SDC/resources/js/Pages/Treinamento/Professor/ListaVip.vue`
- Create: `SDC/resources/js/Components/Organisms/Treinamento/ListaVip/AcessoListaVip.vue`, `BuscaPessoaListaVip.vue`, `ColarCpfsListaVip.vue`, `TabelaListaVip.vue`
- Modify: `SDC/resources/js/Composables/ui/trilhas/treinamento.js` (entrada nova depois de :86)

**Interfaces:**
- Consumes: T10 (props da pagina, rotas e formatos JSON), T11 (`MenuCurso` com `ativo="lista-vip"` e `:lista-vip`).
- Produces: nada para outras tarefas.
- Pagina: `defineOptions({ layout: AuthenticatedLayout })`; `PageHeader` (titulo `curso.titulo`, descricao "Quem pode ver e se inscrever neste curso.", `moduleIcon('treinamento')`, `variant="gradient"`); a mesma grade de `Alunos.vue`/`Gestao.vue` (`mt-6 grid grid-cols-1 gap-6 lg:grid-cols-[14rem_1fr]`) com o `MenuCurso` e uma coluna `min-w-0 space-y-6` com os quatro organismos.
- `AcessoListaVip` (props `cursoId`, `listaVip`): `ToggleField` "Só a lista VIP vê este curso"; mudar abre o `ConfirmDialog` por `useConfirmacao`; confirmar -> `router.patch(route('treinamentos.professor.lista-vip.acesso', cursoId), { ligada }, { preserveScroll: true })`; cancelar devolve a chave.
- `BuscaPessoaListaVip` (prop `cursoId`): campo de texto com `useBuscaSobDemanda(() => route('treinamentos.professor.lista-vip.busca', cursoId), { minimo: 3 })`; cada resultado com nome (`min-w-0 truncate`), `Badge` do tipo (`cor` `blue` para Servidor e `purple` para Cidadão, como `Alunos.vue:88`), CPF mascarado e botao "Adicionar" (`router.post(route('treinamentos.professor.lista-vip.pessoas.store', cursoId), { tipo, id }, { preserveScroll: true })`) ou "Já está na lista" desabilitado.
- `ColarCpfsListaVip` (prop `cursoId`): `FormTextarea` + botao "Adicionar CPFs"; `axios.post(route('treinamentos.professor.lista-vip.colar', cursoId), { cpfs })`; mostra o resultado (`role="status"`) e chama `router.reload({ only: ['pessoas', 'lista_vip'], preserveScroll: true })`; limpa o texto so quando nao sobrou invalido.
- `TabelaListaVip` (props `cursoId`, `pessoas`): `ResponsiveTable` (desktop: tabela dentro de `overflow-x-auto`; celular: cards com `mobile-fields` CPF, Tipo, Inscrito, Adicionado em, e o Remover em `mobile-actions`); `ListEmptyState` quando vazia; `Pagination` quando `meta.last_page > 1`, com `router.get(route('treinamentos.professor.lista-vip', cursoId), { page }, { preserveState: true, preserveScroll: true, only: ['pessoas'] })`; "Remover" abre o `ConfirmDialog` e confirma com `router.delete(route('treinamentos.professor.lista-vip.pessoas.destroy', { treinamento: cursoId, entrada: linha.id }), { preserveScroll: true })`.
- Trilha: `'Treinamento/Professor/ListaVip': () => [inicio, capacitacoes, areaDoGestor, aqui('Lista VIP')]`.
- Os flashes do servidor ja viram aviso pelo layout: sem toast duplicado nas acoes do router.

Textos de tela:

| Onde | Texto |
|---|---|
| Chave | "Só a lista VIP vê este curso"; descricao "Ligada, o curso some para quem não está na lista. Quem já está inscrito continua." |
| Confirmar ligar | titulo "Ligar a lista VIP"; mensagem "Só quem estiver na lista verá este curso e poderá se inscrever."; com lista vazia, descricao "A lista está vazia: ninguém além da gestão verá o curso até você adicionar pessoas."; botao "Ligar"; variante `warning` |
| Confirmar desligar | titulo "Desligar a lista VIP"; mensagem "O curso volta a aparecer para o público de sempre."; botao "Desligar"; variante `info` |
| Busca | rotulo "Buscar pessoa"; placeholder "Nome ou CPF de servidor ou cidadão"; curto "Digite ao menos 3 letras ou números."; vazio "Ninguém encontrado. Quem ainda não tem conta entra pelo CPF, em Colar CPFs."; falha "Não foi possível buscar agora." |
| Colar | rotulo "Colar CPFs"; placeholder "Um por linha, ou separados por vírgula, ponto e vírgula ou espaço. Pode colar com máscara."; resultado "N adicionado(s) · M já estava(m) na lista" e, se houver, "CPFs inválidos: a, b, c" |
| Tabela | colunas "Pessoa", "CPF", "Tipo", "Inscrito", "Adicionado em"; sem nome "Sem conta ainda"; "por {nome}" sob a data; vazia "Ninguém na lista ainda" com "Adicione pessoas pela busca ou colando CPFs." |
| Confirmar remover | titulo "Remover da lista VIP"; mensagem "Remover {nome ou 'este CPF'} da lista?"; inscrita: "Esta pessoa já está inscrita no curso e continua inscrita."; senao "Ela deixa de ver o curso enquanto a lista estiver ligada."; botao "Remover"; variante `danger` |

- [ ] **Step 1: escrever** a pagina, os quatro organismos e a trilha.

- [ ] **Step 2: compilar os SFC**

Run: `CHECA_SFC` em cada um dos 5 `.vue` novos.
Expected: 5 linhas `ok <nome>.vue`.

- [ ] **Step 3: conferir a trilha**

Run: `node --input-type=module -e "const m = await import('file:///C:/Users/x24679188/Documents/Github/NewSDC/.worktrees/lista-vip/SDC/resources/js/Composables/ui/trilhas/treinamento.js'); console.log(m.trilhaTreinamento('Treinamento/Professor/ListaVip', { curso: { id: 1 } }).map((i) => i.label).join(' > '))"`
Expected: `Início > Capacitações > Área do Gestor > Lista VIP`

- [ ] **Step 4: conferir as regras do front** nos 5 arquivos novos: nenhum `confirm(` nativo, nenhum `:global(`, nenhum `prefers-color-scheme`, nenhum `<style>` com Tailwind fora de `.vue` (grep sem resultado); o contrato com o backend segue de pe: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/GestaoDaListaVipTest.php"` -> OK.

- [ ] **Step 5: commit**

```bash
git add SDC/resources/js/Pages/Treinamento/Professor/ListaVip.vue SDC/resources/js/Components/Organisms/Treinamento/ListaVip SDC/resources/js/Composables/ui/trilhas/treinamento.js
git commit -m "✨ feat(treinamento): tela da lista VIP (chave, busca, colar CPFs e tabela)"
```

### Task 13: Selo Lista VIP e ajuda no campo Publico

**Files:**
- Create: `SDC/resources/js/Components/Molecules/Treinamento/SeloListaVip.vue`
- Modify: `M/Resources/TreinamentoResource.php` (:25-27), `M/Resources/TreinamentoListResource.php` (:23-25)
- Modify: `SDC/resources/js/Components/Molecules/Treinamento/CursoEadCard.vue` (:103-110), `SDC/resources/js/Components/Molecules/Treinamento/TreinamentoCard.vue` (:76-83), `SDC/resources/js/Components/Treinamento/TreinamentoHeader.vue` (:10-20), `SDC/resources/js/Pages/Treinamento/Portal/Detalhe.vue` (:83-86), `SDC/resources/js/Pages/Treinamento/TreinamentoShow.vue` (:84-88), `SDC/resources/js/Templates/Treinamento/TreinamentoEditTemplate.vue` (:142-150)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/SeloListaVipTest.php`

**Interfaces:**
- Consumes: T1 (coluna). Em Meus cursos o card le `curso.lista_vip`, que a T6 poe nos arrays.
- Produces: `'lista_vip' => (bool) $this->acesso_lista_vip` em `TreinamentoResource` e `TreinamentoListResource` (o `PortalTreinamentoListResource` herda); componente `SeloListaVip` sem props.
- `SeloListaVip`: `Badge cor="violet" size="sm"` com `StarIcon` solido (`h-3 w-3`, `aria-hidden`) e "Lista VIP", `title="Só quem está na lista VIP vê este curso"`.
- Usos do selo: `CursoEadCard` ao lado do selo de situacao (`curso.lista_vip`); `TreinamentoCard` na fileira dos badges de tipo/categoria (listagem interna e catalogo do portal); `TreinamentoHeader` ao lado do status; `Portal/Detalhe.vue` ao lado do badge de tipo (os dois num `div` `flex shrink-0 flex-wrap items-center gap-2`).
- `TreinamentoShow.vue:85`: `destinadoAoServidor` = `publico_alvo === 'SERVIDORES' || treinamento.lista_vip` (com a lista ligada quem decide e a lista: se a pessoa ve o curso, pode se inscrever; Notas 4).
- Formulario: sob o select do Publico, `<p v-if="treinamento.lista_vip" class="mt-1 text-xs text-slate-500 dark:text-slate-400">Com a Lista VIP ligada, quem decide é a lista.</p>`; o campo continua editavel.

- [ ] **Step 1: escrever os testes** (`SeloListaVipTest extends ListaVipTestCase`)
  - `test_detalhe_e_listagem_trazem_a_marca`: gestor; `treinamentos.show` do curso com lista -> `treinamento.lista_vip` true; `treinamentos.index` com `search` -> item com `lista_vip` true; curso sem lista -> false.
  - `test_card_do_catalogo_do_portal_traz_a_marca`: cidadao na lista de curso com lista e publico CIDADAOS; `portal.treinamento.catalogo` com `categoria=LIVRE` e `search` -> item com `lista_vip` true.
  - `test_formulario_de_edicao_recebe_a_marca`: gestor com `treinamento.cursos.configurar` a mais; `treinamentos.edit` -> `treinamento.lista_vip` true.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/SeloListaVipTest.php"`
Expected: FAILURES (`Property [treinamento.lista_vip] does not exist`).

- [ ] **Step 3: implementar** os resources, o componente e os usos.

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (3 tests, ...)`; regressao -> linha de base; `php -l` nos 2 resources; `CHECA_SFC` nos 7 `.vue` -> 7 linhas `ok`.

- [ ] **Step 5: commit**

```bash
git add SDC/resources/js/Components/Molecules/Treinamento/SeloListaVip.vue SDC/app/Modules/Treinamento/Resources/TreinamentoResource.php SDC/app/Modules/Treinamento/Resources/TreinamentoListResource.php SDC/resources/js/Components/Molecules/Treinamento/CursoEadCard.vue SDC/resources/js/Components/Molecules/Treinamento/TreinamentoCard.vue SDC/resources/js/Components/Treinamento/TreinamentoHeader.vue SDC/resources/js/Pages/Treinamento/Portal/Detalhe.vue SDC/resources/js/Pages/Treinamento/TreinamentoShow.vue SDC/resources/js/Templates/Treinamento/TreinamentoEditTemplate.vue
git commit -m "✨ feat(treinamento): selo Lista VIP nos cards e detalhes e ajuda no campo Publico"
```

### Task 14: Fechamento

**Files:**
- Modify (so se ficar sem uso): `SDC/app/Modules/Treinamento/Enums/PublicoAlvo.php` (`aceita()`)

**Interfaces:**
- Consumes: todas as tarefas.
- Produces: branch pronta para o build da imagem.

- [ ] **Step 1: codigo morto**

Run: `grep -rn "aceita(" SDC/app SDC/routes`
Expected: se so sobrar a definicao em `PublicoAlvo.php`, remover `aceita()` e commitar (`git add SDC/app/Modules/Treinamento/Enums/PublicoAlvo.php` + `git commit -m "🔥 remove(treinamento): PublicoAlvo::aceita sem uso depois da regra de visibilidade"`). Se ainda houver uso, nada a fazer.

- [ ] **Step 2: suite inteira**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento"`
Expected: `Errors: 4` (so `CapacitacoesDemoSeederTest`), nenhuma `Failure`; `Tests` = 55 + os da pasta `ListaVip`.

- [ ] **Step 3: front inteiro**

Run: `CHECA_SFC` em todos os `.vue` alterados ou criados (`git diff --name-only dev -- '*.vue'` mais os novos).
Expected: uma linha `ok` por arquivo.

- [ ] **Step 4: regras no diff**

Run: `git diff dev -- SDC/app SDC/resources SDC/routes SDC/database | grep -nE "window\.confirm|[^.a-zA-Z]confirm\(|:global\(html\.dark\)|prefers-color-scheme"` e `git diff dev -- SDC | grep -nP "^\+.*[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]"`
Expected: nenhuma linha. E `git log --format=%B dev..HEAD | grep -c "Co-Authored-By"` -> `0`.

- [ ] **Step 5: so testes fora do git**

Run: `git status --porcelain`
Expected: so `?? SDC/tests/Feature/Treinamento/ListaVip/`.

- [ ] **Step 6: guardar os testes no scratchpad**

```bash
mkdir -p C:/Users/X24679~1/AppData/Local/Temp/claude/df7e1173d95a0ecb/604c2982-fa5b-4490-a6e9-9f41064fffba/scratchpad/testes-lista-vip/ListaVip
mv SDC/tests/Feature/Treinamento/ListaVip/* C:/Users/X24679~1/AppData/Local/Temp/claude/df7e1173d95a0ecb/604c2982-fa5b-4490-a6e9-9f41064fffba/scratchpad/testes-lista-vip/ListaVip/
rmdir SDC/tests/Feature/Treinamento/ListaVip
```

Expected: `git status --porcelain` vazio.

---

## Implantacao no homolog (checklist do usuario, nao e tarefa de subagente)

- [ ] Conferir a imagem em execucao nos apps do homolog (`docker ps --format "{{.Names}} {{.Image}}"`). O homolog roda uma imagem so para todas as sessoes: se houver trabalho de outra sessao no ar (ex.: `alertas-*`), montar a imagem combinada (merge desta branch sobre o que esta no ar) em vez de sobrescrever.
- [ ] Build da imagem com esta branch, sem subir nada ainda.
- [ ] Achar o lider do Patroni: `docker exec newsdc_homolog_db_replica_1 psql -U sdc -d postgres -tAc "select pg_is_in_recovery()"` = `f` (senao testar `newsdc_homolog_db` e `newsdc_homolog_db_replica_2`).
- [ ] **Pedir a confirmacao do usuario antes de tocar no banco do homolog.**
- [ ] No `sdc_treinamento` do lider: `DELETE FROM migrations WHERE migration = '2026_11_05_210000_create_treinamento_schemas_tables';` e rodar `php artisan migrate --database=pgsql_treinamento --path=database/migrations/treinamento --force` num container avulso da imagem NOVA (a MIG nova so existe nela), com o `.env` do homolog. Isso vem ANTES de subir o codigo: o codigo novo le `acesso_lista_vip`; o antigo ignora a coluna e a tabela novas.
- [ ] Conferir no lider: `acesso_lista_vip` existe com padrao `false`, `treinamento.lista_vip` existe, e `SELECT count(*) FROM treinamento.treinamentos WHERE acesso_lista_vip` = 0.
- [ ] Deploy rolling: uma replica de app por vez atras do Caddy 8090 (`app-homolog-8098`, depois `app-homolog-8099`), mais os servicos que rodam o mesmo codigo (`queue`, `queue_medalhao`, `queue_ranking`, `scheduler`); ao recriar, manter o override de e-mail do homolog. `/health` 200 em cada replica e `php artisan route:list --name=lista-vip` com as 6 rotas.
- [ ] Conferencia manual no navegador, sem POST de teste (o homolog envia e-mail real): gestor ve "Lista VIP" no menu de um curso EAD; a tela abre em 375px e 840px sem rolagem lateral (`document.documentElement.scrollWidth - document.documentElement.clientWidth === 0`), no tema claro e no escuro.
- [ ] Rollback: voltar a imagem anterior. Coluna e tabela novas sao aditivas e podem ficar.

---

## Autorrevisao

1. **Cobertura do spec.**
   - 5.1 dados -> T1.
   - 5.2 regra -> T3; pontos: Meus cursos -> T6; `TreinamentoService`, show, capa SDC, divulgacao -> T4; capa e catalogo do portal -> T5; inscricao (dois controllers, service, `aprovaInscricaoNaHora`) -> T7; helpers de CPF e CPF com digito -> T2 (uso em T10); cidadao excluido nao conta -> T1 (relacao) e T10 (tabela e busca).
   - 5.3 -> T8 (sala, avaliacao, video) e a clausula (b) da T3 em todos os pontos de leitura (testes nas T4 e T5); ajuda no formulario -> T13.
   - 5.4 menu -> T11; tela -> T12 sobre os dados da T10; selo -> T13 com os arrays da T6.
   - 5.5 rotas e permissao -> T10. 5.6 nova versao -> T9.
   - Secao 8 (testes): cada frase tem teste nas T3 a T10.
   - Anti-objetivos: vazamento -> T3 a T9 e Notas 4; inscrito mantem acesso -> T8; CPF completo nunca sai (tabela e busca mascaram; adicionar usa tipo + id, nao CPF) -> T10.
   - Lacuna conhecida: a Lista VIP so pode ser ligada em EAD (Notas 11), decisao do usuario.
2. **Passos.** Todo passo de teste tem nome e asserts com os valores do spec; todo passo de codigo tem arquivo e assinatura; corpo so onde a assinatura nao decide (DDL, regra, rotas, teste da colagem). Sem "tratar casos de borda" solto.
3. **Tipos e nomes.** Conferidos entre tarefas: `visivelPara`, `VisibilidadeDoCurso::{podeVer, exigir, restringir, gerenciaTudo}`, `PublicoAlvo::de`, `PessoaPorCpf::{somenteDigitos, cpfDe, identidades, mascarar}`, `CpfValido::valido`, `StatusInscricao::valoresAtivos`, `ListaVip::{servidor, cidadao, adicionadoPor, tipoDePessoa, inscritoNoCurso}`, `ListaVipConsulta::{resumo, pagina, buscarPessoas}`, `ListaVipComandos::{definirAcesso, adicionarConta, colarCpfs, remover}`, `TipoPessoaListaVip`, prop de pagina `lista_vip` e prop do menu `listaVip`, rotas `treinamentos.professor.lista-vip[.busca|.pessoas.store|.pessoas.destroy|.colar|.acesso]`.
4. **Review Focus.** Os 5 itens tem teste na tarefa dona (T10, T4/T5/T6, T10, T6/T9, T10). Outras entradas ja cobertas nas proprias tarefas: professor sem `gestor.acessar` na tela (T10), curso nao EAD (T10), corrida na colagem (`insertOrIgnore`, T10), 404 x 403 na sala (T8), publico trocado (T8), curso sem lista inalterado (T5, T7).
5. **Proporcao.** O plano e mais longo que o spec por ter 15 tarefas com arquivos, interfaces e asserts, mas o codigo escrito fica restrito ao DDL, a regra, as rotas e um teste.
