# Treinamento: Lista VIP das capacitacoes

Data: 2026-11-24. Modulo: Treinamento do NewSDC.

Status: desenho aprovado pelo usuario, ja revisado por um construtor. Plano de implementacao: `docs/superpowers/plans/2026-11-24-treinamento-lista-vip.md`.

Codigo de referencia: worktree `.worktrees/lista-vip` (branch `feat/treinamento-lista-vip`, criada a partir do `dev`). As referencias arquivo:linha abaixo foram conferidas nela.

Abreviacoes:

- **M** = `SDC/app/Modules/Treinamento/`
- **MIG** = `SDC/database/migrations/treinamento/2026_11_05_210000_create_treinamento_schemas_tables.php`

Textos de tela aparecem entre aspas, com acento (como vao para a tela).

## 1. Intencao e porque

A plataforma de capacitacoes vai abrigar varios tipos de curso, e cada um precisa aparecer so para quem deve ve-lo.

Hoje o "Publico" de uma turma (`treinamentos.publico_alvo`) tem dois valores, `SERVIDORES` e `CIDADAOS`, decididos so pelo tipo da conta (`User` do banco `sdc` ou `Cidadao` do banco `sdc_treinamento`). Nao ha como oferecer um curso so para pessoas escolhidas.

Esta entrega cria a **Lista VIP**: o gestor escolhe pessoas (servidores e/ou cidadaos) e, com a lista ligada, so elas veem o curso e podem se inscrever. E a primeira de outras restricoes (REDEC vem depois).

## 2. Objetivos

- Gestor liga/desliga "Só a lista VIP vê este curso" por turma (registro de `treinamentos`).
- Gestor adiciona pessoas por busca (nome ou CPF, servidores e cidadaos juntos) ou colando uma lista de CPFs; remove pessoas.
- Com a lista ligada, quem nao esta nela nao ve o curso em lugar nenhum: Meus cursos do servidor, portal do cidadao (catalogo e detalhe), listagem e detalhe internos (`/treinamentos` e `/treinamentos/{id}`), capa do curso, e nao consegue se inscrever.
- Quem esta na lista ve o curso no lugar de sempre (servidor no SDC, cidadao no portal) e **se inscreve sozinho** (decisao do usuario); a inscricao e aprovada na hora (estar na lista ja e o aval do gestor).
- Pessoa sem conta pode entrar na lista pelo CPF; quando criar a conta (servidor ou cidadao) com aquele CPF, passa a ver o curso.

### Nao objetivos (desta entrega)

- Restricao por REDEC e a opcao "Servidores e cidadaos" (proximas entregas).
- Fazer a listagem interna passar a respeitar o publico `SERVIDORES`/`CIDADAOS` (hoje quem tem `treinamento.cursos.view` ve todos os cursos). Aqui a listagem interna so passa a esconder curso VIP de quem nao esta na lista.
- Inscrever automaticamente quem esta na lista (decisao do usuario: so passa a ver).
- E-mail avisando quem foi incluido (pode vir depois; o homolog envia e-mail REAL).
- Importar planilha (colar CPFs cobre).

### Anti-objetivos (seria fracasso mesmo funcionando)

- Curso VIP vazar para quem nao esta na lista em qualquer tela ou rota (lista, detalhe, capa, portal, busca, inscricao por POST direto).
- Tirar alguem da lista (ou desligar a lista) derrubar o acesso de quem ja esta inscrito.
- Expor CPF completo de terceiros onde nao precisa.

## 3. Restricoes

- Laravel 12 + Octane/Swoole, Inertia + Vue 3 + Tailwind (`darkMode: 'class'`), PostgreSQL.
- Dois bancos: `sdc` (`users`, orgaos) e `sdc_treinamento` (schema `treinamento` e `cadastro.cidadaos`). **Sem JOIN entre bancos**: resolver ids/CPFs antes, como o painel faz.
- Migration: tudo na migration principal MIG (regra do projeto: nao criar migration nova), com os helpers `exec()`, `indices()`, `chaveEstrangeira()` que ela ja usa; `down()` dropa o que for novo.
- Codigo: sem emoji; comentarios pt-BR sem acento; textos de tela com acento; DRY/SOLID (Request valida, Controller delega, Service tem a regra); Tailwind so em `.vue`; dark mode por classe; nenhuma pagina rola de lado em 375/840px.
- Testes criados no trabalho NAO entram no commit.
- CPF: `cadastro.cidadaos.cpf` e `varchar(11)` so digitos (MIG:109); `users.cpf` existe (fillable). `M/Services/RegraDeReinscricaoService.php` ja tem `cpfDe($pessoa)`, `somenteDigitos()` e `identidadesDoCpf($cpf)`, que acham `User` e `Cidadao` pelo CPF sem JOIN.

