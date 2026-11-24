# Lista VIP das capacitacoes - Plano de implementacao

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** cada turma de capacitacao tem um modo de acesso exclusivo (`ABERTO`, `REDECS` ou `LISTA_VIP`), escolhido no formulario do curso (qualquer tipo); fora da regra o curso some em todos os lugares (404), servidor de verdade e quem tem conta de servidor sem o cargo `citizen`, e quem ja esta inscrito nunca perde o acesso.

**Architecture:** coluna `treinamentos.modo_acesso` + tabelas `treinamento.treinamento_redecs` e `treinamento.lista_vip` na migration principal; uma regra unica `VisibilidadeDoCurso` (escopo SQL para listas e `podeVer()` para um curso, os dois saindo da mesma consulta) aplicada em todos os pontos de leitura e de inscricao; a REDEC da pessoa vem de um resolvedor proprio (`RedecDaPessoa`, sem JOIN entre bancos); a lista e cuidada numa tela fora da area do professor (`treinamentos.gestor.lista-vip.*`), com consulta e comandos separados no padrao de `Services/Gestao`.

**Tech Stack:** Laravel 12 + Octane (PHP 8.4), Postgres (`sdc` e `sdc_treinamento`, sem JOIN entre eles), Inertia 1 + Vue 3 + Tailwind 3 (`darkMode: 'class'`), Spatie Permission, PHPUnit 11 com `DatabaseTransactions`.

**Spec:** `docs/superpowers/specs/2026-11-24-treinamento-lista-vip-design.md` (ler inteiro; a secao final "Ampliação aprovada pelo usuário" PREVALECE sobre as anteriores: modo de acesso no lugar da chave liga/desliga, servidor de verdade, REDEC, modo escolhido no formulario, tela da lista fora da area do professor). As abreviacoes dele valem aqui: **M** = `SDC/app/Modules/Treinamento/`, **MIG** = `SDC/database/migrations/treinamento/2026_11_05_210000_create_treinamento_schemas_tables.php`.

## Global Constraints

- Testes criados neste trabalho NAO entram em commit (regra do usuario). Eles ficam em `SDC/tests/Feature/Treinamento/ListaVip/` sem rastrear; todo `git add` do plano lista caminhos de producao explicitos, nunca `git add -A` nem a pasta de testes. No fim, os testes sao movidos para o scratchpad.
- Migration so na principal (MIG), idempotente (`IF NOT EXISTS`), com os helpers que ela ja usa (`exec`, `indices`, `chaveEstrangeira`). Nada de migration nova.
- Sem JOIN entre `sdc` e `sdc_treinamento`: pessoa, autor, lotacao e municipio saem em consulta separada (relacao Eloquent no banco de cada model).
- Modo de acesso exclusivo, um por vez, `treinamentos.modo_acesso varchar(12) NOT NULL DEFAULT 'ABERTO'`, CHECK (`'ABERTO'`, `'REDECS'`, `'LISTA_VIP'`):
  - `ABERTO`: a regra de publico de hoje;
  - `REDECS`: so as REDECs escolhidas, respeitando o publico do curso;
  - `LISTA_VIP`: so os CPFs da lista; o publico deixa de importar.
- Publico `SERVIDORES` = conta do SDC (`User`) sem o cargo `citizen`; `User` com o cargo `citizen` e tratado como `CIDADAOS` (Meus cursos e inscricao).
- REDEC da pessoa: servidor pela lotacao (`App\Support\Perfil\OrgaoDeLotacao`, municipio do orgao -> `cedec_municipio.redec_id`); cidadao pelo municipio do cadastro. Servidor da CEDEC central (lotacao sem municipio) ve todo curso restrito por REDEC; cidadao sem municipio NAO ve curso restrito por REDEC.
- Fora da regra de visibilidade a resposta e 404 (nao revela o curso), em leitura e em POST de inscricao.
- Sem permissao nova: a tela da lista e cuidada sob `treinamentos.gestor.lista-vip.*` com `treinamento.gestor.acessar`, para curso de qualquer tipo (fora da area do professor, que e so EAD).
- Codigo:
  - sem emoji;
  - comentarios em pt-BR SEM acento; textos de tela em pt-BR COM acento (inclusive mensagens de `DomainException`, de validacao e de flash novas);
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
  - atomicos: um commit por tarefa, EXCETO T10 + T11 + T12 (gestao da lista: rotas, servicos, entradas e tela), que formam uma unidade so e vao num commit unico depois das tres revisoes.
- O homolog envia e-mail REAL: nenhum teste ou chamada contra `localhost:8090/8098/8099`.

## Review Focus

1. Conta de servidor com o cargo `citizen`: conta como cidadao (nao ve curso de publico Servidores em Meus cursos nem se inscreve nele; ve e se inscreve em curso de Cidadaos) e NUNCA conta como CEDEC central, mesmo sem lotacao. Testes nas Tarefas 3, 6 e 7.
2. Bordas da REDEC: cidadao sem municipio (conta antiga), servidor sem lotacao (central), servidor lotado em municipio sem REDEC cadastrada, servidor de outra REDEC; nenhum deles ve curso restrito por REDEC que nao e seu, e o central ve todos. Testes nas Tarefas 2A, 3, 4, 5 e 6.
3. CPF colado de planilha (tela e formulario) com mascara, espacos, tab, repetido na mesma colagem ou com 10 digitos (zero a esquerda perdido pelo Excel): cada CPF valido distinto conta uma vez e os invalidos voltam listados como foram colados; no formulario um invalido barra o salvamento; nada some calado. Testes nas Tarefas 10 (`test_colar_cpfs_de_planilha`) e 13B.
4. Contagens que entregam o curso escondido e nova versao: pastas do catalogo do portal, estatisticas da listagem interna e pastas de Meus cursos nao contam curso restrito que a pessoa nao ve; nova versao leva modo, REDECs e lista, e quem se formou na versao anterior mas nao entra na regra da nova nao ve o card "Versão N disponível" nem recebe o e-mail. Testes nas Tarefas 4, 5, 6 e 9.
5. Busca com `%`, `_` ou CPF parcial mascarado (`123.456`): `%` e `_` valem como letra comum e CPF parcial vira prefixo; nada de "trazer todo mundo" nem 500. Teste na Tarefa 10 (`test_busca_por_nome_e_por_cpf`).

---

## Ambiente e atalhos dos passos

- Worktree `C:\Users\x24679188\Documents\Github\NewSDC\.worktrees\lista-vip`, branch `feat/treinamento-lista-vip` (criada do `dev`, com merge do `dev` em 6480dbda). App em `SDC/`. Git roda na raiz da worktree, com caminhos `SDC/...`.
- `RODAR "<cmd>"` = `bash C:/Users/X24679~1/AppData/Local/Temp/claude/df7e1173d95a0ecb/604c2982-fa5b-4490-a6e9-9f41064fffba/scratchpad/testes-lista-vip/rodar.sh "<cmd>"`. Container com a worktree em `/s` (caminhos relativos a `SDC/`) e os bancos descartaveis ja migrados `sdc_lista_vip` e `sdc_lista_vip_t`. Neles `municipios` e `cedec_municipio` estao VAZIAS (so `dec_redecs` tem as 19 REDECs): todo teste de REDEC cria as proprias linhas dentro da transacao (helpers da base).
- Teste de uma tarefa: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/<Arquivo>.php"`; passou = `OK (N tests, ...)`.
- Regressao (so os testes que ja existiam): `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento --exclude-filter ListaVip"`; passou = `Tests: 55, Assertions: 345, Errors: 4.`, as 4 de `CapacitacoesDemoSeederTest` (o seeder usa `turma_id`, que nao existe). Nenhuma tarefa aumenta essa contagem.
- **Reaplicar a MIG no banco descartavel: so o orquestrador, nunca uma tarefa (unica excecao: a T1 na onda 1)** (o DDL pega lock exclusivo e derruba, por deadlock, os testes de outra tarefa que rodam ao mesmo tempo; ver tabela de ondas): `docker exec newsdc_dev_db psql -U sdc -d sdc_lista_vip_t -c "DELETE FROM migrations WHERE migration = '2026_11_05_210000_create_treinamento_schemas_tables'"` e depois `RODAR "php artisan migrate --database=pgsql_treinamento --path=database/migrations/treinamento --force"`. O `down()` ja derruba o schema inteiro (nada a mudar nele). Erro de lock ou `deadlock detected` num teste e reexecucao, nao falha da tarefa.
- PHP: `RODAR "php -l <arquivo>"` -> `No syntax errors detected`. Cada subagente roda `php -l` no proprio teste logo depois de escreve-lo (erro de sintaxe num teste derruba a regressao de todo mundo); regressao abortada por arquivo de outra tarefa e reexecutada, nunca corrigida pelo subagente.
- Front (sem `node_modules` na worktree): `CHECA_SFC <arquivo.vue>` = `node C:/Users/X24679~1/AppData/Local/Temp/claude/df7e1173d95a0ecb/604c2982-fa5b-4490-a6e9-9f41064fffba/scratchpad/checa-sfc.cjs C:/Users/x24679188/Documents/Github/NewSDC/.worktrees/capacitacoes-indicadores/SDC/node_modules/@vue/compiler-sfc <arquivo.vue>`; passou = `ok <nome>.vue`. O build completo do Vite acontece no build da imagem do homolog (usuario).
- Pagina Inertia nova em teste: `withoutVite()` (o manifest de `public/build` e antigo; a base da Tarefa 0 ja chama no `setUp()`) e `component('Treinamento/Gestao/ListaVip', false)` (o `false` pula a checagem do `.vue`, que nasce na Tarefa 12).
- Fixtures: titulos `TST-VIP ...`, e-mails `tst-vip-<aleatorio>@example.test`, CPFs validos aleatorios (a base gera). Para achar o proprio curso em listas paginadas, filtrar por `search` com o titulo do curso.
- A base de testes (`ListaVipTestCase`) e SOMENTE LEITURA a partir da onda 1: helper novo e privado no arquivo de teste da propria tarefa.

## Notas da conferencia do codigo

Resolvidas neste plano:

1. **Laravel 12**, nao 11 (corrigido no spec). PHPUnit 11.4.
2. **Ordem da regra e quem gerencia.** A letra do spec poe "quem gerencia ve tudo" antes de "curso aberto: regra de hoje" e faria o gestor ver, em "Disponíveis" de Meus cursos e na inscricao, cursos ABERTOS de outro publico (hoje nao ve). Ruling A1 (aceito): quem gerencia so LEVANTA as restricoes (`REDECS` e `LISTA_VIP`); curso `ABERTO` segue a regra de hoje nas telas de aluno; listagem interna e gestao seguem mostrando tudo ao gestor. Formalizacao na Tarefa 3.
3. **Busca de servidores.** `ProfessorCandidatosController` chama `ProfessorService::candidatos()` (`ProfessorService.php:135-146`), que filtra por permissao de professor: nao da para chamar. A busca nova usa `App\Modules\Shared\Support\PadraoBusca::contem()` (ja escapa `\ % _`, usado no Inventario), sem o filtro de permissao e sem copiar o bloco de escape.
4. **Pontos de leitura que a lista do revisor nao tinha**, cobertos aqui por serem aplicacao direta do anti-objetivo "vazar em qualquer tela":
   - card "Versão N disponível" de Meus cursos (`M/Support/NovasVersoesDoAluno.php:64-74` busca a vigente sem filtro): Tarefa 6;
   - e-mail de versao nova (`M/Services/Versoes/AvisoDeNovaVersao.php:34-44`): Tarefa 9;
   - `SDC/resources/js/Pages/Treinamento/TreinamentoShow.vue:96` (`destinadoAoServidor`) esconderia o "Inscrever-se" de quem a regra deixa ver (curso `LISTA_VIP` de outro publico; conta de servidor com cargo `citizen`): Tarefa 4;
   - trilha (breadcrumb) da tela nova em `SDC/resources/js/Composables/ui/trilhas/treinamento.js`: Tarefa 12;
   - `POST treinamentos.aluno.atualizar` (`M/Controllers/Aluno/AtualizarVersaoController.php`) chega a `inscreverParaAtualizacao` sem passar pelo `exigir()`: Tarefa 7 (ruling A12).
5. **404 x 403 na sala.** Tirar o `publico_alvo` de `InscricaoDoAluno` (:27, :51) sem cuidado trocaria o 404 de quem nem ve o curso por 403 (revelaria o curso). O plano: com inscricao APROVADA nao confere publico nem modo; sem ela, 404 para quem nao ve e o 403 de hoje para quem ve. Tarefa 8.
6. **Menu do curso so existe no EAD.** `MenuCurso.vue` e usado por 5 paginas do professor (Alunos, Conteúdo, Correções, Gestão, Provas) e cada controller manda o que o menu mostra (`pendentes`); a area do professor e EAD-only (`M/Http/Middleware/LecionaCurso.php:31-32`). Por isso a tela da lista mora em `treinamentos.gestor.lista-vip.*` (`SDC/routes/modules/treinamento-gestor.php`, prefixo `treinamentos-gestor`, ja com `can:treinamento.gestor.acessar`) e tem duas entradas: item no `MenuCurso` (EAD) e botao em `Pages/Treinamento/Gestao/Show.vue` (presencial, semipresencial, online e eventos). Tarefa 11.
7. **FK com CASCADE.** `chaveEstrangeira()` da MIG (:1043-1053) so cria `ON DELETE SET NULL`; as FKs de `lista_vip` e `treinamento_redecs` vao dentro do `CREATE TABLE`, como nas demais tabelas da MIG.
8. **Mascara de CPF repetida.** Ja resolvida na Tarefa 2 (`PessoaPorCpf::mascarar()`, feita e commitada em b4709e98). Regra de CPF com digito verificador: `SDC/app/Rules/CpfValido.php`.
9. **Sem DTO novo.** `tests/Unit/Dto/ArquiteturaDaCamadaDtoTest.php` cataloga toda classe em pasta `DTOs/`; o plano serializa com Resource sobre o model e arrays tipados no service.
10. **Testes da pasta Ead** nao existem nesta worktree (so em `.worktrees/treinamento-ead` e `.worktrees/treinamento-versao`, fora do git). A base estende `TreinamentoGestorTestCase` e copia os helpers de `.worktrees/treinamento-versao/SDC/tests/Feature/Treinamento/Ead/EadTestCase.php` e do `RegrasF1TestCase.php` do scratchpad.
11. **REDEC sem cache e sem JOIN entre bancos.** `IndicadoresService::catalogoMunicipios()` (municipio -> `redec_id`) e cacheado: num teste que insere municipio depois da primeira leitura o catalogo fica velho. O resolvedor (Tarefa 2A) repete so o par de joins do catalogo (`municipios.codigo_ibge = cedec_municipio.Codmundv`, `uf = 'MG'`) numa consulta de uma linha no banco `sdc`; o `municipio_id` do cidadao e lido antes, no banco do treinamento.
12. **Nova tela de detalhes do curso.** O merge do `dev` trouxe `CursoHero.vue`, `CursoSelos.vue` e `CursoResumoTurma.vue` em `TreinamentoShow.vue`; `TreinamentoHeader.vue` ficou sem uso (nao entra no plano). O selo de acesso vai no `CursoHero`.

