# Ambiente Docker do NewSDC: como está hoje e como montar numa máquina nova

Levantado do Docker em execução em **30/11/2026**. Os containers, imagens, portas, volumes e limites listados abaixo são os que estão rodando de fato. Os arquivos `compose` descrevem a base, mas o homolog de hoje já vai além deles: as duas réplicas nomeadas, as Caddys por porta, os túneis e o worker de vídeo foram criados por script. Este documento registra os dois níveis.

Nenhum segredo aparece aqui. Onde há senha ou token, está só o **nome** da variável e **onde** o valor fica.

---

## 1. Visão geral

Na máquina há dois projetos `docker compose` e uma única rede por projeto.

```
                         ┌──────────────────────── newsdc-homolog (rede newsdc-homolog_homolog) ────────────────────────┐
 estações (cabo 10.180)  │                                                                                              │
 http://<ip>:8099 ───────┼─► caddy_8099 ──► app-homolog-8099 ─┐                                                         │
 http://localhost:8098 ──┼─► caddy_8098 ──► app-homolog-8098 ─┤  (Octane/Swoole, 6 workers cada)                         │
 http://localhost:8090 ──┼─► caddy (LB) ──► alias "app" ──────┘          │                                               │
 ngrok / pinggy ─────────┼─► alias "app":8000 (direto no Octane)          ▼                                               │
                         │                       pgbouncer :6433 ── Patroni: db (primário) + db_replica_1 + db_replica_2  │
                         │   queue, queue_medalhao, queue_ranking,       (etcd embutido nos 3 nós)                        │
                         │   queue_videos (ffmpeg), scheduler, reverb ── redis :6381                                       │
                         └──────────────────────────────────────────────────────────────────────────────────────────────┘

                         ┌──────────── newsdc-dev (rede newsdc-dev_default) ────────────┐
 testes (PHPUnit) ───────┼─► newsdc_dev_db :5434 (PostGIS 18)    newsdc_dev_redis :6380  │
                         │   app/queues/scheduler do dev: parados (criados pelo compose) │
                         └──────────────────────────────────────────────────────────────┘
```

| Porta no host | Para que serve | Container |
|---|---|---|
| 8099 | entrada principal do homolog (estações da rede interna e você) | `newsdc_homolog_caddy_8099` → `app-homolog-8099` |
| 8098 | segunda réplica, direta (validação) | `newsdc_homolog_caddy_8098` → `app-homolog-8098` |
| 8090 | balanceador entre as réplicas (alias `app`) | `newsdc_homolog_caddy` |
| 5435 (só 127.0.0.1) | Postgres do homolog, **primário** (escrita) | `newsdc_homolog_db` (porta 6434 do proxy) |
| 5438 (só 127.0.0.1) | Postgres do homolog, **leitura** | `newsdc_homolog_db` (porta 6435 do proxy) |
| 6433 | PgBouncer do homolog | `newsdc_homolog_pgbouncer` |
| 6381 | Redis do homolog | `newsdc_homolog_redis` |
| 5434 | Postgres do dev (**único banco de trabalho local**) | `newsdc_dev_db` |
| 6380 | Redis do dev | `newsdc_dev_redis` |
| 8000, 8027, 8081 | app do dev, Mailhog e Vite (host). Hoje parados. | `compose.dev.yml` / `just npm-dev` |

---

## 2. Máquina: requisitos e configurações

| Item | Hoje | Recomendado na máquina nova |
|---|---|---|
| RAM | 16 GB: fica no limite. A memória reservada chegou a 33,6 de 35,1 GB e builds derrubaram o Docker. | **32 GB** |
| Disco C: | 950 GB. O disco do Docker chegou a 221 GB e zerou o C: em 28/11. | Folga permanente de 100 GB ou mais |
| Docker Desktop | 4.x com WSL2 (docker-desktop), engine 29.9.3 | idem, com WSL2 |
| `.wslconfig` | não existe (o WSL pode usar metade da RAM) | definir `memory=` conforme a RAM |
| Ferramentas | Git, Git Bash, `dotenvx`, `just`, Node e Bun (Vite), PHP 8.3 (Laragon, testes no host) | idem |

