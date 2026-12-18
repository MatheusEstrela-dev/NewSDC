# Comandos do Justfile

Todos rodam da pasta `SDC/`, onde fica o `Justfile`. Não existe Makefile.

`just` lista os comandos com uma linha sobre o que cada um faz; `[VM]` marca os que só rodam na VM de produção e `APAGA`, os que perdem dados. `just menu` abre um menu numerado. Esta página é conferida contra o Justfile por `just test-just`: receita nova sem linha aqui faz o teste falhar.

## Primeira vez

Você precisa de Docker com Compose v2.24 ou mais novo, de [just](https://just.systems) e, de preferência, de Node ou Bun. Sem os dois últimos, os assets são gerados em container.

```bash
cd SDC
just setup
```

O `setup` cria o `docker/.env` com chaves novas, builda a imagem, gera os assets, sobe a stack, espera o app ficar pronto e cria os dados iniciais. Na primeira vez leva de 10 a 30 minutos, conforme a internet. No fim, abra <http://localhost:8000>.

Se algo não subir, veja `just logs-app`. As mensagens mais comuns estão no fim desta página.

## Qual ambiente é qual

| Ambiente | Arquivo | Receitas | Endereço |
|---|---|---|---|
| Dev | `docker/compose.dev.yml` | `dev*` e todas as de banco, artisan, shell e logs | <http://localhost:8000> |
| Homolog local | `docker/compose.homolog.yml` | `homolog*` | <http://localhost:8090> |
| Homolog com Postgres em alta disponibilidade | o anterior + `docker/compose.homolog-ha.yml` | `homolog-ha*` | <http://localhost:8090> |
| Produção | `docker/jenkins/stack.data.onpremise.yml` e `stack.app.onpremise.yml` | `prod-*`, só na VM | |
| CI | `docker/jenkins/docker-compose.jenkins.yml` | `jenkins-*`, só na VM | |
| Monitoramento antigo | `docker/docker-compose.yml` | `monitor*` | <http://localhost:13000> |

No dev o código entra por montagem: salvou, vale. No homolog o código vem da imagem: depois de mudar algo, rode `just homolog-build` e `just homolog`.

## Desenvolvimento

| Comando | O que faz |
|---|---|
| `just setup` | Primeira vez, do zero até a tela de login |
| `just dev` | Sobe a stack: app, banco, Redis, filas, scheduler, Reverb e Mailhog |
| `just dev-minimal` | Só app, banco e Redis |
| `just dev-build` | Refaz a imagem e recria a stack. Use quando mudar o Dockerfile ou o `composer.lock` |
| `just dev-ps` | Status dos containers |
| `just dev-logs` | Logs de tudo |
| `just dev-down` | Para a stack e mantém os dados |
| `just reset` | Apaga os dados do dev e refaz o `setup` |

## Homolog local

| Comando | O que faz |
|---|---|
| `just homolog-build` | Builda as imagens. Obrigatório antes da primeira subida |
| `just homolog` | Sobe os containers essenciais, com 2 réplicas do app. `just homolog 3` sobe com 3; vai até 8 |
| `just homolog-tudo` | Sobe o homolog inteiro: essenciais, réplicas do banco, PgBouncer, Power BI e integração. Precisa de uns 12 GB livres |
| `just homolog-ha-build` | Builda as imagens da versão com Patroni |
| `just homolog-ha` | Sobe os essenciais com o Postgres em 3 nós Patroni e 1 réplica do app |
| `just homolog-ps` | Status dos containers |
| `just homolog-logs` | Logs do app. Outro serviço: `just homolog-logs caddy` |
| `just homolog-urls` | Endereços e portas |
| `just homolog-down` | Para tudo e mantém os dados |

Os essenciais são os mesmos containers da produção: Caddy, app, banco, Redis, as filas (principal, meteorologia, ranking e vídeo), o scheduler e o Reverb. As rotas de integração (`/api/v1/integracao`, `/api/v1/bi`...) só respondem com `just homolog-tudo`.

Com e-mail configurado no `docker/.env`, o homolog envia e-mail de verdade: ele não tem Mailhog.

## Banco de dados

| Comando | O que faz |
|---|---|
| `just db-migrate` | Migrations do `sdc` e dos bancos de ranking, treinamento e geoespacial |
| `just db-rollback` | Desfaz o último lote de migrations do `sdc` |
| `just db-seed` | Roda os seeders |
| `just db-fresh` | Apaga e recria só o banco `sdc`, com seed |
| `just db-backup` | Um `.sql` por banco em `storage/backups/DATA/` |
| `just db-restore storage/backups/DATA/sdc.sql` | Restaura um dump. O nome do arquivo diz o banco; se algo falhar, nada muda |
| `just tables rat` | Tabelas que começam com `rat` |

## Artisan

| Comando | O que faz |
|---|---|
| `just artisan route:list` | Qualquer comando do artisan, dentro do container |
| `just routes` | Rotas registradas |
| `just tinker` | Console interativo do Laravel |
| `just cache-clear` | Limpa os caches |
| `just cache-optimize` | Refaz os caches de config, rota, view e evento |

## Testes

| Comando | O que faz |
|---|---|
| `just test` | PHPUnit. Aceita caminho e opções: `just test tests/Unit --testdox` |
| `just test-filter Nome` | Só os testes com esse nome |
| `just test-coverage tests/Unit` | PHPUnit com cobertura de código |
| `just test-e2e` | Playwright. Precisa de `tests/e2e/.env.test` |
| `just test-e2e-ui` | Playwright com interface |
| `just test-just` | Confere o Justfile contra os `.yml` e a documentação, em segundos |
| `just test-just completo` | O mesmo, e ainda sobe do zero um dev e um homolog isolados e roda as receitas de verdade (de 30 min a 1 h, conforme o cache do Docker) |
| `just test-just homolog` | O rápido mais só o homolog isolado: build, essenciais no ar, login pelo Caddy, 3 réplicas (10 a 25 min) |

O PHPUnit roda num container descartável, contra o banco do dev. Os testes abrem transação e desfazem no fim: não use `RefreshDatabase`, que apagaria os seus dados.

## Frontend

| Comando | O que faz |
|---|---|
| `just npm-install` | Instala as dependências (npm, ou Bun se não houver Node) |
| `just npm-dev` | Vite com recarga automática. Continue abrindo <http://localhost:8000> |
| `just npm-build` | Build dos assets |
| `just npm-clean` | Limpa o cache do Vite |
| `just dev-rebuild-assets` | Build dos assets em container, para máquina sem Node nem Bun |

## Acesso e diagnóstico

| Comando | O que faz |
|---|---|
| `just shell`, `just shell-root` | Terminal no container do app |
| `just shell-db` | `psql` no banco do dev |
| `just shell-redis` | `redis-cli` |
| `just shell-queue` | Terminal no container da fila |
| `just logs`, `just logs-app`, `just logs-db`, `just logs-queue` | Logs |
| `just health` | Testa app, Mailhog, Postgres e Redis. Sai com erro se algum falhar |
| `just status` (ou `just ps`) | Containers em execução |
| `just urls` | Endereços e portas do dev |
| `just info` | Versões e uso de disco do Docker |

## Limpeza

| Comando | O que faz |
|---|---|
| `just clean` | Remove os containers do dev e mantém os dados |
| `just clean-volumes` | Remove os containers e **apaga os dados** do dev |
| `just clean-system` | Limpa o Docker da máquina inteira, não só o SDC. Recusa rodar na VM de produção |

## Produção

Só na VM. Fora dela as receitas `prod-*` de operação recusam com uma mensagem. O deploy do dia a dia é do Jenkins (job `SDC/deploy-onprem`).

| Comando | O que faz |
|---|---|
| `just prod-setup` | Sobe o Jenkins e o registry. Precisa do `.env.prod` |
| `just prod-stack-data` | Postgres e Redis |
| `just prod-stack-app TAG` | Primeira subida do app ou mudança de topologia |
| `just prod-update TAG` | Troca a versão de app, Reverb, fila e fila de vídeo, na ordem do Jenkins |
| `just prod-rollback app` | Volta um serviço para a versão anterior |
| `just prod-status`, `just prod-logs queue` | Situação e logs |
| `just jenkins-build`, `just jenkins-up`, `just jenkins-logs`, `just jenkins-down` | Infraestrutura de CI |

Ordem da primeira instalação:

1. Preencha `/opt/sdc/.env.onprem` a partir de `docker/.env.onprem.example`.
2. Copie `docker/postgres/onprem.conf` para `/opt/sdc/postgres/` e `docker/caddy/Caddyfile` para `/opt/sdc/caddy/`.
3. `just prod-setup` e `just prod-stack-data`.
4. Rode o job `SDC/deploy-onprem`. Ele publica a primeira imagem e termina em falha na etapa de deploy, porque os serviços ainda não existem.
5. `just prod-stack-app TAG`, com a tag que o job publicou.

## Outros

| Comando | O que faz |
|---|---|
| `just monitor`, `just monitor-logs`, `just monitor-down` | Prometheus e Grafana da stack antiga. Não enxergam o app do dev atual |
| `just mobile-dev` | NativePHP. Precisa do Android SDK |
| `just help`, `just menu` | Ajuda e menu |

## Problemas comuns

| Mensagem | O que fazer |
|---|---|
| `A imagem ... ainda nao existe` | `just setup` |
| `APP_KEY ausente em SDC/docker/.env` | Apague o `docker/.env` vazio e rode `just dev`, que cria outro |
| `port is already allocated` | Outra aplicação usa a porta. `just urls` mostra quais são as do dev |
| `sem o marcador .sdc_storage_mounted` | `ANEXOS_HOST_PATH` aponta para uma pasta sem o disco de anexos. No dev, deixe a variável sem valor |
| `Vite manifest not found` | `just npm-build` ou `just dev-rebuild-assets` |
| `FATAL: conexoes projetadas` | Réplicas demais para o Postgres. No `homolog-ha`, use 1 |
| Classe nova não encontrada | `bash scripts/refresh-container.sh` |