Para o usuario decidir (o plano segue o spec ao pe da letra):

13. **Gestor e inscricao.** Com a regra unica (o `InscricaoService` "repete a regra", spec 5.2), gestor/admin fora da lista ve curso `LISTA_VIP` em "Disponíveis" e consegue se inscrever, aprovado na hora. E coerente (ele pode se por na lista), mas se a intencao for "gestor so gerencia", basta trocar a regra no ponto de inscricao por "estar na lista". O teste `test_gestor_fora_da_lista_se_inscreve` (Tarefa 7) deixa isso visivel.
14. **Pagination com rotulo.** `Pagination.vue` ainda mostra "Anterior"/"Próxima" a partir de `md`, e a skill frontend (regra 10) diz so setas. O plano so consome o componente; corrigi-lo e outra mudanca (20 consumidores).
15. **Skill x regra do usuario.** A skill frontend ainda manda `:global(html.dark)`; o plano segue a regra do usuario (`html.dark .x`).

## Execucao em ondas

| Onda | Tarefas (juntas) | Depende de |
|---|---|---|
| 0 | T0 base de testes (feita) + ajuste da base ao modo de acesso (orquestrador, fora do git) | - |
| 1 | T1 dados (nomes fixos, em execucao: `ModoAcesso`, `redecsDeAcesso()`, `criarAcessoDoCurso()`; a T1 reaplica a MIG sozinha porque so a T2A roda junto e ela so toca o banco `sdc`), T2A resolvedor de REDEC (T2 CPF compartilhado ja feita, b4709e98) | T0 ajustada |
| 1b | **orquestrador reaplica a MIG antes da onda 2** (so se a T1 mudar de novo; a T1 ja a reaplicou) e roda `SchemaListaVipTest`, `RedecDaPessoaTest` e a regressao, com nenhuma tarefa rodando teste | T1, T2A |
| 2 | T3 regra de visibilidade, T10 gestao da lista (backend), T13 selo e props de acesso | T1; T3 e T10 tambem T2; T3 tambem T2A |
| 3 | T4 internos, T5 portal, T6 Meus cursos, T7 inscricao, T8 acesso do inscrito, T9 nova versao, T11 + T12 (entradas e tela, **um subagente so, T11 antes**), T13B formulario | T3 (T4 a T9); T10 (T11, T12, T13B); T13 (T13B) |
| 4 | T14 fechamento | todas |

- Arquivo de producao nunca se repete dentro da mesma onda (conferido arquivo por arquivo). `Models/Treinamento.php` passa por T1 (onda 1), T3 (onda 2) e T7 (onda 3); `Models/ListaVip.php` por T1 e T10; `Enums/PublicoAlvo.php` por T3 e T14; `TreinamentoShow.vue` so pela T4. Cada tarefa tem o proprio arquivo de teste.
- Onda 3 tem 8 unidades: se faltar folego, rode T4 a T7 e depois T8, T9, T11 + T12 e T13B (nao ha dependencia entre os dois lotes).
- Regras para o subagente: mexe so nos arquivos do bloco **Files** da sua tarefa (se precisar de outro, para e descreve a mudanca); roda so o proprio arquivo de teste e a regressao com `--exclude-filter ListaVip` (o teste em andamento de outra tarefa nao entra); NAO roda git; NAO reaplica a MIG.
- Commit: o passo de commit de cada tarefa e do orquestrador, um por vez, depois da revisao da tarefa (a worktree tem um indice git so; dois commits ao mesmo tempo dao `index.lock`). A T10 NAO e commitada ao fim da onda 2: espera a T11 e a T12 e sai num commit so com elas (a rota da T10 renderiza a pagina que so nasce na T12).

---

### Task 0: Base de testes e linha de base

Feita (base fora do git; documentos commitados em 6277e20f e fbe2c19c). Esta secao registra o ajuste que a ampliacao pede, feito pelo orquestrador antes da onda 1.

**Files:**
- Create: `SDC/tests/Feature/Treinamento/ListaVip/ListaVipTestCase.php` (fora do commit)

**Interfaces:**
- Consumes: `Tests\Feature\Treinamento\TreinamentoGestorTestCase` (transacao nas duas conexoes, CSRF desligado, `usuarioComPermissoes()`, `logarComo()`, `criarCursoEad()`, `designarProfessor()`).
- Produces: `abstract class Tests\Feature\Treinamento\ListaVip\ListaVipTestCase extends TreinamentoGestorTestCase`, com `setUp()` chamando `withoutVite()` e os helpers:
  - `cpfValido(): string` - 9 digitos aleatorios (nunca todos iguais) + os 2 verificadores pela conta de `App\Rules\CpfValido`.
  - `servidor(array $permissoes = ['treinamento.cursos.view'], ?string $cpf = null): User` - CPF valido, `name` `TST-VIP <aleatorio>`, e-mail aleatorio, permissoes dadas.
  - `gestor(): User` - `treinamento.cursos.view`, `treinamento.cursos.edit`, `treinamento.gestor.acessar`.
  - `professorDe(Treinamento $curso): User` - `treinamento.professor.acessar` + `treinamento.cursos.view`, designado no curso.
  - `cidadao(?string $cpf = null, ?int $municipioId = null): Cidadao` - CPF valido, `aceite_lgpd_em`, ativo, e-mail verificado (`marcarEmailVerificado()`), `municipio_id` dado (nulo = conta antiga sem municipio).
  - `cursoEad(array $overrides = []): Treinamento` - EAD, `EM_ANDAMENTO`, `com_tutoria` false (categoria LIVRE), publico `SERVIDORES`, titulo `TST-VIP <aleatorio>`, `publicarNoPortal()`, devolvido com `fresh()`.
  - `naLista(Treinamento $curso, Model|string $pessoa, ?User $autor = null): ListaVip` - CPF da string ou de `$pessoa->cpf`, `adicionado_por` = id do autor (ou null).
  - `inscrever(Treinamento $curso, Model $pessoa, StatusInscricao $status = StatusInscricao::APROVADA): Inscricao` - como `inscrever()` de `C:/Users/X24679~1/AppData/Local/Temp/claude/df7e1173d95a0ecb/604c2982-fa5b-4490-a6e9-9f41064fffba/scratchpad/testes-novos/RegrasF1TestCase.php`, com o status dado (`data_aprovacao` so quando APROVADA).
  - `comCapa(Treinamento $curso): Treinamento` - `Storage::fake(ArquivoCursoService::DISK)`, grava `capas/tst-vip.jpg`, `forceFill(['capa_path' => ...])->save()`.

- [ ] **Step 1: linha de base (feita)**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento"`
Expected: `Tests: 55, Assertions: 345, Errors: 4.` (todas em `CapacitacoesDemoSeederTest`, coluna `turma_id`).

- [ ] **Step 2: ajuste da base (orquestrador, antes da onda 1)**

`ligarLista(Treinamento, bool)` deixa de gravar a chave `acesso_lista_vip` e vira atalho de `definirModo(LISTA_VIP ou ABERTO)` (so para os testes da T1). Entram, todos em `ListaVipTestCase` e todos dependendo de colunas e tabelas que nascem na T1 (o PHP so as carrega quando o helper roda):
  - `definirModo(Treinamento $curso, ModoAcesso $modo, array $redecs = []): Treinamento` - `forceFill(['modo_acesso' => $modo->value])->save()`, troca as linhas de `treinamento.treinamento_redecs` do curso pelas REDECs dadas, `fresh()`.
  - `municipioDaRedec(int $redecId): int` - dentro da transacao do teste, insere uma linha em `municipios` (`uf` `MG`, `codigo_ibge` de 7 digitos aleatorio, `nome` `TST-VIP <aleatorio>`) e uma em `cedec_municipio` (`redec_id`, `Codmundv` igual ao `codigo_ibge`); devolve `municipios.id`. Nao depende de dado semeado (as tabelas estao vazias); a REDEC em si (`dec_redecs`, ids 1 a 19) ja existe.
  - `servidorNaRedec(int $redecId, array $permissoes = ['treinamento.cursos.view']): User` - `servidor()` lotado num orgao (`App\Modules\Compdec\Models\Orgao`) do `municipioDaRedec()`, com `orgao_principal_id` apontando para ele.
  - `servidorCentral(array $permissoes = ['treinamento.cursos.view']): User` - `servidor()` sem nenhum orgao (lotacao estadual).
  - `servidorComCargoCidadao(?string $cpf = null): User` - `servidor()` com o cargo `citizen` (`Role::findOrCreate('citizen')`), sem lotacao.

- [ ] **Step 3: conferir**

Run: `RODAR "php -l tests/Feature/Treinamento/ListaVip/ListaVipTestCase.php"`
Expected: `No syntax errors detected`

### Task 1: Dados do modo de acesso (EM IMPLEMENTACAO COM OS NOMES ABAIXO; tratar como feita)

Brief da execucao: `.superpowers/sdd/2026-11-24-treinamento-lista-vip/task-1-ampliacao.md`. Os nomes sao FIXOS e as demais tarefas os consomem.

**Files:**
- Modify: MIG (`up()` :61-86 chama `criarAcessoDoCurso()` por ultimo; metodo novo logo depois de `criarAvaliacaoDoCurso()` :1007-1040; docblock do topo :31-48 cita `modo_acesso`, `treinamento_redecs` e `lista_vip` (`adicionado_por` e `redec_id` sem FK))
- Create: `M/Enums/ModoAcesso.php`, `M/Models/ListaVip.php`, `M/Models/TreinamentoRedec.php`
- Modify: `M/Models/Treinamento.php` (casts :68-89, relacoes :115-133), `M/Enums/StatusInscricao.php`
- Test: `SDC/tests/Feature/Treinamento/ListaVip/SchemaListaVipTest.php`

**Interfaces:**
- Consumes: Tarefa 0 (base ajustada; `ligarLista()` ficou como atalho de `definirModo`).
- Produces:
  - `enum ModoAcesso: string` (`ABERTO`, `REDECS`, `LISTA_VIP`), `getLabel()` ("Aberto ao público do curso", "Só algumas REDECs", "Privativo (lista VIP)"), `toSelectArray()` no padrao dos enums do modulo.
  - `Treinamento`: cast `'modo_acesso' => ModoAcesso::class`, FORA do `$fillable` (so `forceFill`: `AcessoDoCursoService`, nova versao e helpers de teste); `listaVip(): HasMany` (`ListaVip`); `redecsDeAcesso(): HasMany` (`TreinamentoRedec`; os ids saem de `->pluck('redec_id')`).
  - `TreinamentoRedec` (`UsaConexaoDeTreinamento`, `$table = 'treinamento.treinamento_redecs'`, `$incrementing = false`, `$timestamps = false`, `$fillable = ['treinamento_id', 'redec_id']`, cast `redec_id` int, `treinamento(): BelongsTo`; gravar em lote por `insert`/`insertUsing`).
  - `ListaVip` (`UsaConexaoDeTreinamento`, `$table = 'treinamento.lista_vip'`, `$fillable = ['treinamento_id', 'cpf', 'adicionado_por']`): `treinamento(): BelongsTo`, `adicionadoPor(): BelongsTo` (`User`, `adicionado_por`), `servidor(): HasOne` (`User`, `'cpf'`, `'cpf'`), `cidadao(): HasOne` (`Cidadao`, `'cpf'`, `'cpf'`; o soft delete ja tira o excluido). Eager load de `User` vai ao banco `sdc`: sem JOIN.
  - `StatusInscricao::valoresAtivos(): array` = `['PENDENTE', 'APROVADA']` (a "inscricao ativa" do spec 5.2 b).
  - Base de testes: `definirModo(Treinamento $curso, ModoAcesso $modo, array $redecs = []): Treinamento`.

```sql
ALTER TABLE treinamento.treinamentos ADD COLUMN IF NOT EXISTS modo_acesso varchar(12) NOT NULL DEFAULT 'ABERTO';
ALTER TABLE treinamento.treinamentos DROP CONSTRAINT IF EXISTS treinamentos_modo_acesso_check;
ALTER TABLE treinamento.treinamentos ADD CONSTRAINT treinamentos_modo_acesso_check
    CHECK (modo_acesso IN ('ABERTO', 'REDECS', 'LISTA_VIP'));

CREATE TABLE IF NOT EXISTS treinamento.treinamento_redecs (
    treinamento_id bigint NOT NULL,
    redec_id integer NOT NULL,
    CONSTRAINT treinamento_redecs_pkey PRIMARY KEY (treinamento_id, redec_id),
    CONSTRAINT treinamento_redecs_treinamento_id_foreign
        FOREIGN KEY (treinamento_id) REFERENCES treinamento.treinamentos (id) ON DELETE CASCADE
);
-- indices(): 'treinamento_redecs_redec_id_index' => 'redec_id'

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

- [ ] **Step 1: escrever os testes** (`SchemaListaVipTest extends ListaVipTestCase`). Violacao de chave sempre POR ULTIMO no teste (no Postgres a transacao fica abortada, SQLSTATE 25P02).
  - `test_modo_nasce_aberto`: `assertSame(ModoAcesso::ABERTO, $this->cursoEad()->modo_acesso)`.
  - `test_modo_fora_da_lista_recusado`: update direto (`DB::connection(ConexaoTreinamento::nome())`) com `modo_acesso = 'OUTRO'` lanca `QueryException`.
  - `test_redecs_do_curso`: `definirModo($curso, ModoAcesso::REDECS, [5, 3])` -> `redecsDeAcesso()->pluck('redec_id')->sort()->values()->all() === [3, 5]`; apagar o curso (delete direto na tabela `treinamento.treinamentos`) leva as linhas de `treinamento_redecs` e de `lista_vip` junto (contagem direta); por ultimo, repetir a mesma REDEC lanca `UniqueConstraintViolationException`.
  - `test_mesmo_cpf_uma_vez_por_curso`: o mesmo CPF em OUTRO curso entra primeiro; depois o segundo `naLista($curso, $cpf)` no mesmo curso lanca `UniqueConstraintViolationException`.
  - `test_cpf_so_com_digitos`: `ListaVip::create(['treinamento_id' => $curso->id, 'cpf' => '529.982.247-25'])` lanca `QueryException`.
  - `test_pessoa_e_autor_saem_pelo_cpf`: na lista (`naLista(..., $gestor)`): servidor, cidadao, cidadao excluido (`delete()`) e CPF sem conta; `ListaVip::with(['servidor', 'cidadao', 'adicionadoPor'])->where('treinamento_id', $curso->id)->get()->keyBy('cpf')`: ids certos em `servidor` e `cidadao`, `null` nas duas relacoes do excluido e do sem conta, `adicionadoPor->id` do gestor.
  - `test_curso_conhece_a_lista`: dois `naLista()` -> `$curso->listaVip()->count() === 2`.
  - `test_inscricao_ativa_e_pendente_ou_aprovada`: `assertSame(['PENDENTE', 'APROVADA'], StatusInscricao::valoresAtivos())`.

- [ ] **Step 2: ver falhar** (`RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/SchemaListaVipTest.php"` -> ERRORS `Class "App\Modules\Treinamento\Enums\ModoAcesso" not found`).