A soma dos **limites** de memória dos containers do homolog passa de 25 GB: 3 nós do Patroni com 4,4 GB cada, 2 réplicas com 2,25 GB cada, mais as filas e o Redis. O uso real gira em torno de 2,5 GB. Com 16 GB funciona, desde que não haja build e IDE pesada ao mesmo tempo.

---

## 3. Código: repositório e worktrees

- Repositório: `Documents/Github/NewSDC`, com a aplicação Laravel em `NewSDC/SDC`.
- **O checkout principal troca de branch entre sessões.** Hoje está em `feat/db-alta-disponibilidade`. Nunca faça merge nem build a partir dele.
- Worktrees usadas no fluxo, em `NewSDC/.worktrees/`:

| Worktree | Papel |
|---|---|
| `merge-dev-tmp` | branch `dev`: onde se faz merge. Hoje está em `10703de5`. |
| `homolog-combinado` | código que vira imagem do homolog: commit do `dev` mais o WIP de Alertas, em merge de 3 vias |
| `capacitacoes-unificada` | trabalho do Treinamento. Hoje está em `fix/octane-vazamentos`. |
| `capacitacoes-indicadores` | fornece o `vendor/` e o `node_modules/` usados pelo container de testes |
| `.claude/worktrees/feat+alertas` | WIP do módulo Alertas, sem commit, que entra nas imagens `-alertas` |

---

## 4. Segredos: o que copiar à mão

Nenhum destes está no Git. Leve-os por um meio seguro, nunca por chat ou e-mail aberto.

| Arquivo ou valor | Onde | Conteúdo (só nomes) |
|---|---|---|
| `SDC/docker/.env` | ignorado pelo Git | `MAIL_*` (SMTP Prodemge), `APP_KEY`, `ANEXOS_HOST_PATH`, `VAPID_SUBJECT/PUBLIC_KEY/PRIVATE_KEY`, `MEDALHAO_INMET_TOKEN`, `BROADCAST_CONNECTION`, `REVERB_APP_ID/KEY/SECRET` (18 variáveis) |
| `SDC/docker/.env.keys` | ignorado pelo Git | chave do `dotenvx` que decifra o `.env` |
| Token do ngrok | variável `NGROK_AUTHTOKEN` do container `newsdc_ngrok_homolog` | 3ª conta do ngrok (ver memória "Ngrok NewSDC") |
| Senhas do banco do homolog | `DB_PASSWORD`, `REPLICATION_PASSWORD`, `PATRONI_API_PASSWORD` | sem valor no `.env`, os compose usam padrões (`${DB_PASSWORD:-sdc}` etc.) |

O `APP_KEY` tem de ser o mesmo da máquina antiga. Sem ele, sessões, dados cifrados e links assinados deixam de valer.

O homolog **envia e-mail real** pelo SMTP da Prodemge (app, filas e scheduler).

---

## 5. Ambiente de desenvolvimento (`newsdc-dev`)

Arquivo: `SDC/docker/compose.dev.yml`, com `compose.ngrok.yml` como extra. Uso, a partir de `SDC/`: `just setup` na primeira vez; depois `just dev`, `just dev-ps`, `just dev-logs`. Todos os comandos: `docs/comandos-justfile.md`.

| Container | Imagem | Porta | Volume | Estado hoje |
|---|---|---|---|---|
| `newsdc_dev_db` | `postgis/postgis:18-3.6-alpine` com `pg_stat_statements` | 5434 | `newsdc-dev_pgdata` (585 MB) | rodando, limite 1 GB |
| `newsdc_dev_redis` | `redis:7-alpine` (`maxmemory 512mb`, AOF) | 6380 | `newsdc-dev_redisdata` | rodando |
| `newsdc_dev_app`, filas, scheduler, reverb, mailhog | `newsdc-swoole-dev:latest` | 8000 / 8027 | código por bind mount de `SDC/` | parados ou removidos (o compose recria) |

Bancos no 5434: `sdc`, `sdc_treinamento`, `sdc_ranking`, `sdc_geoespacial`, `sdc_powerbi`, `sdc_entrada`, `sdc_notas` e `hardness`.