## 4. Abordagens consideradas

- **A) Lista por CPF numa tabela nova + flag na turma + UMA regra de visibilidade usada em todos os pontos. ESCOLHIDA.** Vale para servidor e cidadao, aceita quem ainda nao tem conta, e o CPF e o identificador comum dos dois bancos.
- B) Lista por conta (`inscrito_type`/`inscrito_id`, como `inscricoes`). Descartada: nao inclui quem ainda nao tem conta e o `User` mora em outro banco.
- C) Reaproveitar `liberacoes_inscricao` (CPF + curso). Descartada: e a liberacao do bloqueio de reinscricao, outra regra.

## 5. Desenho

### 5.1 Dados (MIG)

- `treinamento.treinamentos`: `acesso_lista_vip boolean NOT NULL DEFAULT false`.
- `treinamento.lista_vip`: `id bigserial`, `treinamento_id bigint NOT NULL` (FK `treinamentos` ON DELETE CASCADE), `cpf varchar(11) NOT NULL` (so digitos), `adicionado_por bigint NULL` (`users.id` do `sdc`, sem FK), `created_at`/`updated_at`; `UNIQUE (treinamento_id, cpf)`; indice em `cpf`.
- Model `ListaVip` (ou similar) e relacao no `Treinamento`.

### 5.2 Regra unica de visibilidade

Classe de suporte em `M/Support` (ex.: `VisibilidadeDoCurso`). `podeVer(treinamento, pessoa)` e o escopo de query equivalente valem, nesta ordem:

- **a)** quem gerencia ve tudo: permissao `treinamento.gestor.acessar` ou `treinamento.cursos.edit`, OU professor designado daquele curso (`treinamento_professores` / middleware `LecionaCurso`; ele precisa ver o curso para dar aula);
- **b)** quem ja tem inscricao ativa no curso (pendente ou aprovada, nao cancelada/reprovada) continua vendo (ver 5.3);
- **c)** curso com `acesso_lista_vip = false`: regra de hoje, sem mudanca;
- **d)** curso com `acesso_lista_vip = true`: so quem tem o CPF na `lista_vip` daquele treinamento, seja `User` ou `Cidadao`; o `publico_alvo` deixa de importar (cada um ve o curso na sua area: servidor no SDC, cidadao no portal).

Complementos:

- `lista_vip` e `inscricoes` moram no MESMO banco dos treinamentos (`sdc_treinamento`): o escopo e `whereExists` simples, sem resolver nada antes. O CPF da pessoa logada vem de `$user->cpf` / `$cidadao->cpf`. Cidadao excluido (soft delete) nao conta.
- Fora da regra, a resposta e **404** (nao revela que o curso existe), tanto em leitura quanto em POST de inscricao.

Pontos de aplicacao (conferidos pelo revisor):

- Leitura:
  - `M/Controllers/Aluno/MeusCursosController.php:292-302` (disponiveis do servidor: curso VIP de EAD aparece para o servidor da lista mesmo com `publico_alvo` `CIDADAOS`);
  - `M/Services/TreinamentoService.php`: `list()` :19-44, contadores :132-135 e `export` :141 (listagem interna para quem nao gerencia);
  - `M/Controllers/TreinamentoShowController.php` (logo apos o `findById` da :34);
  - `M/Controllers/CapaController.php:17-20` (capa no SDC, hoje sem checagem: acrescimo);
  - `M/Controllers/Portal/CapaController.php:25-30`;
  - `M/Controllers/Portal/CatalogoController.php:36` e `:68-73` (catalogo e detalhe do portal);
  - `M/Controllers/TreinamentoDivulgacaoImagemController.php:23` (imagem publica de divulgacao: curso VIP responde 404).
- Inscricao:
  - `M/Controllers/InscricaoSelfStoreController.php:26` (servidor) e `M/Controllers/Portal/InscricaoController.php:22-25` (cidadao; hoje busca por slug so com `publicado()`) fazem a checagem na busca (404);
  - `M/Services/InscricaoService.php:82-84` repete a regra como garantia para os dois lados.
- Busca global do topo (Ctrl K): o revisor nao achou busca de treinamentos; fica fora.

Inscricao: `M/Models/Treinamento.php` `aprovaInscricaoNaHora()` (hoje LIVRE ou `inscricao_aprovacao_automatica`, :216) passa a aprovar na hora tambem quando `acesso_lista_vip = true`. Isso so substitui a aprovacao manual: o bloqueio de reinscricao (`RegraDeReinscricaoService` + `liberacoes_inscricao`), as vagas e as demais regras do `InscricaoService` continuam valendo.