- [ ] **Step 3: implementar** DDL, enum, models, cast, relacoes e enum de status; `php -l`.

- [ ] **Step 4: reaplicar a MIG duas vezes** (excecao: so na onda 1 a T1 pode, porque so ela e a T2A mexem em banco e a T2A so toca o banco `sdc`; comandos de "Ambiente"; a segunda prova a idempotencia) e conferir `SELECT count(*) FROM information_schema.tables WHERE table_schema = 'treinamento' AND table_name IN ('lista_vip', 'treinamento_redecs')` -> `2`.

- [ ] **Step 5: ver passar** -> `OK (8 tests, ...)`; regressao -> linha de base.

- [ ] **Step 6: commit (orquestrador)**

```bash
git add SDC/database/migrations/treinamento/2026_11_05_210000_create_treinamento_schemas_tables.php SDC/app/Modules/Treinamento/Enums/ModoAcesso.php SDC/app/Modules/Treinamento/Models/ListaVip.php SDC/app/Modules/Treinamento/Models/TreinamentoRedec.php SDC/app/Modules/Treinamento/Models/Treinamento.php SDC/app/Modules/Treinamento/Enums/StatusInscricao.php
git commit -m "🗃️ db(treinamento): modo de acesso do curso, lista VIP e REDECs da turma"
```

### Task 2: CPF compartilhado (FEITA, commit b4709e98; nao mudar)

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


### Task 2A: Resolvedor da REDEC da pessoa

**Files:**
- Create: `SDC/app/Modules/Treinamento/Support/RedecDaPessoa.php`
- Test: `SDC/tests/Feature/Treinamento/ListaVip/RedecDaPessoaTest.php`

**Interfaces:**
- Consumes: Tarefa 0 (helpers `municipioDaRedec`, `servidorNaRedec`, `servidorCentral`, `cidadao($cpf, $municipioId)`), `App\Support\Perfil\OrgaoDeLotacao::municipioId(User): ?int`.
- Produces (`final class RedecDaPessoa`, estaticos, sem estado, seguro sob Octane; nao depende da T1):
  - `redecId(Model $pessoa): ?int` - `User`: municipio da lotacao por `OrgaoDeLotacao::municipioId()`; `Cidadao`: `municipio_id` do cadastro; depois uma consulta de uma linha no banco `sdc` (`municipios` x `cedec_municipio` por `codigo_ibge = Codmundv`, `uf = 'MG'`, Notas 11) -> `redec_id`. Nulo quando nao ha municipio ou o municipio nao tem REDEC.
  - `ehCedecCentral(User $servidor): bool` - true quando a lotacao nao resolve municipio (orgao estadual ou nenhum orgao; "Null nao e erro" no docblock de `OrgaoDeLotacao`). Quem chama garante que e servidor de verdade (a Tarefa 3 so pergunta quando `PublicoAlvo::de($pessoa) === SERVIDORES`); `Cidadao` nunca e central.

- [ ] **Step 1: escrever os testes** (`RedecDaPessoaTest extends ListaVipTestCase`)
  - `test_servidor_pela_lotacao`: `servidorNaRedec(3)` -> `redecId() === 3` e `ehCedecCentral() === false`.
  - `test_servidor_com_orgao_unico_vinculado_sem_principal`: o fallback de `OrgaoDeLotacao` (orgao so no pivot `compdec_orgao_user`, unico) tambem resolve a REDEC.
  - `test_servidor_sem_lotacao_e_central`: `servidorCentral()` -> `redecId() === null` e `ehCedecCentral() === true`.
  - `test_municipio_sem_redec_nao_e_central_e_nao_tem_redec`: servidor lotado em municipio sem linha em `cedec_municipio` -> `redecId() === null` e `ehCedecCentral() === false` (Review Focus 2).
  - `test_cidadao_pelo_municipio_do_cadastro`: `cidadao(null, municipioDaRedec(7))` -> `redecId() === 7`.
  - `test_cidadao_sem_municipio_nao_tem_redec`: conta antiga (`municipio_id` nulo) -> `redecId() === null` (Review Focus 2).

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/RedecDaPessoaTest.php"`
Expected: ERRORS com `Class "App\Modules\Treinamento\Support\RedecDaPessoa" not found`.

- [ ] **Step 3: implementar** `RedecDaPessoa`; `php -l`.

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (6 tests, ...)`. Nao ha mais nada a rodar (a regressao fica para o orquestrador na onda 1b).

- [ ] **Step 5: commit (orquestrador)**

```bash
git add SDC/app/Modules/Treinamento/Support/RedecDaPessoa.php
git commit -m "✨ feat(treinamento): resolvedor da REDEC da pessoa (servidor pela lotacao, cidadao pelo municipio)"
```

### Task 3: Regra unica de visibilidade

**Files:**
- Create: `SDC/app/Modules/Treinamento/Support/VisibilidadeDoCurso.php`
- Modify: `SDC/app/Modules/Treinamento/Models/Treinamento.php` (escopo novo junto de `scopeParaPublico()` :401-404), `SDC/app/Modules/Treinamento/Enums/PublicoAlvo.php` (`de()`; `aceita()` :24-30 passa a delegar a ele)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/VisibilidadeDoCursoTest.php`

**Interfaces:**
- Consumes: T1 (`ModoAcesso`, `Treinamento::redecsDeAcesso()`, `lista_vip`, `StatusInscricao::valoresAtivos()`), T2 (`PessoaPorCpf::cpfDe()`), T2A (`RedecDaPessoa::{redecId, ehCedecCentral}`), `ProfessorService::PERMISSAO_ADMIN`.
- Produces (`final class VisibilidadeDoCurso`, estaticos, sem estado, seguro sob Octane):
  - `gerenciaTudo(?Model $pessoa): bool` - `User` com `treinamento.gestor.acessar` ou `treinamento.cursos.edit`.
  - `restringir(Builder $query, ?Model $pessoa, ?PublicoAlvo $publico = null): Builder`
  - `podeVer(Treinamento $curso, ?Model $pessoa, ?PublicoAlvo $publico = null): bool`
  - `exigir(Treinamento $curso, ?Model $pessoa, ?PublicoAlvo $publico = null): void` - `abort(404)` quando `podeVer()` e false.
  - `Treinamento::scopeVisivelPara($query, ?Model $pessoa, ?PublicoAlvo $publico = null)` -> delega a `restringir()` (como `scopeDaCategoriaOferta()` :407-410).
  - `PublicoAlvo::de(Model $pessoa): self` - `User` sem o cargo `citizen` -> `SERVIDORES`; `User` com o cargo `citizen` (`hasRole('citizen')`) e `Cidadao` -> `CIDADAOS`.
  - `$publico` e a regra de hoje do ponto: `null` onde hoje nao ha filtro de publico; `PublicoAlvo::de($usuario)` em Meus cursos; `CIDADAOS` no portal; `PublicoAlvo::de($inscrito)` na inscricao e na sala.

A regra (qualquer clausula basta; Notas 2, ruling A1: (a) so levanta as restricoes e nunca alcanca curso `ABERTO`):

```
(b) pessoa com inscricao em valoresAtivos(), deleted_at nulo, neste curso (inscrito_type = getMorphClass(), inscrito_id = getKey())   -- qualquer modo
(c) modo ABERTO E (publico nulo OU publico_alvo = publico)                                  -- reusa scopeParaPublico()
(a) modo <> ABERTO E gerenciaTudo(pessoa)                                                   -- decidido em PHP antes de montar a consulta
(a) modo <> ABERTO E pessoa User designada em treinamento_professores
(r) modo REDECS E publico_alvo = PublicoAlvo::de(pessoa) E ($publico nulo OU igual a de(pessoa))
        E ( central OU treinamento_redecs do curso contem RedecDaPessoa::redecId(pessoa) )
    central = pessoa User com de(pessoa) = SERVIDORES e RedecDaPessoa::ehCedecCentral(pessoa); sem REDEC e nao central, a clausula nao casa
(d) modo LISTA_VIP E PessoaPorCpf::cpfDe(pessoa) em lista_vip deste curso                  -- o publico nao importa
pessoa nula: so (c). Sem CPF e sem ser User: (a professor) e (d) nao casam.
```

- `restringir()`: as clausulas num `where` aninhado unico; colunas qualificadas por `$query->getModel()->getTable()` (inclusive `publico_alvo` na clausula (c), que reusa a ideia de `scopeParaPublico()` com a coluna qualificada); `de(pessoa)`, `central` e `redecId` resolvidos UMA vez em PHP antes da consulta (sem JOIN entre bancos); (b), (a professor), (r) e (d) com `whereExists` correlacionado (tudo no `sdc_treinamento`); clausula que nao pode casar para a pessoa nem entra na consulta.
- `podeVer()`: atalho sem consulta para (c) e para (a) gestao; senao `restringir(Treinamento::query()->whereKey($curso->getKey()), ...)->exists()`. PHP e SQL saem da mesma regra. O model precisa vir com todas as colunas.

- [ ] **Step 1: escrever os testes** (`VisibilidadeDoCursoTest extends ListaVipTestCase`). Todo caso confere as duas formas com o helper:

```php
private function assertVe(bool $esperado, Treinamento $curso, ?Model $pessoa, ?PublicoAlvo $publico = null): void
{
    $this->assertSame($esperado, VisibilidadeDoCurso::podeVer($curso, $pessoa, $publico), 'podeVer');
    $this->assertSame($esperado, Treinamento::query()->whereKey($curso->id)->visivelPara($pessoa, $publico)->exists(), 'escopo');
}
```

  - `test_curso_aberto_segue_o_publico_do_ponto`: curso SERVIDORES `ABERTO`: servidor + `SERVIDORES` -> true; servidor + `CIDADAOS` -> false; servidor + null -> true; pessoa null + null -> true.
  - `test_lista_vip_so_para_quem_esta_nela` (o publico do curso deixa de importar): curso A `LISTA_VIP` e publico CIDADAOS: servidor na lista + `SERVIDORES` -> true; servidor fora + `SERVIDORES` -> false. Curso B `LISTA_VIP` e publico SERVIDORES: cidadao na lista + `CIDADAOS` -> true; cidadao fora -> false. Pessoa null -> false nos dois.
  - `test_redecs_respeita_publico_e_redec`: curso SERVIDORES `REDECS` [3, 5]: `servidorNaRedec(3)` -> true; `servidorNaRedec(5)` -> true; `servidorNaRedec(7)` -> false; cidadao com municipio da 3 -> false (publico); pessoa null -> false.
  - `test_redecs_de_cidadaos_vale_para_cidadao_do_municipio` [Review Focus 2]: curso CIDADAOS `REDECS` [3]: cidadao com municipio da 3 -> true; da 7 -> false; sem municipio (conta antiga) -> false; `servidorNaRedec(3)` -> false (publico).
  - `test_cedec_central_ve_todo_curso_de_redec` [Review Focus 2]: `servidorCentral()` em curso SERVIDORES `REDECS` [3] -> true (qualquer REDEC); no mesmo servidor, curso CIDADAOS `REDECS` -> false (publico); servidor lotado em municipio sem REDEC -> false.
  - `test_servidor_com_cargo_cidadao_conta_como_cidadao` [Review Focus 1]: `PublicoAlvo::de($servidor) === SERVIDORES`, `de($cidadao) === CIDADAOS`, `de($servidorComCargoCidadao) === CIDADAOS`; o de cargo `citizen`, sem lotacao: curso `ABERTO` CIDADAOS + `CIDADAOS` -> true; curso `ABERTO` SERVIDORES + `CIDADAOS` -> false; curso SERVIDORES `REDECS` [3] -> false (nao e central).
  - `test_gestao_e_professor_designado_veem_curso_restrito`: para `LISTA_VIP` e para `REDECS`: so `treinamento.gestor.acessar` -> true; so `treinamento.cursos.edit` -> true; `professorDe($curso)` -> true; `treinamento.professor.acessar` sem designacao -> false. Ruling A1: curso `ABERTO` SERVIDORES, gestor + `CIDADAOS` -> false (gestor so levanta restricao).
  - `test_inscricao_ativa_mantem_o_curso`: curso `LISTA_VIP`, fora da lista, com inscricao PENDENTE -> true; APROVADA -> true; CANCELADA -> false; REPROVADA -> false; APROVADA excluida (`delete()`) -> false; curso `REDECS` de outra REDEC com inscricao APROVADA -> true; cidadao APROVADO em curso SERVIDORES `ABERTO` + `CIDADAOS` -> true.
  - `test_cpf_sem_conta_passa_a_ver_ao_criar_a_conta`: `naLista($curso, $cpf)` antes de existir conta; depois `servidor(cpf: $cpf)` -> true.
  - `test_exigir_responde_404`: `exigir()` fora da regra lanca `HttpException` com `getStatusCode() === 404`. (Nao testar `PublicoAlvo::aceita()`: a Tarefa 14 pode remove-lo.)

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/VisibilidadeDoCursoTest.php"`
Expected: ERRORS com `Class "App\Modules\Treinamento\Support\VisibilidadeDoCurso" not found`.

- [ ] **Step 3: implementar** a classe, o escopo e `PublicoAlvo::de()`.

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (10 tests, ...)`; regressao -> linha de base; `php -l` nos 3 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Support/VisibilidadeDoCurso.php SDC/app/Modules/Treinamento/Models/Treinamento.php SDC/app/Modules/Treinamento/Enums/PublicoAlvo.php
git commit -m "✨ feat(treinamento): regra unica de visibilidade do curso (modo de acesso, REDEC e lista VIP)"
```

### Task 4: Listagem, detalhe, capa e divulgacao internos