**Regra:** todo trabalho local usa só o 5434, sem cópias de banco.

### Como os testes rodam hoje

Os testes não usam o app do dev. Cada execução sobe um container temporário da imagem `newsdc-swoole-dev:latest` na rede `newsdc-dev_default`, com:
- a worktree montada em `/s`;
- o `vendor/` de `capacitacoes-indicadores` montado só para leitura;
- `DB_HOST=newsdc_dev_db`;
- caches do Laravel em `/tmp`, para não sujar o `bootstrap/cache` compartilhado.

```bash
docker run --rm --network newsdc-dev_default \
  -v "<worktree>/SDC:/s" -v "<capacitacoes-indicadores>/SDC/vendor:/s/vendor:ro" -w /s \
  -e APP_ENV=testing -e APP_KEY=base64:<chave-de-teste> \
  -e DB_CONNECTION=pgsql -e DB_HOST=newsdc_dev_db -e DB_PORT=5432 -e DB_DATABASE=sdc -e DB_USERNAME=sdc -e DB_PASSWORD=<senha-do-dev> \
  -e DB_TREINAMENTO_CONNECTION=pgsql_treinamento -e TREINAMENTO_DB_DATABASE=sdc_treinamento \
  -e APP_CONFIG_CACHE=/tmp/cfg.php -e APP_PACKAGES_CACHE=/tmp/pk.php -e APP_SERVICES_CACHE=/tmp/sv.php \
  -e CACHE_STORE=array -e SESSION_DRIVER=array -e QUEUE_CONNECTION=sync -e BROADCAST_CONNECTION=null \
  newsdc-swoole-dev:latest sh -c "vendor/bin/phpunit --testdox tests/Feature/Treinamento"
```

Para os testes que usam Redis, acrescente `-e REDIS_HOST=newsdc_dev_redis -e REDIS_PORT=6379 -e REDIS_SCHEME=tcp -e REDIS_PASSWORD=`. Rode **um container de teste por vez**, porque a memória é curta.

---

## 6. Homolog (`newsdc-homolog`)

### 6.1 Arquivos de origem

- `SDC/docker/compose.homolog.yml`: base com Caddy, réplicas do app, filas, scheduler, reverb, Postgres, PgBouncer e Redis. Uso documentado no topo: `APP_INSTANCES=2 dotenvx run -f docker/.env -- docker compose -f docker/compose.homolog.yml up -d --scale app=2`.
- `SDC/docker/compose.homolog-ha.yml`: aplicado **por cima** do anterior. Troca o Postgres por um cluster **Patroni** de 3 nós com etcd embutido e aponta o app para ele (`DB_HOST: db,db_replica_1,db_replica_2`, porta 6434). Imagem do app: `${HA_APP_IMAGE}`.
- `SDC/docker/caddy/Caddyfile.homolog`: Caddyfile versionado.
- `SDC/docker/patroni/Dockerfile` gera a imagem `newsdc-postgis-patroni`; `SDC/docker/swoole/Dockerfile` gera a do app; `SDC/docker/Dockerfile.queue` gera a do worker de vídeo, com ffmpeg.

### 6.2 Containers em execução

Todos com `restart: unless-stopped`. Os limites de CPU e memória foram copiados do compose e preservados pelos scripts de deploy.