CPF: os helpers `cpfDe`/`somenteDigitos`/`identidadesDoCpf` sao private em `M/Services/RegraDeReinscricaoService.php` (:131, :139, :144); extrair para um suporte compartilhado (ex.: `M/Support/PessoaPorCpf`) e fazer a `RegraDeReinscricaoService` usa-lo (DRY, sem mudar o comportamento dela). CPF digitado/colado e validado com digito verificador (reaproveitar regra de CPF existente no projeto, se houver).

### 5.3 Quem ja esta inscrito nao perde acesso

- A clausula (b) de 5.2 vale em TODOS os pontos de leitura (detalhe, capa, Meus cursos, portal), nao so na sala.
- `M/Support/InscricaoDoAluno.php:27` (sala) e `:51` (avaliacao) e `M/Services/Video/AutorizacaoVideoService.php:236` hoje reconferem o `publico_alvo` a cada acesso (mudar o publico derruba a sala com 404). Com inscricao ativa, o acesso nao reconfere publico nem lista. Vale para sair da lista, desligar a lista e mudar o publico (corrige tambem o caso de hoje, sem VIP).
- Formulario do curso: com a lista ligada, o campo Publico continua editavel, com a ajuda "Com a Lista VIP ligada, quem decide é a lista."

### 5.4 Telas

- Menu do curso (`SDC/resources/js/Components/Organisms/Treinamento/Professor/MenuCurso.vue`): no grupo "Gestão da turma", item "Lista VIP" (mesma condicao do item "Gestão": `can('treinamento.gestor.acessar')`), com contador de pessoas no badge do item. No bloco "Situação do curso", quando a lista estiver ligada: linha "Acesso: só a lista VIP (N pessoas)".
- Pagina nova "Lista VIP" (no padrao das paginas do professor/gestao: Layout, PageHeader/menu do curso, componentes existentes):
  - chave "Só a lista VIP vê este curso" (liga/desliga com confirmacao; ao ligar com lista vazia, avisar que ninguem vera o curso);
  - busca unica de pessoas por nome ou CPF, servidores (`users`) e cidadaos (`cadastro.cidadaos`), resultado com selo "Servidor"/"Cidadão";
  - "Colar CPFs": textarea aceitando quebra de linha, virgula, ponto e virgula, espacos e mascara; valida digitos do CPF; responde quantos entraram, quantos ja estavam e quais eram invalidos;
  - tabela: nome (ou "Sem conta ainda"), CPF mascarado (ex.: `***.456.789-**`), tipo (Servidor/Cidadão/Sem conta), inscrito sim/nao, adicionado em e por quem, acao Remover (confirmacao no ConfirmDialog do projeto, nunca `confirm()` nativo; avisar quando a pessoa ja esta inscrita: "continua inscrita");
  - estado vazio; responsivo (tabela vira bloco no mobile, regra do projeto).
- Para a pessoa da lista: selo "Lista VIP" no card/detalhe do curso (SDC e portal), para ela entender por que ve o curso.

### 5.5 Rotas e permissao

- Rotas sob `treinamentos.professor.*` do curso (GET pagina, POST adicionar uma pessoa, POST colar CPFs, DELETE remover, PATCH ligar/desligar, GET busca de pessoas), protegidas por `treinamento.gestor.acessar`. Sem permissao nova.
- Busca de servidores: reaproveitar o que o `ProfessorCandidatosController` ja faz; busca de cidadaos: nova, por nome ou CPF, paginada/limitada.

### 5.6 Nova versao

- `M/Services/Versoes/NovaVersaoDoCursoService.php` copia `acesso_lista_vip` e a lista para a nova versao.

## 6. Decisoes

- **Do usuario:** Lista VIP no menu do curso, na parte de gestao; pessoa da lista so passa a ver e se inscreve sozinha; vale para servidores e cidadaos.
- **Propostas aceitas sem objecao:** lista por CPF; aprovacao na hora; lista ligada fecha o curso em todo lugar; gestor/admin veem tudo; sair da lista nao derruba inscricao; quem cuida da lista e quem ve o item "Gestão".
- **Chamadas do autor (o construtor pode ajustar detalhes):** CPF mascarado na tabela; colar CPFs; selo "Lista VIP" para a pessoa; nova versao copia a lista; vagas continuam valendo; sem permissao nova.
- **Chamadas do autor depois da revisao:** fora da regra a resposta e 404 (nao revela o curso); professor designado ve o curso VIP; quem tem inscricao ativa continua vendo o curso em todo lugar; a aprovacao na hora nao fura bloqueio de reinscricao nem vagas; imagem publica de divulgacao de curso VIP responde 404; helpers de CPF extraidos para suporte compartilhado; CPF validado com digito verificador; cidadao excluido nao conta; campo Publico segue editavel com ajuda quando a lista esta ligada.