**Files:**
- Modify: `M/Services/TreinamentoService.php` (`list()` :19-44, `getStatistics()` :129-137, `export()` :139-148), `M/Controllers/TreinamentoIndexController.php` (:26-28), `M/Controllers/TreinamentoExportController.php` (:19-21), `M/Controllers/TreinamentoShowController.php` (logo depois do 404 :36-38; props), `M/Controllers/CapaController.php` (:17-20), `M/Controllers/TreinamentoDivulgacaoImagemController.php` (:23)
- Modify: `SDC/resources/js/Pages/Treinamento/TreinamentoShow.vue` (`destinadoAoServidor` :96-99 e os textos :426 e :541)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/PontosInternosTest.php`

**Interfaces:**
- Consumes: T3 (`visivelPara`, `exigir`, `podeVer`, `PublicoAlvo::de`).
- Produces: `TreinamentoService::list(array $filters = [], int $perPage = 15, ?Model $usuario = null): LengthAwarePaginator`, `getStatistics(?Model $usuario = null): array`, `export(array $filters = [], ?Model $usuario = null): array` - os tres com `->visivelPara($usuario)` e publico null (a listagem interna continua sem filtro de publico nos cursos `ABERTO`: nao objetivo do spec). Usuario null = so cursos `ABERTO`.
- Pontos:
  - index e export passam `$request->user()`;
  - show: `VisibilidadeDoCurso::exigir($treinamento, $user)` logo depois do 404 de inexistente; nova prop `publico_do_usuario` (`PublicoAlvo::de($user)->value`);
  - capa do SDC recebe `Request` e chama `exigir($treinamento, $request->user())` antes de responder (acrescimo: hoje nao confere nada);
  - divulgacao: `abort_unless($treinamento->estaPublicado() && VisibilidadeDoCurso::podeVer($treinamento, null), 404)` (rota publica: curso restrito responde 404 para todo mundo);
  - `TreinamentoShow.vue`: `destinadoAoServidor` vira `destinadoAoUsuario` = `treinamento.publico_alvo === publico_do_usuario || treinamento.modo_acesso === 'LISTA_VIP'` (a prop `publico_do_usuario` entra em `defineProps`; com a lista quem ve o curso pode se inscrever; conta de servidor com cargo `citizen` segue o criterio de cidadao). Texto de quem nao se encaixa: "Este treinamento é destinado a outro público." (:426) e "Destinado a outro público." (:541).

- [ ] **Step 1: escrever os testes** (`PontosInternosTest extends ListaVipTestCase`)
  - `test_listagem_esconde_o_curso_e_nao_conta_nas_estatisticas` [Review Focus 4]: curso `LISTA_VIP` e curso `ABERTO`; servidor fora: `treinamentos.index` com `search` do titulo de cada um -> so o `ABERTO` aparece; guarda `statistics.total`; `naLista()` do servidor -> o `LISTA_VIP` aparece e `statistics.total` sobe exatamente 1.
  - `test_curso_de_redec_some_para_servidor_de_outra_redec` [Review Focus 2]: curso `REDECS` [3] (`definirModo`): `servidorNaRedec(7)` nao o ve na listagem; `servidorNaRedec(3)` ve; `servidorCentral()` ve; `statistics.total` sobe 1 para quem ve e 0 para quem nao ve.
  - `test_gestor_ve_e_professor_designado_abre`: gestor acha o curso restrito na listagem; `professorDe($curso)` abre `treinamentos.show` (200).
  - `test_detalhe_404_fora_200_na_lista_e_200_inscrito_fora`: curso `LISTA_VIP`: fora -> 404; na lista -> 200; outro servidor fora da lista com inscricao PENDENTE -> 200; curso `REDECS` de outra REDEC -> 404.
  - `test_detalhe_traz_o_publico_do_usuario`: servidor -> `publico_do_usuario` `SERVIDORES`; `servidorComCargoCidadao()` (com `treinamento.cursos.view`) -> `CIDADAOS`.
  - `test_capa_interna_segue_a_regra`: `comCapa()`; `treinamentos.capa` fora -> 404; na lista -> 200.
  - `test_divulgacao_de_curso_restrito_responde_404_a_todos`: servidor na lista, logado, `treinamentos.divulgacao` de curso `LISTA_VIP` -> 404; o mesmo para curso `REDECS`.
  - `test_export_nao_leva_o_curso_de_quem_esta_fora`: servidor com `treinamento.cursos.export`, fora da lista: os `id` do JSON de `treinamentos.export` nao tem o curso `LISTA_VIP` e TEM um curso `ABERTO` criado no teste (controle positivo: um export vazio nao passa).

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/PontosInternosTest.php"`
Expected: FAILURES (curso aparece para quem esta fora; 200 onde se espera 404; prop `publico_do_usuario` ausente).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (8 tests, ...)`; regressao -> linha de base; `php -l` nos 6 arquivos PHP; `CHECA_SFC` em `TreinamentoShow.vue` -> `ok`.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Services/TreinamentoService.php SDC/app/Modules/Treinamento/Controllers/TreinamentoIndexController.php SDC/app/Modules/Treinamento/Controllers/TreinamentoExportController.php SDC/app/Modules/Treinamento/Controllers/TreinamentoShowController.php SDC/app/Modules/Treinamento/Controllers/CapaController.php SDC/app/Modules/Treinamento/Controllers/TreinamentoDivulgacaoImagemController.php SDC/resources/js/Pages/Treinamento/TreinamentoShow.vue
git commit -m "✨ feat(treinamento): listagem, detalhe, capa e divulgacao internos respeitam o modo de acesso"
```

### Task 5: Portal do cidadao

**Files:**
- Modify: `M/Controllers/Portal/CatalogoController.php` (:36 e :68-73; em `show()` o `$cidadao` hoje e lido depois da consulta: subir a linha), `M/Controllers/Portal/CapaController.php` (:23-30)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/PortalListaVipTest.php`

**Interfaces:**
- Consumes: T3.
- Produces: nada novo. Catalogo e detalhe: `Treinamento::query()->noCatalogo()->visivelPara($cidadao, PublicoAlvo::CIDADAOS)` no lugar de `paraPublico(PublicoAlvo::CIDADAOS)` (`$cidadao = Auth::guard('cidadao')->user()`; as rotas ja exigem `auth:cidadao`). As pastas (`ClassificacaoDeOferta::totais($query)`) passam a contar ja filtrado. Capa: `$cidadao !== null && $treinamento->estaPublicado() && VisibilidadeDoCurso::podeVer($treinamento, $cidadao, PublicoAlvo::CIDADAOS)`.

- [ ] **Step 1: escrever os testes** (`PortalListaVipTest extends ListaVipTestCase`; `actingAs($cidadao, 'cidadao')`)
  - `test_catalogo_mostra_curso_privativo_so_ao_cidadao_da_lista`: curso `LISTA_VIP` e publico SERVIDORES; `portal.treinamento.catalogo` com `categoria=LIVRE` e `search` do titulo: fora -> ausente; na lista -> presente.
  - `test_pastas_do_catalogo_nao_contam_o_curso_escondido` [Review Focus 4]: mesmo filtro de `search`; pasta `LIVRE` de `categorias` com `total` 0 fora e 1 na lista.
  - `test_cidadao_do_municipio_ve_curso_de_redec_e_sem_municipio_nao_ve` [Review Focus 2]: curso CIDADAOS `REDECS` [3]: cidadao com `municipioDaRedec(3)` -> presente; com a 7 -> ausente; sem municipio -> ausente; `servidorNaRedec(3)` nao e cidadao (nao testado aqui).
  - `test_detalhe_404_fora_200_na_lista_e_200_inscrito_que_saiu`: `portal.treinamento.eventos.show` fora -> 404; na lista -> 200; cidadao inscrito (APROVADO) e depois tirado da lista (`ListaVip::delete()`) -> 200; curso `REDECS` de outra REDEC -> 404.
  - `test_capa_do_portal_segue_a_regra`: `comCapa()`; `portal.treinamento.capa` fora -> 404; na lista -> 200.
  - `test_cpf_sem_conta_ve_o_curso_ao_criar_a_conta`: `naLista($curso, $cpf)`; depois `cidadao($cpf)` acha o curso no catalogo.
  - `test_curso_aberto_continua_so_para_cidadaos`: curso SERVIDORES `ABERTO` fica ausente do catalogo do cidadao (a (c) nao mudou).

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/PortalListaVipTest.php"`
Expected: FAILURES (curso de publico SERVIDORES nunca aparece; curso restrito de publico CIDADAOS aparece a todos).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (7 tests, ...)`; regressao -> linha de base; `php -l` nos 2 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Controllers/Portal/CatalogoController.php SDC/app/Modules/Treinamento/Controllers/Portal/CapaController.php
git commit -m "✨ feat(treinamento): catalogo, detalhe e capa do portal respeitam o modo de acesso"
```

### Task 6: Meus cursos do servidor

**Files:**
- Modify: `M/Controllers/Aluno/MeusCursosController.php` (`__invoke()` :46-78 passa o `User`; `continuar()` :88-112 e `cursos()` :180-193 recebem o `User`; `curso()` :245-272; `disponiveis()` :282-303; `disponivel()` :308-323), `M/Support/NovasVersoesDoAluno.php` (`para()` :26-58, `vigentes()` :64-74)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/MeusCursosListaVipTest.php`

**Interfaces:**
- Consumes: T3 (`visivelPara`, `PublicoAlvo::de`).
- Produces (a T13 le no card):
  - `'modo_acesso' => $t->modo_acesso->value` nos arrays de `curso()` e de `disponivel()`.
  - `disponiveis(User $usuario, Collection $inscricoes)`: `->visivelPara($usuario, PublicoAlvo::de($usuario))` no lugar de `->paraPublico(PublicoAlvo::SERVIDORES)` (conta com cargo `citizen` ve os de Cidadaos); o resto igual.
  - `NovasVersoesDoAluno::para(Collection $inscricoes, Model $pessoa): array` - `vigentes()` ganha `->visivelPara($pessoa)` (publico null: so o modo muda o card; Notas 4).

- [ ] **Step 1: escrever os testes** (`MeusCursosListaVipTest extends ListaVipTestCase`; sempre `?categoria=LIVRE`, porque na raiz `meus_cursos` e vazio, `MeusCursosController.php:59` e `:63`)
  - `test_disponiveis_mostra_curso_privativo_de_cidadaos_ao_servidor_da_lista`: curso `LISTA_VIP` e publico CIDADAOS; `treinamentos.aluno.index?categoria=LIVRE`: `disponiveis` tem o curso com `modo_acesso` `LISTA_VIP`.
  - `test_disponiveis_esconde_o_curso_e_a_pasta_nao_conta` [Review Focus 4]: servidor fora, curso `LISTA_VIP` e publico SERVIDORES: ausente de `disponiveis`; na raiz, `total` da pasta `LIVRE` em `categorias` sobe exatamente 1 depois de `naLista()`.
  - `test_disponiveis_de_redec_segue_a_lotacao` [Review Focus 2]: curso SERVIDORES `REDECS` [3]: `servidorNaRedec(3)` e `servidorCentral()` veem; `servidorNaRedec(7)` nao.
  - `test_servidor_com_cargo_cidadao_ve_cursos_de_cidadaos_e_nao_de_servidores` [Review Focus 1]: dois cursos `ABERTO` (um de cada publico); `servidorComCargoCidadao()` com `treinamento.cursos.view`: `disponiveis` so com o de CIDADAOS.
  - `test_card_de_nova_versao_respeita_o_modo_da_versao_nova` [Review Focus 4]: `Curso` do catalogo; v1 (`versao` 1) `ABERTO`, servidor APROVADO e concluido (`forceFill(['concluido_em' => now()])`); v2 (`versao` 2, mesmo `curso_id`) publicada `LISTA_VIP`. Em `meus_cursos` o card da v1 tem `nova_versao` null; depois de `naLista($v2, $servidor)`, `nova_versao.id === $v2->id`.
  - `test_card_de_curso_inscrito_traz_o_modo`: inscrito APROVADO em curso `LISTA_VIP` -> item de `meus_cursos` com `modo_acesso` `LISTA_VIP`.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/MeusCursosListaVipTest.php"`
Expected: FAILURES (curso de publico CIDADAOS ausente; `nova_versao` preenchido; chave `modo_acesso` inexistente).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (6 tests, ...)`; regressao -> linha de base; `php -l` nos 2 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Controllers/Aluno/MeusCursosController.php SDC/app/Modules/Treinamento/Support/NovasVersoesDoAluno.php
git commit -m "✨ feat(treinamento): Meus cursos do servidor respeita o modo de acesso e o cargo cidadao"
```

### Task 7: Inscricao