| Container | Imagem | Comando / papel | Limites | Volumes |
|---|---|---|---|---|
| `app-homolog-8098`, `app-homolog-8099` | `newsdc-swoole-inv:dev-10703de5-f2g-alertas` | `/start.sh`: Octane/Swoole na porta 8000, 6 workers, `max_request` 1000. Alias de rede `app`. Healthcheck em `/health`. | 2,25 GB / 1,75 CPU cada | `homolog_storage` → `storage/app`, `homolog_logs` → `storage/logs` |
| `newsdc_homolog_queue` | mesma imagem | `queue:work redis --queue=critical,high,notificacoes_urgente,auditoria,webhooks,notificacoes,default,low --max-time=3600 --timeout=120` | 1,5 GB / 1 CPU | storage, logs |
| `newsdc_homolog_queue_medalhao` | mesma | `queue:work redis --queue=medalhao --timeout=300` | 512 MB / 0,5 CPU | storage, logs |
| `newsdc_homolog_queue_ranking` | mesma | `queue:work redis-ranking --timeout=120` | 256 MB / 0,25 CPU | storage, logs |
| `newsdc_homolog_scheduler` | mesma | `schedule:work` | 512 MB / 0,25 CPU | storage, logs |
| `newsdc_homolog_reverb` | mesma | `reverb:start --port=8080` (websocket, servido pelo Caddy em `/app/*`) | 512 MB / 0,5 CPU | nenhum |
| `newsdc_homolog_queue_videos` | `newsdc-queue-inv:dev-e4369a13-f1y-alertas` | supervisord com `queue:work redis-videos --queue=videos --timeout=3600` (ffmpeg, usuário root). **Não é atualizado pelo rolling.** | 2 GB / 1,5 CPU | storage, logs e o `videos-worker.conf` (ver §7) |
| `newsdc_homolog_db` | `newsdc-postgis-patroni:18-3.6-4.1.5-etcd-proxy` | Patroni com etcd (nó 1) e proxy: 6434 para o primário, 6435 para leitura, 8404 para a saúde do proxy | 4,4 GB / 2,25 CPU | `homolog_pgdata` (2,1 GB), `homolog_etcd_1` |
| `newsdc_homolog_db_replica_1`, `_2` | mesma | nós 2 e 3 do Patroni (réplicas) | 4,4 GB / 2,25 CPU cada | `homolog_pgdata_replica_1/2`, `homolog_etcd_2/3` |
| `newsdc_homolog_pgbouncer` | `edoburu/pgbouncer:latest` | porta 6432, publicada em 6433 | 256 MB / 1 CPU | nenhum |
| `newsdc_homolog_redis` | `redis:7-alpine` | sem persistência (`--appendonly no --save ""`) | 1,25 GB / 0,5 CPU | anônimo |
| `newsdc_homolog_caddy` | `caddy:2-alpine` | balanceador da porta 8090: `dynamic a app`, cookie `sdc_lb`, health em `/health` | sem limite | `homolog_storage` só leitura, Caddyfile (ver §7) |
| `newsdc_homolog_caddy_8098`, `_8099` | `caddy:2-alpine` | mesmo Caddyfile, com `UPSTREAM=app-homolog-8098` e `UPSTREAM=app-homolog-8099` | sem limite | idem |
| `newsdc_ngrok_homolog` | `ngrok/ngrok:latest` | `http app:8000`: túnel público direto no Octane | sem limite | nenhum. Usa `NGROK_AUTHTOKEN`. |
| `newsdc_pinggy_homolog` | `alpine:3.20` | túnel SSH `-R0:app:8000 a.pinggy.io` | sem limite | nenhum |

Bancos no homolog: `sdc`, `sdc_treinamento`, `sdc_ranking` e `sdc_geoespacial`.

O app fala com o banco assim:
- **escrita:** pela porta 6434 dos três nós, que é o proxy para o primário;
- **leitura:** pela porta 5432 das réplicas (`DB_READ_ENABLED=true`);
- **pool:** `SWOOLE_PG_POOL_SIZE=2` e `SWOOLE_PG_READ_POOL_SIZE=1`.

### 6.3 O que o Caddyfile faz

- **Websocket:** `/app/*` vai para `reverb:8080`.
- **Vídeo:** `/videos/*` é servido **direto do disco** (`/srv/storage/treinamentos/hls`), depois de um `forward_auth` no app em `/videos/auth`. O vídeo nunca passa pelo Octane.
- **Demais rotas:** `reverse_proxy` com `dynamic a {$UPSTREAM:app}:8000`, sessão presa por cookie `sdc_lb` e verificação de saúde em `/health`.
- **Saúde do próprio Caddy:** `/lb-health` responde sem tocar nas réplicas.

### 6.4 Volumes

Valores aproximados em 30/11.