## 7. Fica com o construtor

Nomes de classes, rotas e componentes; paginacao da tabela; texto exato das mensagens; limite de resultados da busca.

## 8. Testes (nao entram no commit)

Feature: para cada ponto de 5.2, curso VIP visivel para quem esta na lista (servidor e cidadao) e invisivel para quem nao esta; gestor ve tudo; inscricao por POST direto recusada fora da lista e aprovada na hora dentro; CPF sem conta passa a ver depois de criar a conta; remover da lista e desligar a lista mantem sala/avaliacao/video de quem ja esta inscrito; nova versao copia a lista; colar CPFs separa validos, repetidos e invalidos.

## Correcoes desta transcricao

Nenhuma decisao nova. So ajustes conferidos no codigo:

- Versao do framework: Laravel 12 (`SDC/composer.json`, `laravel/framework ^12.0`), nao 11.
- Contadores da listagem interna: `TreinamentoService::getStatistics()` conta nas linhas :132-135 (o total esta na :132), nao :133-135.
- Codigo de referencia: o desenho citava a worktree `escopo-f1`; as demais referencias arquivo:linha foram conferidas na worktree `lista-vip` e batem.

## Ampliação aprovada pelo usuário (2026-11-24, depois do desenho inicial)

Prevalece sobre as seções anteriores no que conflitar.

### Modo de acesso do curso (substitui a chave liga/desliga da lista)
- Cada turma (`treinamentos`) tem um **modo de acesso** exclusivo, um por vez:
  - `ABERTO` (padrão): a regra de público de hoje.
  - `REDECS`: só as REDECs escolhidas, respeitando o público do curso (ex.: "Servidores + 3ª REDEC" = servidores lotados na 3ª).
  - `LISTA_VIP` (privativo): só os CPFs da lista; o público deixa de importar.
- Escolhido no formulário de **criar e editar** o curso, seção "Acesso ao curso", para **qualquer tipo** de curso (presencial, semipresencial, EAD, eventos). No modo `REDECS`, seleção múltipla de REDECs (ao menos uma). No modo `LISTA_VIP`, campo opcional "Colar CPFs" (mesmas regras da colagem da tela da lista), ao criar e ao editar.
- A tela "Lista VIP" (gestão completa: buscar, adicionar, colar, remover, ver inscrição) abre para **qualquer tipo** de curso, com rotas fora da área do professor (que é só EAD), protegidas por `treinamento.gestor.acessar`. No EAD aparece também no menu do curso (Gestão da turma); no presencial e nos eventos, na página de gestão do curso. Isso remove a limitação "só EAD" do plano.

### Servidor de verdade
- Público `SERVIDORES` = conta do SDC (User) **sem** o cargo `citizen`. Quem tem o cargo `citizen` é tratado como público `CIDADAOS`: no "Meus cursos" do SDC vê os cursos de público Cidadãos e não os de Servidores; a inscrição segue o mesmo critério.

### Restrição por REDEC
- REDEC da pessoa:
  - servidor: pela lotação (resolvedor oficial `App\Support\Perfil\OrgaoDeLotacao`, município do órgão → `cedec_municipio.redec_id`);
  - cidadão: pelo município do cadastro → REDEC.
  - Sem JOIN entre `sdc` e `sdc_treinamento`: resolver ids antes, como o painel faz.
- Servidor da **CEDEC central** (lotação estadual, sem REDEC) **vê todos** os cursos restritos por REDEC.
- Cidadão **sem município** (contas antigas) **não vê** cursos restritos por REDEC.
- Valem também aqui: quem já tem inscrição ativa continua vendo; quem gerencia vê tudo; fora da regra a resposta é 404.

### Dados
- `treinamentos.modo_acesso varchar(12) NOT NULL DEFAULT 'ABERTO'`, CHECK (`'ABERTO'`, `'REDECS'`, `'LISTA_VIP'`), no lugar de `acesso_lista_vip`.
- `treinamento.treinamento_redecs`: `treinamento_id` (FK para treinamentos, ON DELETE CASCADE) e `redec_id` (número da REDEC, `dec_redecs.id` no banco sdc, sem FK), chave primária composta.
- Nova versão do curso copia o modo, as REDECs e a lista.