**Files:**
- Modify: `M/Controllers/InscricaoSelfStoreController.php` (:24-26), `M/Controllers/Portal/InscricaoController.php` (:22-25), `M/Controllers/Aluno/AtualizarVersaoController.php` (`__invoke()`), `M/Services/InscricaoService.php` (:82-84), `M/Models/Treinamento.php` (`aprovaInscricaoNaHora()` :212-220)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/InscricaoListaVipTest.php`

**Interfaces:**
- Consumes: T3.
- Produces:
  - SDC: `VisibilidadeDoCurso::exigir($treinamento, $request->user())` antes do service (404).
  - `AtualizarVersaoController`: `VisibilidadeDoCurso::exigir($treinamento, $request->user())` antes de `atualizar()` (404 fora da regra; ruling A12).
  - Portal: `->publicado()->visivelPara(Auth::guard('cidadao')->user())->where('link_publico_slug', $slug)->firstOrFail()` (publico null: curso `ABERTO` segue para o service, que da a mensagem de perfil de hoje).
  - Service (:82-84): `if (! VisibilidadeDoCurso::podeVer($treinamento, $inscrito, PublicoAlvo::de($inscrito)))` lanca a `DomainException` de hoje (`'Este treinamento nao e destinado ao seu perfil.'`, texto inalterado). Vale para `inscrever()` e `inscreverParaAtualizacao()` (mesmo `registrarInscricao()`). Conta com cargo `citizen` segue o criterio de cidadao.
  - `aprovaInscricaoNaHora()`: `|| $this->modo_acesso === ModoAcesso::LISTA_VIP` (so a lista aprova na hora; `REDECS` NAO aprova na hora: segue a flag de hoje); docblock: estar na lista ja e o aval do gestor; reinscricao, vagas, periodo e situacao continuam no `InscricaoService`.

- [ ] **Step 1: escrever os testes** (`InscricaoListaVipTest extends ListaVipTestCase`; cursos de tutoria, `com_tutoria` true e `inscricao_aprovacao_automatica` false, para a aprovacao vir so do modo)
  - `test_post_do_servidor_fora_da_lista_responde_404`: `treinamentos.inscrever` em curso `LISTA_VIP` -> 404; nenhuma inscricao criada.
  - `test_servidor_da_lista_se_inscreve_aprovado_na_hora`: 302 com `success` `'Inscricao realizada e aprovada!'`; inscricao APROVADA com `data_aprovacao`.
  - `test_cidadao_fora_404_e_da_lista_aprovado_na_hora`: `portal.treinamento.inscricoes.store` fora -> 404; na lista -> inscricao APROVADA.
  - `test_aprovacao_na_hora_nao_fura_a_regra_das_3`: curso `LISTA_VIP` no mesmo `curso_id` de 3 turmas PRESENCIAL em que o servidor tem inscricao PENDENTE: sessao com erro `inscricao` contendo `limite`; nenhuma inscricao nova.
  - `test_aprovacao_na_hora_nao_fura_vagas`: `numero_vagas` 1 ja ocupada por outra inscricao APROVADA: erro `inscricao` contendo `vagas`; nenhuma inscricao nova.
  - `test_servico_recusa_quem_nao_esta_na_lista`: `app(InscricaoService::class)->inscrever($curso, $servidorFora)` lanca `DomainException` `'Este treinamento nao e destinado ao seu perfil.'`.
  - `test_atualizacao_para_versao_restrita_recusa_quem_nao_entra_na_regra`: `inscreverParaAtualizacao($cursoLista, $servidorFora, $inscricaoDeOutroCurso)` lanca a mesma `DomainException`.
  - `test_post_de_atualizar_versao_fora_da_regra_responde_404` (ruling A12): `treinamentos.aluno.atualizar` para versao `LISTA_VIP` com servidor fora -> 404.
  - `test_gestor_fora_da_lista_se_inscreve`: regra (a) ao pe da letra (Notas 13): inscricao APROVADA em curso `LISTA_VIP`.
  - `test_curso_aberto_mantem_a_mensagem_de_perfil`: servidor em curso CIDADAOS `ABERTO`: 302 com erro `inscricao` `'Este treinamento nao e destinado ao seu perfil.'` (nao 404).
  - `test_curso_de_redec_segue_a_aprovacao_de_hoje`: curso SERVIDORES `REDECS` [3]: `servidorNaRedec(3)` se inscreve e a inscricao fica PENDENTE (nao aprovada na hora); `servidorNaRedec(7)` -> 404.
  - `test_servidor_com_cargo_cidadao_segue_o_criterio_de_cidadao` [Review Focus 1]: em curso SERVIDORES `ABERTO` -> erro `inscricao` de perfil e nenhuma inscricao; em curso CIDADAOS `ABERTO` -> inscricao criada.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/InscricaoListaVipTest.php"`
Expected: FAILURES (302 onde se espera 404; inscricao PENDENTE onde se espera APROVADA).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (12 tests, ...)`; regressao -> linha de base; `php -l` nos 5 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Controllers/InscricaoSelfStoreController.php SDC/app/Modules/Treinamento/Controllers/Portal/InscricaoController.php SDC/app/Modules/Treinamento/Controllers/Aluno/AtualizarVersaoController.php SDC/app/Modules/Treinamento/Services/InscricaoService.php SDC/app/Modules/Treinamento/Models/Treinamento.php
git commit -m "✨ feat(treinamento): inscricao respeita o modo de acesso e a lista VIP aprova na hora"
```

### Task 8: Quem ja esta inscrito nao perde acesso

**Files:**
- Modify: `M/Support/InscricaoDoAluno.php` (`aprovada()` :25-40, `paraAvaliar()` :49-63), `M/Services/Video/AutorizacaoVideoService.php` (:236)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/AcessoDoInscritoTest.php`

**Interfaces:**
- Consumes: T3 (`podeVer`, `PublicoAlvo::de`).
- Produces: nada novo. Sala e avaliacao deixam de conferir `publico_alvo` (e nao conferem modo) quando ha inscricao APROVADA; sem ela: `abort_unless(VisibilidadeDoCurso::podeVer($treinamento, $inscrito, PublicoAlvo::de($inscrito)), 404)` e depois o 403 de hoje (Notas 5). Um metodo privado comum aos dois (DRY). Video :236: elegivel = `$curso->alunoAcessaAgora()`; a inscricao APROVADA logo abaixo decide.

- [ ] **Step 1: escrever os testes** (`AcessoDoInscritoTest extends ListaVipTestCase`; helper privado `pastaComItem(Treinamento $curso, TipoItem $tipo, array $extra = []): ModuloItem` como `RegrasF1TestCase::pasta()`/`itemPdf()`)
  - `test_sala_continua_aberta_depois_de_sair_da_lista`: servidor APROVADO em curso `LISTA_VIP`, tirado da lista -> `treinamentos.aluno.sala` 200.
  - `test_sala_continua_com_modo_aberto_e_publico_trocado`: mesmo servidor, `definirModo($curso, ModoAcesso::ABERTO)` e `publico_alvo` CIDADAOS -> 200 (hoje daria 404).
  - `test_sala_continua_se_a_redec_do_curso_mudar`: servidor APROVADO em curso `REDECS` [3]; `definirModo($curso, ModoAcesso::REDECS, [9])` -> 200.
  - `test_sala_do_portal_continua_para_cidadao_que_saiu_da_lista`: `portal.treinamento.cursos.sala` -> 200.
  - `test_sem_inscricao_404_fora_e_403_na_lista`: servidor sem inscricao: fora da lista -> 404; na lista -> 403.
  - `test_avaliacao_aceita_inscrito_que_saiu_da_lista`: `InscricaoDoAluno::paraAvaliar($curso, $servidor)->id === $inscricao->id`.
  - `test_video_continua_liberado_para_quem_saiu_da_lista`: `Video` (`PRONTO`, `hls_versao` `tst-v1`, `duracao_segundos` 90, dono outro usuario) num item `VIDEO` da primeira pasta; servidor APROVADO tirado da lista e publico trocado -> `app(AutorizacaoVideoService::class)->podeAssistir($video, $servidor, null)` true.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/AcessoDoInscritoTest.php"`
Expected: FAILURES (404 com publico trocado; `podeAssistir` false).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (7 tests, ...)`; regressao -> linha de base; `php -l` nos 2 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Support/InscricaoDoAluno.php SDC/app/Modules/Treinamento/Services/Video/AutorizacaoVideoService.php
git commit -m "🐛 fix(treinamento): inscrito nao perde sala, avaliacao e video ao sair da lista, da REDEC ou do publico"
```

### Task 9: Nova versao leva modo, REDECs e lista

**Files:**
- Modify: `M/Services/Versoes/NovaVersaoDoCursoService.php` (docblock :21-28, `criarEmTransacao()` :84-86, `forceFill` de `criarRascunho()` :131-141, metodo novo ao lado de `copiarProfessores()` :152-161), `M/Services/Versoes/AvisoDeNovaVersao.php` (laco :34-44 e docblock :50-51)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/NovaVersaoListaVipTest.php`

**Interfaces:**
- Consumes: T1 (`ListaVip`, `TreinamentoRedec`, `ModoAcesso`), T3 (`podeVer`).
- Produces (ruling A13: tudo em lote):
  - `criarRascunho()` grava `'modo_acesso' => $vigente->modo_acesso->value` no `forceFill`;
  - `private copiarAcesso(Treinamento $origem, Treinamento $destino): void`, chamado logo depois de `copiarProfessores()`: dois `INSERT ... SELECT` (`ListaVip::query()->insertUsing(...)` com `cpf` e `adicionado_por` da origem e `created_at`/`updated_at` agora; `TreinamentoRedec::query()->insertUsing(...)`), nenhuma consulta por linha;
  - `AvisoDeNovaVersao::avisar()` chama `VisibilidadeDoCurso::podeVer($nova, $inscrito)` (publico null; Notas 4) SO quando `$nova->modo_acesso !== ModoAcesso::ABERTO` (versao `ABERTO` ja tem o atalho sem consulta); carrega em lote `roles`, `permissions` e `orgaoPrincipal` dos inscritos (`User::with([...])`) antes do laco; o docblock da classe passa a dizer que so versao restrita faz 1 a 2 consultas por pessoa (REDEC), e nunca uma por pessoa nas demais. A T3 nao muda.

- [ ] **Step 1: escrever os testes** (`NovaVersaoListaVipTest extends ListaVipTestCase`)
  - `test_nova_versao_leva_modo_e_lista`: v1 `LISTA_VIP` com 2 CPFs (um com `adicionado_por` do gestor); `app(NovaVersaoDoCursoService::class)->criar($v1, $gestor)->rascunho`: `modo_acesso` `LISTA_VIP`; CPFs iguais aos da v1; `adicionado_por` preservado.
  - `test_nova_versao_leva_as_redecs`: v1 `REDECS` [3, 5] -> rascunho com `redecsDeAcesso()->pluck('redec_id')` `[3, 5]`.
  - `test_nova_versao_de_curso_aberto_nasce_aberta_e_vazia`: `ABERTO`, `listaVip()->count() === 0` e sem REDECs.
  - `test_aviso_de_versao_privativa_so_vai_para_quem_esta_na_lista` [Review Focus 4]: `Mail::fake()`; dois servidores formados na v1 (`concluido_em`); v2 publicada `LISTA_VIP` e so um deles nela; `app(AvisoDeNovaVersao::class)->avisar($v2)` devolve 1; `Mail::assertQueued(NovaVersaoDisponivelMail::class, 1)` e para o e-mail de quem esta na lista.
  - `test_aviso_de_versao_por_redec_so_vai_para_servidor_da_redec`: v2 publicada `REDECS` [3]; um formado lotado na 3 e outro na 7 -> devolve 1, para o da 3.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/NovaVersaoListaVipTest.php"`
Expected: FAILURES (rascunho sem modo e sem lista; 2 e-mails).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (5 tests, ...)`; regressao -> linha de base; `php -l` nos 2 arquivos.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Services/Versoes/NovaVersaoDoCursoService.php SDC/app/Modules/Treinamento/Services/Versoes/AvisoDeNovaVersao.php
git commit -m "✨ feat(treinamento): nova versao leva modo, REDECs e lista VIP e o aviso respeita a regra"
```

### Task 10: Gestao da lista (rotas, servicos, busca)

Fica sem commit proprio: sai junto com a T11 e a T12 (Global Constraints).