| Volume | Tamanho | Contém |
|---|---|---|
| `newsdc-homolog_homolog_pgdata`, `_replica_1`, `_replica_2` | 2,1 GB cada | Postgres do homolog |
| `newsdc-homolog_homolog_etcd_1..3` | 0,34 GB cada | estado do etcd do Patroni |
| `newsdc-homolog_homolog_storage` | 0,21 GB | uploads, anexos e o HLS dos vídeos do Treinamento |
| `newsdc-homolog_homolog_logs` | 0,41 GB | logs do Laravel, **compartilhados** pelas réplicas e filas |
| `newsdc-dev_pgdata` | 0,59 GB | banco do dev (5434) |
| `newsdc-dev_redisdata` | 0,04 GB | Redis do dev |
| `newsdc-dev_pgdata_bkp2607` | 0,26 GB | backup antigo do dev, usado por `newsdc_dev_db_bkp` (parado) |

### 6.5 Imagens

| Imagem | Origem | Convenção de tag |
|---|---|---|
| `newsdc-swoole-inv:<tag>` | `docker build -f docker/swoole/Dockerfile .` dentro de `homolog-combinado/SDC` | `dev-<sha8>-<fase>-alertas`: commit do `dev` mais o WIP de Alertas. Prefixo `val-`: validação de branch antes do merge. |
| `newsdc-queue-inv:<tag>` | `docker/Dockerfile.queue` (com ffmpeg) | idem |
| `newsdc-postgis-patroni:18-3.6-4.1.5-etcd-proxy` | `docker/patroni/Dockerfile` | fixa |
| `newsdc-swoole-dev:latest` | `compose.dev.yml`, com `docker/swoole/Dockerfile` | usada pelo dev e pelos testes |

Imagens de rollback mantidas hoje: f2g (no ar), f2f, f2e e f2d. As 30 imagens `acrdefesacivil.azurecr.io/sdc/app:*` são do registro da Azure e não fazem parte do homolog local.

---

### 6.6 Watchdog e etcd do Patroni (produção)

A imagem do Patroni sobe com `watchdog: required`. Se o Patroni do primário travar e não renovar a liderança, o kernel reinicia a VM antes de outro membro ser promovido. Assim não ficam dois primários gravando ao mesmo tempo.

- **Em cada VM do banco:** carregue o softdog e deixe-o fixo no boot.
  ```sh
  sudo modprobe softdog
  echo softdog | sudo tee /etc/modules-load.d/softdog.conf
  ```
- **No container do Patroni:** passe o device (`devices: ["/dev/watchdog:/dev/watchdog"]`). O entrypoint entrega o device ao usuário `postgres`.
- **Um membro por VM:** só um processo abre o `/dev/watchdog` por máquina. Sem o device, o membro sobe, mas não vira líder, e o log mostra o aviso do entrypoint.
- **Homolog local:** os 3 membros ficam na mesma máquina, e o watchdog reiniciaria a VM do Docker inteira. Por isso o `compose.homolog-ha.yml` usa `PATRONI_WATCHDOG_MODE=off`. Os valores aceitos são `off`, `automatic` e `required`.
- **etcd:** em produção, os 3 nós do etcd ficam em VMs diferentes. Se duas VMs caem juntas, o etcd perde o quórum e o primário deixa de aceitar gravação (`failsafe_mode: false`). O homolog local usa o etcd embutido nos containers do Postgres; isso não serve de modelo para a produção.

## 7. Dependências fora do repositório: risco ao migrar

Estes arquivos estão montados em containers do homolog a partir de caminhos fora do Git. Os dois primeiros já têm cópia versionada em `SDC/docker/`. Os demais, copie antes de migrar.

| Arquivo | Usado por | Risco |
|---|---|---|
| `C:\tmp\ead-preview\homolog-acesso\Caddyfile.homolog-vivo` | as 3 Caddys (8090, 8098 e 8099) | **Sem ele as três Caddys não sobem.** A cópia versionada é `docker/caddy/Caddyfile.homolog-vivo`; a antiga, `docker/caddy/Caddyfile.homolog`, já não é a que roda. Os containers de hoje ainda montam o caminho em `C:\tmp`: na máquina nova, monte o arquivo do repositório. |
| `...\Temp\claude\...\scratchpad\worker-videos\videos-worker.conf` | `newsdc_homolog_queue_videos` | Fica numa pasta temporária de sessão do Claude. A cópia versionada é `docker/supervisor/videos-worker.homolog.conf`, que difere de `videos-worker.conf` só em `user=root`. Na máquina nova, monte a do repositório. |
| Scripts de deploy (`deploy-rolling-workers-primeiro.sh`, `trocar-replica-8098.sh`, `deploy-f2*.sh`, `testar-unificada.sh`) | fluxo de deploy e de testes | Também estão no scratchpad da sessão. Há uma versão `docker/scripts/deploy-rolling-homolog.sh` sem commit em `merge-dev-tmp`. Versione-os. |
| `C:\Users\x24679188\Downloads\restauracao_final` | `consulta-backup-final` (parado; restauração antiga) | Só importa se ainda precisar desse backup. **Atenção:** ele publica a porta 5434, igual ao banco do dev. Não ligue os dois juntos. |
| Regra de firewall "SDC homolog 8099" | acesso das estações pela rede interna (cabo, `http://10.180.216.136:8099`) | Recriar como administrador na máquina nova (§8, passo 7). |

`newsdc_dev_db_bkp` (parado) publica a porta **5435**, a mesma do primário do homolog. Também não ligue os dois juntos.

---

## 8. Passo a passo numa máquina nova

1. **Instalar** o Docker Desktop (WSL2), Git, Git Bash, `dotenvx`, `just`, Node/Bun e PHP 8.3. Em *Settings → Resources*, deixe memória e disco com folga. Crie o `%USERPROFILE%\.wslconfig` com `memory=` adequado.
2. **Código:** clone o `NewSDC` e recrie as worktrees da §3 (`git worktree add ...`). A `merge-dev-tmp` fica na branch `dev`.
3. **Segredos:** copie `SDC/docker/.env` e `SDC/docker/.env.keys`, e guarde o token do ngrok (§4).
4. **Arquivos fora do repo:** o Caddyfile vivo e a conf do worker de vídeo já estão no repositório (§7). Monte-os de lá: `docker/caddy/Caddyfile.homolog-vivo` e `docker/supervisor/videos-worker.homolog.conf`. Os scripts de deploy e de teste ainda precisam ser copiados do scratchpad.
5. **Imagens:** há dois caminhos.
   - **Mais rápido: levar da máquina antiga.**
     ```bash
     docker save newsdc-swoole-inv:dev-10703de5-f2g-alertas newsdc-queue-inv:dev-e4369a13-f1y-alertas \
       newsdc-postgis-patroni:18-3.6-4.1.5-etcd-proxy newsdc-swoole-dev:latest -o newsdc-imagens.tar
     # na máquina nova
     docker load -i newsdc-imagens.tar
     ```
   - **Do zero:** build do Patroni (`docker/patroni`), do app (a partir de `homolog-combinado/SDC`), da fila de vídeo (`Dockerfile.queue`) e da imagem dev (`just dev-build`). O primeiro build sem cache passa de 30 minutos.
6. **Dados:** leve os dados por dump e arquivo, não pela cópia crua dos volumes.
   - **Banco do homolog:** dump de cada banco no primário, depois `pg_restore` no cluster novo.
     ```bash
     for b in sdc sdc_treinamento sdc_ranking sdc_geoespacial; do
       docker exec newsdc_homolog_db pg_dump -U sdc -Fc $b > homolog-$b.dump; done
     ```
   - **Arquivos** (uploads e vídeos HLS):
     ```bash
     docker run --rm -v newsdc-homolog_homolog_storage:/d -v "$PWD":/b alpine tar czf /b/homolog-storage.tgz -C /d .
     # na máquina nova, depois de criar o volume:
     docker run --rm -v newsdc-homolog_homolog_storage:/d -v "$PWD":/b alpine tar xzf /b/homolog-storage.tgz -C /d
     ```
   - **Banco do dev (5434):** `pg_dump` de cada banco listado na §5. O `sdc` e o `sdc_treinamento` são os essenciais.