**Files:**
- Create: `M/Enums/TipoPessoaListaVip.php`, `M/Support/ColagemDeCpfs.php`, `M/Services/ListaVip/ListaVipConsulta.php`, `M/Services/ListaVip/ListaVipComandos.php`, `M/Resources/ListaVipResource.php`
- Create: `M/Requests/Gestao/ListaVip/BuscarPessoasListaVipRequest.php`, `AdicionarPessoaListaVipRequest.php`, `ColarCpfsListaVipRequest.php`
- Create: `M/Controllers/Gestao/ListaVip/ListaVipController.php`, `ListaVipBuscaController.php`, `ListaVipPessoaStoreController.php`, `ListaVipPessoaDestroyController.php`, `ListaVipColarController.php`
- Modify: `M/Models/ListaVip.php` (dois metodos), `SDC/routes/modules/treinamento-gestor.php` (`use` no topo; grupo novo dentro do grupo `treinamentos.gestor.` :44-62, que ja tem `can:treinamento.gestor.acessar`)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/GestaoDaListaVipTest.php`

**Interfaces:**
- Consumes: T1 (model, relacoes, `valoresAtivos()`, `ModoAcesso`, `redecsDeAcesso()`), T2 (`PessoaPorCpf`, `CpfValido::valido()`), `AvisoDeCursos::avisarCursos()`, `RedecService::labelFor()`.
- Produces (T11, T12, T13B dependem destes nomes). A tela vale para curso de QUALQUER tipo, fora da area do professor (sem `leciona.curso`); o modo de acesso NAO se muda aqui (e do formulario do curso, T13B):

```php
// Lista VIP do curso: cuida dela quem abre a Gestao (o grupo pai ja exige treinamento.gestor.acessar).
Route::prefix('/{treinamento}/lista-vip')->whereNumber('treinamento')->name('lista-vip')->group(function () {
    Route::get('/', ListaVipController::class);                                   // treinamentos.gestor.lista-vip
    Route::get('/pessoas', ListaVipBuscaController::class)->name('.busca');        // JSON, ?q=
    Route::post('/pessoas', ListaVipPessoaStoreController::class)->name('.pessoas.store');
    Route::delete('/pessoas/{entrada}', ListaVipPessoaDestroyController::class)->whereNumber('entrada')->name('.pessoas.destroy');
    Route::post('/colar', ListaVipColarController::class)->name('.colar');         // JSON
});
```

  - Pagina Inertia `Treinamento/Gestao/ListaVip`, props: `curso: {id, titulo, publicado, tipo, tipo_label, ead: bool}`, `lista_vip: {modo, modo_label, total, redecs: [{id, label}]}`, `pessoas: {data, links, meta}` (`ListaVipResource::collection` do paginador, 20 por pagina, `?page=`, `withPath`), `pendentes: ?int` (so no EAD, para o `MenuCurso`; `null` nos demais tipos), `links: {editar: route('treinamentos.edit'), gestao: route(EAD ? 'treinamentos.professor.gestao' : 'treinamentos.gestor.show'), detalhes: route('treinamentos.show')}`.
  - `ListaVipResource` (uma linha): `id`, `cpf_mascarado`, `nome` (null = sem conta), `tipo` (`SERVIDOR|CIDADAO|SEM_CONTA`), `tipo_label`, `inscrito` (bool), `adicionado_em` (`d/m/Y`), `adicionado_por` (nome ou null).
  - Busca (JSON, ate 20 itens): `[{tipo: 'SERVIDOR'|'CIDADAO', tipo_label, id, nome, cpf_mascarado, na_lista: bool}]`.
  - Colar (JSON): `{adicionados: int, ja_estavam: int, invalidos: list<string>}`; sem `cpfs` -> 422.
  - Adicionar e remover: `back()` com flash `success` ou `info`; erro de regra em `errors.pessoa`.
  - `enum TipoPessoaListaVip: string` (`SERVIDOR`, `CIDADAO`, `SEM_CONTA`; `getLabel()`: "Servidor", "Cidadão", "Sem conta").
  - `ListaVip::tipoDePessoa(): TipoPessoaListaVip` (servidor vence cidadao); `ListaVip::inscritoNoCurso(): bool` (inscricao em `valoresAtivos()` neste curso por qualquer das duas contas, filtrando a colecao carregada).
  - `ColagemDeCpfs` (`final`, estatico, puro, tambem usado pela validacao do formulario na T13B): `analisar(string $texto): array{validos: list<string>, invalidos: list<string>}` - pedacos por `preg_split('/[\s,;]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY)`; `CpfValido::valido()` decide; validos so em digitos, sem repetir; invalidos como colados, sem repetir, na ordem.
  - `ListaVipConsulta`: `resumo(Treinamento $curso): array` (`{modo, modo_label, total, redecs}`), `pagina(Treinamento $curso, int $pagina = 1): LengthAwarePaginator`, `buscarPessoas(Treinamento $curso, string $termo): array`.
  - `ListaVipComandos`: `adicionarConta(Treinamento $curso, TipoPessoaListaVip $tipo, int $id, User $autor): bool` (true = entrou, false = ja estava), `adicionarCpfs(Treinamento $curso, array $cpfsValidos, ?User $autor): array` (`{adicionados, ja_estavam}`; usado tambem pelo `AcessoDoCursoService` da T13B), `colarCpfs(Treinamento $curso, string $texto, User $autor): array` (`{adicionados, ja_estavam, invalidos}`), `remover(Treinamento $curso, int $entradaId): void`.

Regras de cada peca:
- `pagina()`: `created_at desc, id desc`; eager `servidor.inscricoesTreinamento` e `cidadao.inscricoes` restritos a este curso e a `valoresAtivos()`, mais `adicionadoPor`: numero fixo de consultas por pagina, nenhuma por linha.
- `buscarPessoas()`: termo aparado com menos de 3 caracteres -> `[]`; termo so com digitos, `.`, `-` e espaco -> `cpf LIKE '<digitos>%'`; senao `name ILIKE` com `PadraoBusca::contem($termo)` (ja escapa `\ % _`; ruling A6, nada de copiar o bloco de escape); ate 10 `User` e ate 10 `Cidadao` (sem excluidos), ordem por nome; `na_lista` numa consulta so; CPF sempre mascarado.
- `adicionarConta()`: `User::query()->find()` ou `Cidadao::query()->find()` (excluido nao conta); inexistente ou CPF sem 11 digitos -> `DomainException('Pessoa não encontrada.')`; `firstOrCreate` por (`treinamento_id`, `cpf`) com `adicionado_por`; `AvisoDeCursos::avisarCursos()` quando entrou.
- `adicionarCpfs()`: `insertOrIgnore` (corrida com outro gestor nao vira 500) com CADA linha levando `adicionado_por` = autor e `created_at`/`updated_at` = agora (ruling A7: `insertOrIgnore` nao preenche timestamps; sem eles a linha colada saia sem "Adicionado em" e, com `created_at desc`, NULL vem primeiro no Postgres); `adicionados` = linhas inseridas; `ja_estavam` = CPFs dados - adicionados; aviso quando `adicionados > 0`.
- `remover()`: `ListaVip::query()->where('treinamento_id', $curso->id)->findOrFail($entradaId)->delete()` (entrada de outro curso = 404); aviso.
- Pode-se preparar a lista com o curso em qualquer modo (a lista so VALE no modo `LISTA_VIP`); a tela avisa quando o modo e outro (T12).
- Requests (`authorize()` true; a rota autoriza): busca `q` nullable string max:100 com `termo(): string`; adicionar `tipo` `in:SERVIDOR,CIDADAO` e `id` integer min:1 com `tipo(): TipoPessoaListaVip`; colar `cpfs` required string max:20000.
- Flash: adicionar `success` "Pessoa adicionada à lista VIP." ou `info` "Essa pessoa já estava na lista VIP."; remover `success` "Pessoa removida da lista VIP."

- [ ] **Step 1: escrever os testes** (`GestaoDaListaVipTest extends ListaVipTestCase`; linhas da pagina lidas por `cpf_mascarado` a partir de `$resposta->viewData('page')['props']['pessoas']['data']`; rota `route('treinamentos.gestor.lista-vip', $curso->id)`)
  - `test_gestor_abre_a_pagina_com_resumo_e_linhas`: curso `LISTA_VIP` com servidor, cidadao inscrito PENDENTE e um CPF sem conta (`adicionado_por` do gestor). `component('Treinamento/Gestao/ListaVip', false)`, `lista_vip.modo` `LISTA_VIP`, `lista_vip.total` 3, 3 linhas; servidor: `tipo` `SERVIDOR`, `nome` dele, `cpf_mascarado` = `PessoaPorCpf::mascarar()`, `inscrito` false; cidadao: `inscrito` true; sem conta: `tipo` `SEM_CONTA`, `nome` null, `adicionado_por` = nome do gestor.
  - `test_pagina_abre_para_qualquer_tipo_de_curso`: `#[DataProvider]` com cada caso de `TipoTreinamento` (inclusive evento e EAD): gestor -> 200 e `curso.ead` coerente com o tipo; `pendentes` null fora do EAD. Curso `REDECS` [3, 5]: `lista_vip.redecs` com os dois `id` e `label` de `RedecService::labelFor()`.
  - `test_tipo_prioriza_servidor_e_cidadao_excluido_vira_sem_conta`: CPF com servidor e cidadao -> `SERVIDOR`, e `inscrito` true quando so o cidadao esta inscrito; CPF so de cidadao excluido -> `SEM_CONTA`.
  - `test_so_quem_abre_a_gestao_cuida_da_lista`: professor designado sem `treinamento.gestor.acessar` e servidor sem permissao: as cinco rotas -> 403.
  - `test_adiciona_conta_pela_busca_sem_duplicar`: `SERVIDOR` e `CIDADAO` entram com o CPF da conta e `adicionado_por` do gestor; repetir -> flash `info` e contagem igual; cidadao excluido -> erro `pessoa`; funciona com o curso em modo `ABERTO` (lista preparada).
  - `test_colar_cpfs_de_planilha` [Review Focus 3]:

```php
$curso = $this->definirModo($this->cursoEad(), ModoAcesso::LISTA_VIP);
[$a, $b] = [$this->cpfValido(), $this->cpfValido()];
$this->naLista($curso, $b);
$mascarado = substr($a, 0, 3).'.'.substr($a, 3, 3).'.'.substr($a, 6, 3).'-'.substr($a, 9);
$gestor = $this->gestor();
$this->logarComo($gestor);

$this->postJson(route('treinamentos.gestor.lista-vip.colar', $curso->id), [
    'cpfs' => "{$mascarado}, {$b}\n {$a}; 52998224724\tabc 1234567890",
])->assertOk()->assertExactJson([
    'adicionados' => 1,
    'ja_estavam' => 1,
    'invalidos' => ['52998224724', 'abc', '1234567890'],
]);
$this->assertSame(2, $curso->listaVip()->count());
$colada = $curso->listaVip()->where('cpf', $a)->first();
$this->assertSame($gestor->id, (int) $colada->adicionado_por);   // ruling A7
$this->assertNotNull($colada->created_at);
```

  - `test_colagem_de_cpfs_pura`: `ColagemDeCpfs::analisar("529.982.247-25 52998224725\n111.111.111-11")` -> `validos` `['52998224725']`, `invalidos` `['111.111.111-11']`; texto vazio -> dois vetores vazios.
  - `test_remover_de_outro_curso_responde_404`: DELETE com a entrada de outro curso -> 404; a propria -> flash `success` e some do banco.
  - `test_busca_por_nome_e_por_cpf` [Review Focus 5]: servidor e cidadao com o mesmo trecho aleatorio no nome, o cidadao ja na lista: `?q=<trecho>` traz os dois com `tipo`, `cpf_mascarado` e `na_lista` certos (cidadao true); `?q=` com os 6 primeiros digitos do servidor mascarados (`123.456`) traz o servidor; `?q=%25%25%25` e `?q=___` (tres caracteres: passam do minimo e chegam ao escape; ruling A5) -> resposta exatamente `[]`, em qualquer banco, porque nenhum nome tem esses trechos; `?q=ab` -> `[]`.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/GestaoDaListaVipTest.php"`
Expected: ERRORS com `Route [treinamentos.gestor.lista-vip] not defined`.

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (N tests, ...)` com todos os casos do `DataProvider`; regressao -> linha de base; `php -l` em cada arquivo novo; `RODAR "php artisan route:list --name=lista-vip"` -> as 5 rotas, todas com `can:treinamento.gestor.acessar` e nenhuma com `leciona.curso`.

- [ ] **Step 5: sem commit** (espera T11 e T12; ver Task 12).

### Task 11: Entradas da tela da lista (menu do curso EAD e gestao dos demais tipos)

Roda no mesmo subagente da T12, antes dela (ruling A11: a T12 consome a prop e a chave do `MenuCurso` que a T11 entrega; prop desconhecida no Vue vira atributo sem erro e o CHECA_SFC nao pega).

**Files:**
- Modify: `SDC/resources/js/Components/Organisms/Treinamento/Professor/MenuCurso.vue` (props :32-36, grupo de gestao :53-60, `Badge` do contador :141 e :165, "Situação do curso" :172-184)
- Modify: paginas em `SDC/resources/js/Pages/Treinamento/Professor/`: `Alunos.vue` (props :18-23, menu :54), `Conteudo.vue` (props :29-33, menu :328), `Correcoes.vue` (props :16-20, menu :65), `Gestao.vue` (props :10-16, menu :29), `Provas.vue` (props :16-20, menu :46)
- Modify: controllers em `M/Controllers/Professor/`: `AlunosController.php` (:22-27), `ConteudoController.php` (:60-70), `CorrecoesController.php` (:21-25), `GestaoController.php` (:28-32), `Prova/ProvasController.php` (:23-27)
- Modify: `M/Controllers/Gestao/ShowController.php` (props), `SDC/resources/js/Pages/Treinamento/Gestao/Show.vue` (botao nas `actions` do `PageHeader`)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/EntradasDaListaVipTest.php`

**Interfaces:**
- Consumes: T10 (`ListaVipConsulta::resumo()`, rota `treinamentos.gestor.lista-vip`).
- Produces (a T12 usa): prop `listaVip: { type: Object, default: null }` (`{ modo, modo_label, total, redecs }`) no `MenuCurso`; chave de entrada ativa `'lista-vip'`; prop de pagina `lista_vip` nas cinco paginas do professor e em `Gestao/Show`; `links.lista_vip` em `Gestao/Show`.
- Controllers: `'lista_vip' => $this->listaVip->resumo($treinamento)` ao lado de `pendentes`, com `ListaVipConsulta $listaVip` injetado no construtor (os cinco do professor e o `ShowController` da gestao); `ShowController` ainda manda `'links' => [... 'lista_vip' => route('treinamentos.gestor.lista-vip', $treinamento->id)]`.
- Paginas do professor: `lista_vip: { type: Object, default: null }` nas props e `:lista-vip="lista_vip"` no `MenuCurso`. `Gestao/Show.vue`: botao `variant="outline" size="sm"` "Lista VIP" (com ` (N)` quando `lista_vip.modo === 'LISTA_VIP'`) ao lado de "Ver detalhes do curso", `:href="links.lista_vip"`, dentro de `can('treinamento.gestor.acessar')` como o resto da gestao.
- MenuCurso:
  - no grupo "Gestão da turma", dentro do mesmo `can('treinamento.gestor.acessar')`, depois de "Gestão": `{ chave: 'lista-vip', rotulo: 'Lista VIP', icone: StarIcon, dica: 'Quem pode ver e se inscrever neste curso', href: route('treinamentos.gestor.lista-vip', props.curso.id), contador: props.listaVip?.modo === 'LISTA_VIP' ? props.listaVip.total : 0, varianteContador: 'default' }`;
  - os dois `Badge` do contador passam a `:variant="entrada.varianteContador ?? 'warning'"` (Correções segue `warning`);
  - em "Situação do curso", no desktop e no celular: modo `LISTA_VIP` -> "Acesso: só a lista VIP (N pessoa/pessoas)"; modo `REDECS` -> "Acesso: só as REDECs: " + rotulos de `listaVip.redecs` (ate 3, depois "e mais N"); no estilo da linha de rascunho (`text-xs`, cores `slate` com `dark:`).

- [ ] **Step 1: escrever os testes** (`EntradasDaListaVipTest extends ListaVipTestCase`)
  - `test_paginas_do_menu_trazem_o_resumo_da_lista` com `#[DataProvider]` das rotas `treinamentos.professor.conteudo`, `.provas`, `.correcoes`, `.alunos`, `.gestao`: gestor, curso `LISTA_VIP` com 2 pessoas -> 200, `lista_vip.modo` `LISTA_VIP`, `lista_vip.total` 2 (5 casos).
  - `test_gestao_de_curso_nao_ead_traz_o_resumo_e_o_link`: curso PRESENCIAL `REDECS` [3]: `treinamentos.gestor.show` -> `lista_vip.modo` `REDECS`, `lista_vip.redecs` com 1 item e `links.lista_vip` = `route('treinamentos.gestor.lista-vip', $curso->id)`.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/EntradasDaListaVipTest.php"`
Expected: FAILURES (`Property [lista_vip] does not exist`), 6 vezes.

- [ ] **Step 3: implementar** controllers, paginas, `MenuCurso` e `Gestao/Show.vue`.

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (6 tests, ...)`; regressao -> linha de base; `php -l` nos 6 controllers; `CHECA_SFC` no `MenuCurso.vue`, nas 5 paginas e em `Gestao/Show.vue` -> 7 linhas `ok`.

- [ ] **Step 5: sem commit proprio** (ver Task 12).

### Task 12: Tela da lista VIP e commit da gestao da lista

**Files:**
- Create: `SDC/resources/js/Pages/Treinamento/Gestao/ListaVip.vue`
- Create: `SDC/resources/js/Components/Organisms/Treinamento/ListaVip/ModoDeAcessoAviso.vue`, `BuscaPessoaListaVip.vue`, `ColarCpfsListaVip.vue`, `TabelaListaVip.vue`
- Modify: `SDC/resources/js/Composables/ui/trilhas/treinamento.js` (entrada nova depois de :75)

**Interfaces:**
- Consumes: T10 (props da pagina, rotas e formatos JSON), T11 (`MenuCurso` com `ativo="lista-vip"` e `:lista-vip`).
- Produces: nada para outras tarefas.
- Pagina: `defineOptions({ layout: AuthenticatedLayout })`; `PageHeader` (titulo `curso.titulo`, descricao "Quem pode ver e se inscrever neste curso.", `moduleIcon('treinamento')`, `variant="gradient"`, acoes: "Voltar à gestão" -> `links.gestao` e "Ver detalhes do curso" -> `links.detalhes`). Curso EAD (`curso.ead`): a grade de `Alunos.vue`/`Gestao.vue` (`mt-6 grid grid-cols-1 gap-6 lg:grid-cols-[14rem_1fr]`) com o `MenuCurso` (`ativo="lista-vip"`, `:lista-vip`, `:pendentes`) e a coluna `min-w-0 space-y-6`; demais tipos: so a coluna, sem menu. A coluna traz os quatro organismos.
- `ModoDeAcessoAviso` (props `listaVip`, `editarUrl`): mostra o modo atual (`modo_label`); quando o modo NAO e `LISTA_VIP`, aviso (`role="status"`) "Este curso está em modo «{modo_label}»: a lista só vale no modo Privativo (lista VIP). Você já pode preparar a lista." e link "Mudar o acesso do curso" -> `editarUrl`; sem chave liga/desliga (o modo se escolhe no formulario do curso).
- `BuscaPessoaListaVip` (prop `cursoId`): campo de texto com `useBuscaSobDemanda(() => route('treinamentos.gestor.lista-vip.busca', cursoId), { minimo: 3 })`; cada resultado com nome (`min-w-0 truncate`), `Badge` do tipo (`cor` `blue` para Servidor e `purple` para Cidadão, como `Alunos.vue:88`), CPF mascarado e botao "Adicionar" (`router.post(route('treinamentos.gestor.lista-vip.pessoas.store', cursoId), { tipo, id }, { preserveScroll: true })`) ou "Já está na lista" desabilitado. Mostra `usePage().props.errors.pessoa` num texto com `role="alert"` (ruling A9: o layout so exibe `flash.*`; sem isso o "Adicionar" que falha nao avisa nada).
- `ColarCpfsListaVip` (prop `cursoId`): `FormTextarea` + botao "Adicionar CPFs"; `axios.post(route('treinamentos.gestor.lista-vip.colar', cursoId), { cpfs })`; mostra o resultado (`role="status"`) e chama `router.reload({ only: ['pessoas', 'lista_vip'], preserveScroll: true })`; limpa o texto so quando nao sobrou invalido; estado de falha da requisicao (422, 419, 500): "Não foi possível adicionar os CPFs agora." com `role="alert"` (ruling A9); invalido com 10 digitos ganha a dica "confira o zero à esquerda" (ruling A8: nao completa sozinho, porque aceitaria o CPF de um terceiro).
- `TabelaListaVip` (props `cursoId`, `pessoas`): `ResponsiveTable` (desktop: tabela dentro de `overflow-x-auto`; celular: cards com `mobile-fields` CPF, Tipo, Inscrito, Adicionado em, e o Remover em `mobile-actions`); `ListEmptyState` quando vazia; `Pagination` quando `meta.last_page > 1`, com `router.get(route('treinamentos.gestor.lista-vip', cursoId), { page }, { preserveState: true, preserveScroll: true, only: ['pessoas'] })`; "Remover" abre o `ConfirmDialog` e confirma com `router.delete(route('treinamentos.gestor.lista-vip.pessoas.destroy', { treinamento: cursoId, entrada: linha.id }), { preserveScroll: true })`.
- Trilha: `'Treinamento/Gestao/ListaVip': (props) => [inicio, capacitacoes, detalhes(props), aqui('Lista VIP')]` (a pagina manda `curso.id`).
- Os flashes do servidor ja viram aviso pelo layout: sem toast duplicado nas acoes do router.

Textos de tela:

| Onde | Texto |
|---|---|
| Busca | rotulo "Buscar pessoa"; placeholder "Nome ou CPF de servidor ou cidadão"; curto "Digite ao menos 3 letras ou números."; vazio "Ninguém encontrado. Quem ainda não tem conta entra pelo CPF, em Colar CPFs."; falha "Não foi possível buscar agora." |
| Colar | rotulo "Colar CPFs"; placeholder "Um por linha, ou separados por vírgula, ponto e vírgula ou espaço. Pode colar com máscara."; resultado "N adicionado(s) · M já estava(m) na lista" e, se houver, "CPFs inválidos: a, b, c" |
| Tabela | colunas "Pessoa", "CPF", "Tipo", "Inscrito", "Adicionado em"; sem nome "Sem conta ainda"; "por {nome}" sob a data; vazia "Ninguém na lista ainda" com "Adicione pessoas pela busca ou colando CPFs." |
| Confirmar remover | titulo "Remover da lista VIP"; mensagem "Remover {nome ou 'este CPF'} da lista?"; inscrita: "Esta pessoa já está inscrita no curso e continua inscrita."; senao "Ela deixa de ver o curso enquanto o curso estiver no modo Privativo."; botao "Remover"; variante `danger` |

- [ ] **Step 1: escrever** a pagina, os quatro organismos e a trilha.

- [ ] **Step 2: compilar os SFC**

Run: `CHECA_SFC` em cada um dos 5 `.vue` novos.
Expected: 5 linhas `ok <nome>.vue`.

- [ ] **Step 3: conferir a trilha**

Run: `node --input-type=module -e "const m = await import('file:///C:/Users/x24679188/Documents/Github/NewSDC/.worktrees/lista-vip/SDC/resources/js/Composables/ui/trilhas/treinamento.js'); console.log(m.trilhaTreinamento('Treinamento/Gestao/ListaVip', { curso: { id: 1 } }).map((i) => i.label).join(' > '))"`
Expected: `Início > Capacitações > Detalhes > Lista VIP`

- [ ] **Step 4: conferir as regras do front** nos 5 arquivos novos: nenhum `confirm(` nativo, nenhum `:global(`, nenhum `prefers-color-scheme`, nenhum `<style>` com Tailwind fora de `.vue` (grep sem resultado); o contrato com o backend segue de pe: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/GestaoDaListaVipTest.php tests/Feature/Treinamento/ListaVip/EntradasDaListaVipTest.php"` -> OK.

- [ ] **Step 5: commit unico T10 + T11 + T12** (so depois das tres revisoes; ruling A10)

```bash
git add SDC/app/Modules/Treinamento/Enums/TipoPessoaListaVip.php SDC/app/Modules/Treinamento/Support/ColagemDeCpfs.php SDC/app/Modules/Treinamento/Services/ListaVip SDC/app/Modules/Treinamento/Resources/ListaVipResource.php SDC/app/Modules/Treinamento/Requests/Gestao/ListaVip SDC/app/Modules/Treinamento/Controllers/Gestao/ListaVip SDC/app/Modules/Treinamento/Models/ListaVip.php SDC/routes/modules/treinamento-gestor.php SDC/app/Modules/Treinamento/Controllers/Gestao/ShowController.php SDC/app/Modules/Treinamento/Controllers/Professor/AlunosController.php SDC/app/Modules/Treinamento/Controllers/Professor/ConteudoController.php SDC/app/Modules/Treinamento/Controllers/Professor/CorrecoesController.php SDC/app/Modules/Treinamento/Controllers/Professor/GestaoController.php SDC/app/Modules/Treinamento/Controllers/Professor/Prova/ProvasController.php SDC/resources/js/Components/Organisms/Treinamento/Professor/MenuCurso.vue SDC/resources/js/Pages/Treinamento/Professor/Alunos.vue SDC/resources/js/Pages/Treinamento/Professor/Conteudo.vue SDC/resources/js/Pages/Treinamento/Professor/Correcoes.vue SDC/resources/js/Pages/Treinamento/Professor/Gestao.vue SDC/resources/js/Pages/Treinamento/Professor/Provas.vue SDC/resources/js/Pages/Treinamento/Gestao/Show.vue SDC/resources/js/Pages/Treinamento/Gestao/ListaVip.vue SDC/resources/js/Components/Organisms/Treinamento/ListaVip SDC/resources/js/Composables/ui/trilhas/treinamento.js
git commit -m "✨ feat(treinamento): gestao da lista VIP (rotas, servicos, entradas no menu e na gestao, tela)"
```

### Task 13: Selo de acesso e props do modo nas telas

**Files:**
- Create: `SDC/resources/js/Components/Molecules/Treinamento/SeloAcessoCurso.vue`
- Modify: `M/Resources/TreinamentoResource.php` (:25-27), `M/Resources/TreinamentoListResource.php` (:23-25)
- Modify: `SDC/resources/js/Components/Molecules/Treinamento/CursoEadCard.vue` (:103-110), `SDC/resources/js/Components/Molecules/Treinamento/TreinamentoCard.vue` (:76-83), `SDC/resources/js/Components/Molecules/Treinamento/CursoHero.vue` (selo de modalidade/publicacao, :20-26), `SDC/resources/js/Pages/Treinamento/Portal/Detalhe.vue` (:83-86)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/SeloAcessoTest.php`

(`TreinamentoHeader.vue` ficou sem uso depois do merge do `dev`; `TreinamentoShow.vue` e da T4; Notas 12.)

**Interfaces:**
- Consumes: T1 (coluna e `redecsDeAcesso()`). Em Meus cursos o card le `curso.modo_acesso`, que a T6 poe nos arrays.
- Produces:
  - `TreinamentoResource` e `TreinamentoListResource` (o `PortalTreinamentoListResource` herda): `'modo_acesso' => $this->modo_acesso->value` e `'modo_acesso_label' => $this->modo_acesso->getLabel()`; so o `TreinamentoResource` (item unico) traz tambem `'redec_ids' => $this->redecsDeAcesso->pluck('redec_id')->values()->all()` (na lista seria uma consulta por linha). A T13B usa `modo_acesso` e `redec_ids` no formulario de edicao.
  - Componente `SeloAcessoCurso` com prop `modo` (String): `LISTA_VIP` -> `Badge cor="violet" size="sm"` com `StarIcon` solido (`h-3 w-3`, `aria-hidden`) e "Lista VIP", `title="Só quem está na lista VIP vê este curso"`; `REDECS` -> `Badge cor="blue" size="sm"` "REDECs", `title="Só quem é das REDECs escolhidas vê este curso"`; `ABERTO` -> nada.
- Usos: `CursoEadCard` ao lado do selo de situacao (`curso.modo_acesso`); `TreinamentoCard` na fileira dos badges de tipo/categoria (listagem interna e catalogo do portal); `CursoHero` ao lado do selo de modalidade/publicacao; `Portal/Detalhe.vue` ao lado do badge de tipo (os dois num `div` `flex shrink-0 flex-wrap items-center gap-2`).

- [ ] **Step 1: escrever os testes** (`SeloAcessoTest extends ListaVipTestCase`)
  - `test_detalhe_e_listagem_trazem_o_modo`: gestor; `treinamentos.show` do curso `LISTA_VIP` -> `treinamento.modo_acesso` `LISTA_VIP` e `treinamento.redec_ids` `[]`; do curso `REDECS` [3, 5] -> `redec_ids` `[3, 5]`; `treinamentos.index` com `search` -> item com `modo_acesso` certo e sem `redec_ids`; curso aberto -> `ABERTO`.
  - `test_card_do_catalogo_do_portal_traz_o_modo`: cidadao na lista de curso `LISTA_VIP` e publico CIDADAOS; `portal.treinamento.catalogo` com `categoria=LIVRE` e `search` -> item com `modo_acesso` `LISTA_VIP`.
  - `test_formulario_de_edicao_recebe_o_modo_e_as_redecs`: gestor com `treinamento.cursos.configurar` a mais; `treinamentos.edit` de curso `REDECS` [3] -> `treinamento.modo_acesso` `REDECS` e `treinamento.redec_ids` `[3]`.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/SeloAcessoTest.php"`
Expected: FAILURES (`Property [treinamento.modo_acesso] does not exist`).

- [ ] **Step 3: implementar** os resources, o componente e os usos.

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (3 tests, ...)`; regressao -> linha de base; `php -l` nos 2 resources; `CHECA_SFC` nos 5 `.vue` -> 5 linhas `ok`.

- [ ] **Step 5: commit**

```bash
git add SDC/resources/js/Components/Molecules/Treinamento/SeloAcessoCurso.vue SDC/app/Modules/Treinamento/Resources/TreinamentoResource.php SDC/app/Modules/Treinamento/Resources/TreinamentoListResource.php SDC/resources/js/Components/Molecules/Treinamento/CursoEadCard.vue SDC/resources/js/Components/Molecules/Treinamento/TreinamentoCard.vue SDC/resources/js/Components/Molecules/Treinamento/CursoHero.vue SDC/resources/js/Pages/Treinamento/Portal/Detalhe.vue
git commit -m "✨ feat(treinamento): selo do modo de acesso nos cards e no detalhe do curso"
```

### Task 13B: Secao "Acesso ao curso" no formulario

**Files:**
- Create: `M/Requests/Concerns/ValidaAcessoDoCurso.php`, `M/Services/Acesso/AcessoDoCursoService.php`, `SDC/resources/js/Components/Molecules/Treinamento/AcessoAoCursoField.vue`
- Modify: `M/Requests/StoreTreinamentoRequest.php` (:45 e `rules()`), `M/Requests/UpdateTreinamentoRequest.php` (:53 e `rules()`), `M/Controllers/TreinamentoStoreController.php`, `M/Controllers/TreinamentoUpdateController.php`, `M/Controllers/TreinamentoCreateController.php` (:26-38), `M/Controllers/TreinamentoEditController.php` (:25-40)
- Modify: `SDC/resources/js/Templates/Treinamento/TreinamentoCreateTemplate.vue` (sob o select do Publico :143-150), `SDC/resources/js/Templates/Treinamento/TreinamentoEditTemplate.vue` (:143-150; vale para qualquer tipo de curso)
- Test: `SDC/tests/Feature/Treinamento/ListaVip/AcessoNoFormularioTest.php`

**Interfaces:**
- Consumes: T1 (`ModoAcesso`, `redecsDeAcesso()`), T10 (`ColagemDeCpfs::analisar`, `ListaVipComandos::adicionarCpfs`), T13 (`modo_acesso` e `redec_ids` no `TreinamentoResource`), `RedecService::{ids, toSelectOptions}`, `HistoricoDoCursoService::registrar()`, `ConexaoTreinamento::transacao()`.
- Produces:
  - Trait `ValidaAcessoDoCurso` (usada pelos dois Requests; DRY): `regrasDeAcesso(bool $obrigatorio): array` com `modo_acesso` (`required` no Store, `sometimes|required` no Update, `new Enum(ModoAcesso::class)`), `redecs` (`Rule::requiredIf` modo `REDECS`, array, min:1, mensagem "Escolha ao menos uma REDEC."), `redecs.*` (integer, `Rule::in(RedecService::ids())`) e `cpfs_lista_vip` (nullable string max:20000; quando o modo e `LISTA_VIP`, um CPF invalido na colagem reprova o formulario com "CPFs inválidos: a, b, c", por `ColagemDeCpfs::analisar`: nada some calado); `dadosDoCurso(): array` (o validado SEM as tres chaves de acesso: sao elas que nao vao para `Treinamento::create/update`); `acessoDoCurso(): ?array` (`{modo: ModoAcesso, redecs: list<int>, cpfs: ?string}`, null quando `modo_acesso` nao veio).
  - `AcessoDoCursoService::definir(Treinamento $curso, ModoAcesso $modo, array $redecIds, ?string $cpfs, ?User $autor): array` (`{adicionados, ja_estavam}`), numa transacao: `forceFill(['modo_acesso' => ...])->save()`; troca as linhas de `treinamento_redecs` pelas REDECs dadas quando o modo e `REDECS` e apaga todas nos outros modos (ruling: a lista VIP NAO e apagada ao sair do modo `LISTA_VIP`, fica guardada); com modo `LISTA_VIP` e `$cpfs` nao vazio, `ListaVipComandos::adicionarCpfs(ColagemDeCpfs::analisar($cpfs)['validos'])`; registra em `HistoricoDoCursoService` (`TipoEventoCurso::CURSO_ATUALIZADO`, "Acesso ao curso alterado para {label}.") quando o modo ou as REDECs mudaram; `AvisoDeCursos::avisarCursos()` ao final.
  - Store: `ConexaoTreinamento::transacao(fn () => create($request->dadosDoCurso()) + definir(...))`; flash `success` de hoje e, quando colou CPFs, `info` "Lista VIP: N adicionado(s), M já estava(m)." Update: `update($id, $request->dadosDoCurso())` e `definir(...)` so quando `acessoDoCurso()` nao e null.
  - Create/Edit controllers: props `modoOptions` (`ModoAcesso::toSelectArray()`), `redecOptions` (`RedecService::toSelectOptions()`); Edit ainda manda `lista_vip_total` (`$treinamento->listaVip()->count()`, fora do `TreinamentoService` que e da T4).
  - `AcessoAoCursoField.vue` (props `modelValue` `{modo_acesso, redecs, cpfs_lista_vip}`, `modoOptions`, `redecOptions`, `errors`, `listaVipUrl` e `listaVipTotal` so na edicao): secao "Acesso ao curso" com `RadioGroup` dos tres modos ("Aberto ao público do curso", "Só algumas REDECs", "Privativo (lista VIP)"); ajuda do modo escolhido ("Quem vê o curso segue o Público acima." / "Só vê o curso quem é do Público escolhido e está nas REDECs marcadas. Servidores da CEDEC central veem todos." / "Só as pessoas da lista VIP veem o curso e podem se inscrever; o Público deixa de importar."); no modo REDECs, grade de caixas de selecao (`Components/Checkbox.vue`, uma por REDEC, rotulo `label`; nao ha multi-select pronto) com erro `redecs`; no modo Privativo, `FormTextarea` "Colar CPFs" (opcional, mesmas regras da colagem da tela) com o erro `cpfs_lista_vip` e, na edicao, o link "Gerenciar a lista VIP ({N} pessoas)" -> `listaVipUrl`. Os dois templates usam o campo e enviam `modo_acesso`, `redecs` e `cpfs_lista_vip` no `form`; a ajuda antiga sob o select do Publico (que so existia para a chave) nao entra.

- [ ] **Step 1: escrever os testes** (`AcessoNoFormularioTest extends ListaVipTestCase`; payload minimo como o dos testes de store existentes: curso do catalogo ativo, `titulo`, `carga_horaria`, `categoria`, `tipo`, `publico_alvo`)
  - `test_cria_curso_de_qualquer_tipo_nas_redecs_escolhidas`: `#[DataProvider]` PRESENCIAL, ONLINE, EAD: POST `treinamentos.store` com `modo_acesso` `REDECS` e `redecs` `[3, 5]` -> curso com o modo e `redecsDeAcesso()->pluck('redec_id')` `[3, 5]`.
  - `test_cria_curso_privativo_com_cpfs_colados`: `LISTA_VIP` com 2 CPFs validos (um com mascara) -> 2 linhas em `lista_vip` com `adicionado_por` do gestor e flash `info`.
  - `test_cpf_invalido_na_colagem_barra_o_salvamento` [Review Focus 3]: `LISTA_VIP` com um CPF valido e `52998224724` -> erro de validacao `cpfs_lista_vip` contendo o invalido; nenhum curso criado.
  - `test_redecs_exige_ao_menos_uma_e_valida_os_ids`: `REDECS` sem `redecs` -> erro `redecs`; `redecs` `[999]` -> erro `redecs.0`.
  - `test_modo_e_obrigatorio_na_criacao_e_so_aceita_o_enum`: sem `modo_acesso` e com `OUTRO` -> erro `modo_acesso`.
  - `test_edicao_troca_modo_e_redecs`: curso `REDECS` [3] -> PUT `treinamentos.update` com `REDECS` [5, 7] -> `[5, 7]` e uma linha de historico "Acesso ao curso"; depois `ABERTO` -> sem REDECs, e a lista VIP existente continua la.
  - `test_edicao_para_privativo_adiciona_cpfs_sem_duplicar`: curso com 1 CPF na lista; PUT `LISTA_VIP` colando o mesmo CPF e outro -> 2 linhas.
  - `test_formulario_recebe_modos_redecs_e_total`: `treinamentos.create` e `treinamentos.edit` trazem `modoOptions` (3 itens) e `redecOptions` (19); a edicao traz `lista_vip_total`.

- [ ] **Step 2: ver falhar**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento/ListaVip/AcessoNoFormularioTest.php"`
Expected: FAILURES (`modo_acesso` ignorado; props ausentes).

- [ ] **Step 3: implementar.**

- [ ] **Step 4: ver passar**

Run: o teste -> `OK (10 tests, ...)` (o provider conta 3); regressao -> linha de base (os testes de store/update existentes mandam sem `modo_acesso`: o Store passa a exigi-lo, entao ajustar so se algum deles quebrar e avisar o orquestrador, porque sao testes que ja existiam); `php -l` nos 7 arquivos PHP; `CHECA_SFC` nos 3 `.vue` -> 3 linhas `ok`.

- [ ] **Step 5: commit**

```bash
git add SDC/app/Modules/Treinamento/Requests/Concerns/ValidaAcessoDoCurso.php SDC/app/Modules/Treinamento/Services/Acesso/AcessoDoCursoService.php SDC/app/Modules/Treinamento/Requests/StoreTreinamentoRequest.php SDC/app/Modules/Treinamento/Requests/UpdateTreinamentoRequest.php SDC/app/Modules/Treinamento/Controllers/TreinamentoStoreController.php SDC/app/Modules/Treinamento/Controllers/TreinamentoUpdateController.php SDC/app/Modules/Treinamento/Controllers/TreinamentoCreateController.php SDC/app/Modules/Treinamento/Controllers/TreinamentoEditController.php SDC/resources/js/Components/Molecules/Treinamento/AcessoAoCursoField.vue SDC/resources/js/Templates/Treinamento/TreinamentoCreateTemplate.vue SDC/resources/js/Templates/Treinamento/TreinamentoEditTemplate.vue
git commit -m "✨ feat(treinamento): secao Acesso ao curso no formulario (aberto, REDECs ou lista VIP)"
```

### Task 14: Fechamento

**Files:**
- Modify (so se ficar sem uso): `SDC/app/Modules/Treinamento/Enums/PublicoAlvo.php` (`aceita()`)

**Interfaces:**
- Consumes: todas as tarefas.
- Produces: branch pronta para o build da imagem.

- [ ] **Step 1: codigo morto**

Run: `grep -rn -- "->aceita(" SDC/app/Modules/Treinamento SDC/routes SDC/tests` (restrito ao modulo Treinamento: `Modules/Integracao/Http/Middleware/DesviaParaCaixaDeEntrada.php:80` e `:116` tem outro `aceita()` e daria falso positivo; ruling A18)
Expected: se so sobrar a definicao em `PublicoAlvo.php`, remover `aceita()` e commitar (`git add SDC/app/Modules/Treinamento/Enums/PublicoAlvo.php` + `git commit -m "🔥 remove(treinamento): PublicoAlvo::aceita sem uso depois da regra de visibilidade"`). Se ainda houver uso, nada a fazer.

- [ ] **Step 2: suite inteira**

Run: `RODAR "php vendor/bin/phpunit tests/Feature/Treinamento"`
Expected: `Errors: 4` (so `CapacitacoesDemoSeederTest`), nenhuma `Failure`; `Tests` = 55 + os da pasta `ListaVip` cerca de 105 testes, conforme os casos dos `DataProvider`: T1 8, T2 6, T2A 6, T3 10, T4 8, T5 7, T6 6, T7 12, T8 7, T9 5, T10 9 mais os casos extras do provider, T11 6, T13 3, T13B 10.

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
- [ ] No `sdc_treinamento` do lider: `DELETE FROM migrations WHERE migration = '2026_11_05_210000_create_treinamento_schemas_tables';` e rodar `php artisan migrate --database=pgsql_treinamento --path=database/migrations/treinamento --force` num container avulso da imagem NOVA (a MIG nova so existe nela), com o `.env` do homolog. Isso vem ANTES de subir o codigo: o codigo novo le `modo_acesso`; o antigo ignora a coluna e as tabelas novas.
- [ ] Conferir no lider: `modo_acesso` existe com padrao `'ABERTO'` e o CHECK `treinamentos_modo_acesso_check`, `treinamento.lista_vip` e `treinamento.treinamento_redecs` existem, e `SELECT count(*) FROM treinamento.treinamentos WHERE modo_acesso <> 'ABERTO'` = 0.
- [ ] Deploy rolling: uma replica de app por vez atras do Caddy 8090 (`app-homolog-8098`, depois `app-homolog-8099`), mais os servicos que rodam o mesmo codigo (`queue`, `queue_medalhao`, `queue_ranking`, `scheduler`); ao recriar, manter o override de e-mail do homolog. `/health` 200 em cada replica e `php artisan route:list --name=lista-vip` com as 5 rotas.
- [ ] Conferencia manual no navegador, sem POST de teste (o homolog envia e-mail real): o formulario de criar e o de editar mostram "Acesso ao curso" em qualquer tipo de curso; gestor ve "Lista VIP" no menu de um curso EAD e o botao "Lista VIP" na gestao de um curso presencial; a tela abre em 375px e 840px sem rolagem lateral (`document.documentElement.scrollWidth - document.documentElement.clientWidth === 0`), no tema claro e no escuro.
- [ ] Rollback: voltar a imagem anterior. Colunas e tabelas novas sao aditivas e podem ficar.

---

## Autorrevisao

1. **Cobertura do spec (inclusive a "Ampliação aprovada").**
   - Dados (`modo_acesso`, `treinamento_redecs`, `lista_vip`, na MIG idempotente) -> T1.
   - Regra unica: `ABERTO`/`REDECS`/`LISTA_VIP`, servidor de verdade (`PublicoAlvo::de`), clausula REDEC, CEDEC central ve tudo de REDEC, cidadao sem municipio nao ve, quem ja esta inscrito, gestao so levanta restricoes (ruling A1), 404 -> T3; REDEC da pessoa sem JOIN entre bancos -> T2A.
   - Pontos de leitura: Meus cursos e card de versao -> T6; `TreinamentoService`, show, capa SDC, divulgacao e botao Inscrever-se -> T4; capa e catalogo do portal -> T5; inscricao (dois controllers, service, `aprovaInscricaoNaHora` so na `LISTA_VIP`, POST de atualizar com 404) -> T7; helpers de CPF e CPF com digito -> T2 (usados nas T10 e T13B).
   - Quem ja esta inscrito nao perde acesso -> clausula (b) da T3 em todos os pontos e T8 (sala, avaliacao, video).
   - Tela da lista fora da area do professor, para qualquer tipo, sob `gestor.acessar`, com busca por `PadraoBusca`, colagem com data e autor, `errors.pessoa` visivel -> T10 e T12; entradas no menu do EAD e na gestao dos demais tipos -> T11.
   - Modo escolhido no formulario (aberto / REDECs com selecao multipla / privativo com "Colar CPFs") em criar e editar, para qualquer tipo -> T13B; selo e props -> T13.
   - Nova versao copia modo, REDECs e lista em lote, e o aviso respeita a regra -> T9.
   - Secao 8 do spec (testes): cada frase tem teste nas T3 a T10 e T13B.
   - Anti-objetivos: vazamento -> T3 a T9; inscrito mantem acesso -> T8; CPF completo nunca sai (tabela e busca mascaram; adicionar usa tipo + id, nao CPF) -> T10.
2. **Passos.** Todo passo de teste tem nome e asserts com os valores do spec; todo passo de codigo tem arquivo e assinatura; corpo so onde a assinatura nao decide (DDL, regra, rotas, teste da colagem). Sem "tratar casos de borda" solto. O passo de reaplicar a MIG saiu de todas as tarefas (so a T1, na onda 1, por excecao registrada; as demais ondas usam a linha "orquestrador reaplica a MIG" da tabela).
3. **Tipos e nomes.** Conferidos entre tarefas: `ModoAcesso`, `Treinamento::{modo_acesso, listaVip, redecsDeAcesso}`, `TreinamentoRedec`, `visivelPara`, `VisibilidadeDoCurso::{podeVer, exigir, restringir, gerenciaTudo}`, `PublicoAlvo::de`, `RedecDaPessoa::{redecId, ehCedecCentral}`, `PessoaPorCpf::{somenteDigitos, cpfDe, identidades, mascarar}`, `CpfValido::valido`, `StatusInscricao::valoresAtivos`, `ListaVip::{servidor, cidadao, adicionadoPor, tipoDePessoa, inscritoNoCurso}`, `ColagemDeCpfs::analisar`, `ListaVipConsulta::{resumo, pagina, buscarPessoas}`, `ListaVipComandos::{adicionarConta, adicionarCpfs, colarCpfs, remover}`, `AcessoDoCursoService::definir`, `TipoPessoaListaVip`, props `lista_vip` (pagina) e `listaVip` (menu), `modo_acesso`/`redec_ids`/`publico_do_usuario`, rotas `treinamentos.gestor.lista-vip[.busca|.pessoas.store|.pessoas.destroy|.colar]`, helpers de teste `definirModo`, `municipioDaRedec`, `servidorNaRedec`, `servidorCentral`, `servidorComCargoCidadao`.
4. **Review Focus.** Os 5 itens tem teste na tarefa dona (1: T3, T6, T7; 2: T2A, T3, T4, T5, T6; 3: T10 e T13B; 4: T4, T5, T6, T9; 5: T10). Outras entradas ja cobertas nas proprias tarefas: duas contas no mesmo CPF e cidadao excluido (T10), professor sem `gestor.acessar` na tela (T10), tela para qualquer tipo de curso (T10), corrida na colagem (`insertOrIgnore`, T10), 404 x 403 na sala (T8), publico trocado e REDEC trocada (T8), curso `ABERTO` inalterado (T5, T7), lista preservada ao sair do modo privativo (T13B).
5. **Proporcao.** Os blocos de codigo sao so DDL, rotas, a regra da T3 e o teste da colagem; o resto e assinatura, nome de teste e assercao.