7. **Subir o dev:** a partir de `SDC/`, `just dev`, ou só `docker compose -f docker/compose.dev.yml up -d db redis`. Restaure os dumps do dev no 5434.
8. **Subir o homolog:** a partir de `SDC/`, com `HA_APP_IMAGE` apontando para a imagem carregada.
   ```bash
   HA_APP_IMAGE=newsdc-swoole-inv:dev-10703de5-f2g-alertas APP_INSTANCES=2 \
     dotenvx run -f docker/.env -- docker compose -f docker/compose.homolog.yml -f docker/compose.homolog-ha.yml up -d --scale app=2
   ```
   Restaure os dumps no primário, pela porta 5435 do host, e confira os papéis do cluster com `docker exec newsdc_homolog_db patronictl -c /run/patroni/patroni.yml list`.
9. **Recriar as peças que o compose não cria:**
   - renomeie as réplicas: `docker rename newsdc-homolog-app-1 app-homolog-8098` e `docker rename newsdc-homolog-app-2 app-homolog-8099`;
   - crie as Caddys das portas 8098 e 8099: `caddy:2-alpine` na rede `newsdc-homolog_homolog`, porta `8098:80` ou `8099:80`, `-e UPSTREAM=app-homolog-8098` (ou `-8099`), volume `homolog_storage:/srv/storage:ro` e o Caddyfile em `/etc/caddy/Caddyfile:ro`;
   - crie os túneis: ngrok com `-e NGROK_AUTHTOKEN=...` e comando `http app:8000`, e pinggy com `alpine:3.20` e o comando `ssh` da §6.2;
   - crie o worker de vídeo: imagem `newsdc-queue-inv`, as mesmas variáveis do app, os volumes de storage e logs e o `videos-worker.conf`.
10. **Firewall**, num PowerShell de administrador, para as estações da rede interna:
    ```powershell
    New-NetFirewallRule -DisplayName "SDC homolog 8099" -Direction Inbound -Protocol TCP -LocalPort 8099 -Action Allow
    ```
11. **Conferir o resultado:**
    - `http://localhost:8099/login`, `:8098/login` e `:8090/login` respondem 200, e `:8090/lb-health` responde "caddy ok";
    - todos os containers estão `healthy` (`docker ps`);
    - o `patronictl list` mostra 1 líder e 2 réplicas em streaming;
    - um login de teste funciona. Lembre que o homolog envia e-mail real.

---

## 9. Operação do dia a dia

- **Antes de qualquer deploy**, confira a imagem no ar com `docker inspect app-homolog-8098 --format '{{.Config.Image}}'`. Se não for `dev-<sha>` do próprio dev, há trabalho de outra sessão no ar.
- **Deploy:**
  1. merge no `dev`, sempre em `merge-dev-tmp`;
  2. sincronize o commit em `homolog-combinado`, com merge de 3 vias nos arquivos que o WIP de Alertas também altera;
  3. faça o build;
  4. se houver migration, faça antes o backup com `pg_dump` no primário e reaplique a migration principal, que é idempotente;
  5. faça o rolling, **workers primeiro**, uma réplica por vez.
- **Rollback:** rolling com a imagem anterior. Só precisa de SQL se a versão nova gravou valores que a antiga não conhece.
- **Antes de build, soak ou suíte longa:** RAM livre acima de 1 GB e disco C: com folga. Não rode container de teste junto com build ou rolling.
- **Limpeza periódica**, a cada uns 10 deploys:
  1. remova as imagens `newsdc-*-inv` antigas, mantendo as 4 últimas e as que algum container usa;
  2. `docker builder prune --filter until=168h -f`;
  3. quando o `docker_data.vhdx` passar de uns 150 GB, compacte-o: `docker desktop stop` e `wsl --shutdown`, depois, como administrador, `Optimize-VHD -Path "$env:LOCALAPPDATA\Docker\wsl\disk\docker_data.vhdx" -Mode Full`, e então suba o Docker. Em 30/11 isso levou o arquivo de 221 para 92 GB, com o homolog fora uns 6 minutos.
- **Se o Docker não subir:** procure uma janela do Docker Desktop esperando clique, como "Update Failed" (clique em *Continue*). **Nunca** use "Reset to factory defaults" nem "Clean / Purge data": isso apaga os volumes, inclusive o banco do homolog.
