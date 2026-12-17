#!/usr/bin/env bash
# ============================================================================
# Suite do Justfile: prova que cada receita bate com os .yml e faz o que diz.
#
# Uso (da pasta SDC/):
#   just test-just            # rapido: nao sobe nada
#   just test-just completo   # rapido + stack dev isolada, criada do zero
#
# TRES PARTES
#   1. Estatica   le o Justfile, os .yml e a documentacao e cruza um com o outro:
#                 servicos, portas, arquivos, ajuda, trava de conexoes do boot.
#   2. Simulada   roda as receitas com um `docker` falso, que so anota o que foi
#                 pedido. E o que permite testar producao sem a VM.
#   3. Ao vivo    (so no completo) copia o repositorio para uma pasta temporaria
#                 sem docker/.env, roda `just setup` e depois as receitas.
#
# O QUE ELA NAO TOCA: a stack dev, o homolog, os volumes e o docker/.env de quem
# roda. A parte ao vivo usa projeto, imagem, portas e volumes proprios e apaga
# tudo no fim (SDC_TESTE_MANTER=1 mantem, para investigar).
#
# Fora do alcance: Playwright (test-e2e*) e mobile-dev so tem a guarda conferida;
# os services de producao sao conferidos pela parte simulada.
# ============================================================================
set -uo pipefail

RAIZ="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$RAIZ" || exit 1
NIVEL="${1:-rapido}"
case "$NIVEL" in rapido|completo) ;; *) echo "uso: $0 [rapido|completo]" >&2; exit 2 ;; esac
command -v just >/dev/null || { echo "ERRO: instale o just (https://just.systems)" >&2; exit 2; }
docker compose version >/dev/null 2>&1 || { echo "ERRO: docker compose nao encontrado" >&2; exit 2; }

TMP="$(mktemp -d)"
OKS=0; FALHAS=()
secao()  { printf '\n\033[1m%s\033[0m\n' "$1"; }
passou() { OKS=$((OKS + 1)); printf '  \033[32mok\033[0m    %s\n' "$1"; }
falhou() { FALHAS+=("$1"); printf '  \033[31mFALHA\033[0m %s\n' "$1"; [ -z "${2:-}" ] || printf '%s\n' "$2" | tail -n 20 | sed 's/^/          /'; }
# vazio "descricao" "lista de problemas": passa quando nao ha problema.
vazio()  { if [ -z "$(printf '%s' "$2" | tr -d '[:space:]')" ]; then passou "$1"; else falhou "$1" "$2"; fi; }
# roda "descricao" comando...: passa quando o comando sai com 0.
roda()   { local d="$1" s; shift; if s="$("$@" 2>&1)"; then passou "$d"; else falhou "$d" "$(printf '%s' "$s" | tail -n 8)"; fi; }
# recusa "descricao" "trecho da mensagem" comando...: passa quando o comando sai
# com erro E explica o motivo.
recusa() { local d="$1" m="$2" s; shift 2; if s="$("$@" 2>&1)"; then falhou "$d" "saiu com 0"; elif grep -qF -- "$m" <<<"$s"; then passou "$d"; else falhou "$d" "sem a mensagem '$m': $s"; fi; }
contem() { if grep -qE -- "$2" <<<"$3"; then passou "$1"; else falhou "$1" "esperado: $2 | veio: $3"; fi; }
linhas() { printf '%s\n' "$@" | sort -u; }
# Linhas de $1 que nao estao em $2.
faltam() { comm -23 <(printf '%s\n' "$1" | sed '/^$/d' | sort -u) <(printf '%s\n' "$2" | sed '/^$/d' | sort -u); }

# Chaves de mentira: os compose exigem as duas para interpolar.
export APP_KEY=base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA= DIRETORIO_CHAVE_ENTREGA=x
export DB_PASSWORD="${DB_PASSWORD:-x}" REDIS_PASSWORD=x

RECEITAS="$(just --summary | tr ' ' '\n' | sort -u)"
DEV=(docker compose -f docker/compose.dev.yml)
HOM=(docker compose -f docker/compose.homolog.yml)
HA=("${HOM[@]}" -f docker/compose.homolog-ha.yml)

# Argumentos obrigatorios de uma receita, preenchidos com "x".
argumentos() {
    just --show "$1" | grep -m1 -E "^@?$1( |:)" | sed -E "s/^@?$1//; s/:.*$//" \
        | tr ' ' '\n' | grep -vE '^$|=|^\*' | sed 's/.*/x/' | tr '\n' ' '
}

# ============================================================================
# 1. ESTATICA
# ============================================================================
estatica() {
    secao "1. Estatica: Justfile x .yml x documentacao"
    local r s ruins="" simulado="" usados servicos portas ditas

    for r in $RECEITAS; do
        # shellcheck disable=SC2046
        s="$(just --dry-run "$r" $(argumentos "$r") 2>&1)" && simulado+="$s"$'\n' || ruins+="$r: $s"$'\n'
    done
    vazio "as $(wc -l <<<"$RECEITAS") receitas sao validas para o just" "$ruins"

    roda "compose.dev.yml valido"                    "${DEV[@]}" config -q
    roda "compose.homolog.yml valido"                "${HOM[@]}" config -q
    roda "compose.homolog.yml + homolog-ha valido"   "${HA[@]}" config -q
    roda "docker-compose.jenkins.yml valido"         docker compose -f docker/jenkins/docker-compose.jenkins.yml config -q
    roda "stack de dados (Swarm) valido"             docker stack config -c docker/jenkins/stack.data.onpremise.yml
    roda "stack de aplicacao (Swarm) valido"         docker stack config -c docker/jenkins/stack.app.onpremise.yml

    # Servico citado em receita tem de existir no compose daquela receita.
    ruins=""
    local arq
    for arq in docker/compose.dev.yml docker/compose.homolog.yml docker/docker-compose.yml docker/jenkins/docker-compose.jenkins.yml; do
        usados="$(servicos_usados "$arq" <<<"$simulado")"
        servicos="$(grep -E '^  [a-z][a-z0-9_-]*:' "$arq" | sed -E 's/^  ([a-z0-9_-]+):.*/\1/')"
        s="$(faltam "$usados" "$servicos")"
        [ -z "$s" ] || ruins+="$arq nao tem: $(tr '\n' ' ' <<<"$s")"$'\n'
    done
    vazio "todo servico citado nas receitas existe no compose" "$ruins"

    portas="$(publicadas "${DEV[@]}")"$'\n'"$(grep -oE 'port: [0-9]+' vite.config.js | grep -oE '[0-9]+')"
    ditas="$(just --dry-run urls 2>&1 | grep -oE 'localhost:[0-9]+|SMTP: [0-9]+' | grep -oE '[0-9]+$')"
    vazio "just urls so cita porta publicada no compose.dev.yml" "$(faltam "$ditas" "$portas")"
    vazio "just urls cita todas as portas do compose.dev.yml" "$(faltam "$portas" "$ditas")"
    ditas="$(just --dry-run homolog-urls 2>&1 | grep -oE 'localhost:[0-9]+' | grep -oE '[0-9]+$')"
    vazio "just homolog-urls so cita porta publicada no compose.homolog.yml" "$(faltam "$ditas" "$(publicadas "${HOM[@]}")")"
    ditas="$(grep -hE '^ *#' docker/compose.dev.yml docker/.env.example | grep -oE 'http://localhost:[0-9]+|host:[0-9]+' | grep -oE '[0-9]+$')"
    vazio "comentarios do dev citam as portas certas" "$(faltam "$ditas" "$portas")"
    vazio "dev e homolog sobem juntos, sem porta em comum" "$(comm -12 <(publicadas "${DEV[@]}") <(publicadas "${HOM[@]}"))"

    ruins=""
    for r in $(grep -vE '^ *#' Justfile | grep -oE '\b(docker|scripts|tests)/[A-Za-z0-9_./-]+\.[a-zA-Z]+[A-Za-z0-9.]*' | sort -u); do
        case "$r" in docker/.env|tests/e2e/.env.test) ;; *) [ -e "$r" ] || ruins+="$r"$'\n' ;; esac
    done
    vazio "todo arquivo citado nas receitas existe" "$ruins"

    s="$(just --dry-run help 2>&1 | grep -oE '%s\\n" "[a-z][a-z0-9-]*' | grep -oE '[a-z0-9-]+$')"
    vazio "a ajuda so lista receita que existe" "$(faltam "$s" "$RECEITAS")"
    vazio "a ajuda lista todas as receitas" "$(faltam "$(grep -vxE 'default|help|ps' <<<"$RECEITAS")" "$s")"

    ruins=""
    for arq in Justfile README.md ../README.md docs/comandos-justfile.md docs/HIERARQUIA_PERMISSIONAMENTO.md ../Doc/GUIA_RAPIDO_JUSTFILE_PERMISSIONS.md \
               docker/AMBIENTE-DOCKER.md docker/.env.example docker/.env.onprem.example docker/compose*.yml docker/jenkins/*.yml docker/jenkins/.env.example scripts/*.sh; do
        [ -f "$arq" ] || continue
        s="$(faltam "$(grep -oE '(^|[^a-zA-Z-])just [a-z][a-z0-9-]*' "$arq" | sed -E 's/.*just //')" "$RECEITAS")"
        [ -z "$s" ] || ruins+="$arq: $(tr '\n' ' ' <<<"$s")"$'\n'
    done
    vazio "a documentacao so cita receita que existe" "$ruins"
    s="$(grep -oE '`(just )?[a-z][a-z0-9-]*' docs/comandos-justfile.md | sed -E 's/`(just )?//')"
    vazio "docs/comandos-justfile.md descreve todas as receitas" "$(faltam "$(grep -vxE 'default' <<<"$RECEITAS")" "$s")"

    # Producao: receita, stack e pipeline falam dos mesmos services.
    local stack
    stack="$(docker stack config -c docker/jenkins/stack.app.onpremise.yml 2>/dev/null | awk '/^  [a-z-]+:$/{n=$1; sub(":","",n)} /^    image: .*\/sdc-(app|queue):/{print n}')"
    s="$(just --dry-run prod-update x 2>&1 | grep -oE 'sdc-(app|queue):x sdc_[a-z-]+' | sed 's/.*sdc_//')"
    vazio "prod-update alcanca todo service com imagem do pipeline" "$(faltam "$stack" "$s")$(faltam "$s" "$stack")"
    vazio "o Jenkins atualiza os mesmos services" "$(faltam "$stack" "$(grep -oE '\$\{STACK_NAME\}_[a-z-]+' docker/jenkins/Jenkinsfile.onprem | sed 's/.*}_//')")"
    s="$(grep -ohE '\$\{[A-Z_]+' docker/jenkins/stack.*.yml | tr -d '${')"
    vazio "toda variavel do .env.onprem.example chega aos stacks" "$(faltam "$(grep -oE '^[A-Z_]+' docker/.env.onprem.example)" "$s")"

    # Trava de conexoes: o mesmo trecho que o entrypoint roda no boot.
    local n ha
    n="$(padrao_de homolog)"; ha="$(padrao_de homolog-ha)"
    trava "dev"                          app            "${DEV[@]}"
    APP_INSTANCES="$n"  trava "homolog com $n replica(s)"     app            "${HOM[@]}"
    APP_INSTANCES="$n"  trava "homolog com $n replica(s)"     api_integracao "${HOM[@]}"
    APP_INSTANCES="$ha" trava "homolog-ha com $ha replica(s)" app            "${HA[@]}"
    APP_INSTANCES="$ha" trava "homolog-ha com $ha replica(s)" api_integracao "${HA[@]}"

    ruins=""
    for arq in scripts/*.sh docker/scripts/*.sh docker/postgres/*.sh; do s="$(bash -n "$arq" 2>&1)" || ruins+="$s"$'\n'; done
    vazio "scripts de apoio sem erro de sintaxe" "$ruins"
}

# Portas do host publicadas pelo compose (perfis opcionais ficam de fora).
publicadas() { "$@" config 2>/dev/null | grep -oE 'published: "?[0-9-]+' | grep -oE '[0-9]+(-[0-9]+)?' | awk -F- '{for(i=$1;i<=($2?$2:$1);i++) print i}' | sort -u; }

# Valor padrao do parametro de uma receita: homolog replicas="2" -> 2
padrao_de() { just --show "$1" | grep -oE 'replicas="[0-9]+"' | grep -oE '[0-9]+'; }

# Le comandos simulados e devolve os servicos que cada `docker compose -f ARQ` cita.
servicos_usados() {
    grep -F -- "$1" | grep 'docker compose' | awk '
        { for (i = 1; i <= NF; i++) if ($i ~ /^(exec|run|port|ps|up|logs|stop|restart)$/) { sub_cmd = $i; break }
          if (i > NF) next
          for (j = i + 1; j <= NF; j++) {
              p = $j
              if (p ~ /^[|&;><(]/ || p ~ /^[0-9]>/ || p == "\\") break
              if (p ~ /^(-u|-v|-e|--tail|--scale|--format|--name)$/) { j++; continue }
              if (p ~ /^-/) continue
              gsub(/[);"]+$/, "", p)
              if (p ~ /^[a-z][a-z0-9_-]*$/) print p
              if (sub_cmd ~ /^(exec|run|port)$/) break
          } }' | sort -u
}

# trava "rotulo" servico compose...: ambiente resolvido do servico passado pelo
# guardrail de docker/swoole/scripts/entrypoint.sh.
trava() {
    local rotulo="$1" servico="$2" saida; shift 2
    sed -n '/^require_uint() {/,/^# Prepared statements + transaction mode/p' docker/swoole/scripts/entrypoint.sh > "$TMP/trava.sh"
    local vars=()
    while IFS= read -r linha; do vars+=("$linha"); done < <("$@" config 2>/dev/null | awk -v s="  $servico:" '
        $0 == s {f=1; next}  f && /^  [a-z]/ {exit}
        f && /^    environment:/ {e=1; next}  e && /^    [a-z]/ {e=0}
        e { l=$0; sub(/^ +/,"",l); k=l; sub(/: .*/,"",k); v=l; sub(/^[^:]+: ?/,"",v); gsub(/^"|"$/,"",v); print k "=" v }')
    if [ "${#vars[@]}" -lt 5 ]; then falhou "trava de conexoes: $rotulo ($servico)" "nao li o ambiente do servico"; return; fi
    if saida="$(env -i PATH="$PATH" "${vars[@]}" sh "$TMP/trava.sh" 2>&1)" && grep -q 'OK: dentro do teto' <<<"$saida"; then
        passou "trava de conexoes: $rotulo, $servico passa no boot"
    else
        falhou "trava de conexoes: $rotulo, $servico aborta no boot" "$(grep -E 'FATAL' <<<"$saida" || tail -n 3 <<<"$saida")"
    fi
}

# ============================================================================
# 2. SIMULADA
# ============================================================================
simulada() {
    secao "2. Simulada: receitas com docker falso"
    local C="$TMP/copia" B="$TMP/bin" r s antes
    mkdir -p "$C" "$B" "$TMP/opt/postgres" "$TMP/opt/caddy"
    cp -R Justfile docker scripts "$C"/; rm -f "$C/docker/.env"; mkdir -p "$C/public/build"; echo '{}' > "$C/public/build/manifest.json"
    cat > "$B/docker" <<'FALSO'
#!/usr/bin/env bash
# docker de mentira: anota o pedido e devolve o minimo para a receita seguir.
printf '%s%s\n' "${VERSION:+VERSION=$VERSION }${APP_INSTANCES:+APP_INSTANCES=$APP_INSTANCES }" "$*" >> "$REGISTRO"
case "$*" in
    info*)                           echo "Swarm: ${SWARM:-inactive}" ;;
    "service inspect"*)              [ "${COM_VIDEOS:-1}" = 1 ] ;;
    "service update"*)               [ -z "${FALHA_UPDATE:-}" ] ;;
    "image inspect"*)                [ "${COM_IMAGEM:-1}" = 1 ] ;;
    *"config --images"*)             echo newsdc-swoole-dev:latest ;;
    *"ps app --format"*)             echo healthy ;;
    *" port "*)                      echo 0.0.0.0:1 ;;
    *"SELECT datname"*)              printf 'sdc\nsdc_ranking\n' ;;
    *"psql -q"*)                     cat >/dev/null; [ -z "${FALHA_PSQL:-}" ] ;;
    *) ;;
esac
FALSO
    cat > "$B/npx" <<'FALSO'
#!/usr/bin/env bash
printf 'npx %s\n' "$*" >> "$REGISTRO"
while [ $# -gt 0 ] && [ "$1" != -- ]; do shift; done; shift || true
[ $# -eq 0 ] || "$@"
FALSO
    printf '#!/bin/sh\nexit 0\n' > "$B/curl"; printf '#!/bin/sh\nexit 0\n' > "$B/sleep"
    for r in npm bun; do printf '#!/bin/sh\necho "%s $*" >> "$REGISTRO"\n' "$r" > "$B/$r"; done
    cp "$B/npx" "$B/bunx"; chmod +x "$B"/*

    export REGISTRO="$TMP/registro" SDC_ONPREM_DIR="$TMP/opt"
    falso()    { : > "$REGISTRO"; ( cd "$C" && env -u APP_KEY -u DIRETORIO_CHAVE_ENTREGA PATH="$B:$PATH" "$@" ) </dev/null; }
    pedidos()  { grep -vE '^(info|image inspect|compose .*config --images)' "$REGISTRO"; }
    export -f falso pedidos 2>/dev/null; export B C

    # docker/.env do primeiro uso
    falso just dev >/dev/null 2>&1
    s="$(cat "$C/docker/.env" 2>/dev/null)"
    contem "just dev cria docker/.env com APP_KEY de 32 bytes" '^APP_KEY=base64:[A-Za-z0-9+/]{43}=$' "$s"
    contem "just dev gera a chave do modulo Acessos" '^DIRETORIO_CHAVE_ENTREGA=base64:[A-Za-z0-9+/]{43}=$' "$s"
    antes="$(cksum < "$C/docker/.env")"; falso just dev >/dev/null 2>&1
    [ "$antes" = "$(cksum < "$C/docker/.env")" ] && passou "docker/.env existente nao e alterado" || falhou "docker/.env existente nao e alterado"
    COM_IMAGEM=0 recusa "just dev sem imagem manda rodar o setup" "just setup" falso just dev

    printf 'APP_KEY="encrypted:abc"\n' > "$TMP/cifrado"; cp "$C/docker/.env" "$TMP/claro"; cp "$TMP/cifrado" "$C/docker/.env"
    falso just dev-ps >/dev/null 2>&1
    contem "docker/.env cifrado passa pelo dotenvx" 'dotenvx run -q -f docker/.env -- docker compose -f docker/compose.dev.yml ps' "$(cat "$REGISTRO")"
    cp "$TMP/claro" "$C/docker/.env"; falso just dev-ps >/dev/null 2>&1
    contem "docker/.env comum nao chama o dotenvx" '^compose -f docker/compose.dev.yml ps$' "$(cat "$REGISTRO")"

    # Destrutivas: o alvo e so o dev, e -v so onde foi pedido
    falso just dev-down >/dev/null 2>&1; contem "dev-down preserva os volumes" '^compose -f docker/compose.dev.yml down$' "$(pedidos)"
    falso just clean >/dev/null 2>&1; contem "clean preserva os volumes" '^compose -f docker/compose.dev.yml down$' "$(pedidos)"
    falso just homolog-down >/dev/null 2>&1; contem "homolog-down preserva os volumes" 'homolog-ha.yml down$' "$(pedidos)"
    falso just clean-volumes >/dev/null 2>&1; contem "clean-volumes apaga so os do dev" '^compose -f docker/compose.dev.yml down -v$' "$(pedidos)"
    SWARM=active recusa "clean-system aborta na VM de producao" "ABORTADO" falso just clean-system
    SWARM=active falso just clean-system >/dev/null 2>&1; vazio "clean-system abortado nao chama o prune" "$(grep prune "$REGISTRO")"

    # Homolog
    falso just homolog 3 >/dev/null 2>&1
    contem "homolog 3 passa a escala nos dois lugares" '^APP_INSTANCES=3 compose -f docker/compose.homolog.yml up -d --scale app=3$' "$(pedidos)"

    # Banco
    falso just db-backup >/dev/null 2>&1
    vazio "db-backup gera um arquivo por banco" "$(faltam "$(linhas sdc.sql sdc_ranking.sql)" "$(cd "$C/storage/backups" && ls ./*/ | grep sql)")"
    echo 'select 1;' > "$C/sdc_ranking.sql"; echo 'select 1;' > "$C/antigo.sql"
    falso just db-restore sdc_ranking.sql >/dev/null 2>&1; contem "db-restore tira o banco do nome do arquivo" 'psql -q -U sdc -d sdc_ranking ' "$(pedidos)"
    falso just db-restore antigo.sql >/dev/null 2>&1; contem "db-restore com outro nome vai para o sdc" 'psql -q -U sdc -d sdc ' "$(pedidos)"
    recusa "db-restore sem o arquivo nem chama o banco" "Arquivo nao encontrado" falso just db-restore nao-existe.sql
    FALHA_PSQL=1 recusa "db-restore com erro no SQL sai com erro" "Restore desfeito" falso just db-restore antigo.sql

    # Testes
    falso just test --testdox tests/Unit >/dev/null 2>&1; contem "just test repassa os argumentos ao phpunit" 'phpunit --testdox tests/Unit$' "$(tr '\n' ' ' < "$REGISTRO" | sed 's/ $//')"
    falso just test-filter Foo >/dev/null 2>&1; contem "test-filter vira --filter" 'phpunit --filter=Foo' "$(cat "$REGISTRO")"
    recusa "test-e2e sem .env.test explica o que falta" "E2E_GESTOR_CPF" falso just test-e2e

    # Producao: nada passa fora da VM
    local prod=(prod-stack-data "prod-stack-app t1" prod-status prod-logs "prod-update t1" "prod-rollback app")
    : > "$TMP/opt/.env.onprem"
    for r in "${prod[@]}"; do
        # shellcheck disable=SC2086
        SWARM=inactive recusa "$r recusa fora do Swarm" "Swarm inativo" falso just $r
        [ -z "$(pedidos)" ] || falhou "$r chamou o docker mesmo recusando" "$(pedidos)"
    done
    rm "$TMP/opt/.env.onprem"; export SWARM=active
    recusa "prod-status recusa sem .env.onprem" ".env.onprem nao encontrado" falso just prod-status
    printf 'REGISTRY=reg:5000\nDB_PASSWORD=segredo\n' > "$TMP/opt/.env.onprem"
    recusa "prod-stack-data recusa sem onprem.conf" "Falta $TMP/opt/postgres/onprem.conf" falso just prod-stack-data
    recusa "prod-stack-app recusa sem Caddyfile" "Falta $TMP/opt/caddy/Caddyfile" falso just prod-stack-app t1
    : > "$TMP/opt/postgres/onprem.conf"; : > "$TMP/opt/caddy/Caddyfile"
    falso just prod-stack-data >/dev/null 2>&1; contem "prod-stack-data aplica o stack de dados" 'stack deploy -c docker/jenkins/stack.data.onpremise.yml sdc-data$' "$(pedidos)"
    falso just prod-stack-app ab12cd3-b42 >/dev/null 2>&1; contem "prod-stack-app leva a tag em VERSION" '^VERSION=ab12cd3-b42 stack deploy -c docker/jenkins/stack.app.onpremise.yml --with-registry-auth sdc$' "$(pedidos)"
    falso just prod-update t9 >/dev/null 2>&1
    s="$(grep '^service update' "$REGISTRO" | sed -E 's/.*--image //' | tr '\n' ';')"
    contem "prod-update segue a ordem do Jenkins" '^reg:5000/sdc-app:t9 sdc_app;reg:5000/sdc-app:t9 sdc_reverb;reg:5000/sdc-queue:t9 sdc_queue;reg:5000/sdc-queue:t9 sdc_queue-videos;$' "$s"
    s="$(COM_VIDEOS=0 falso just prod-update t9 2>&1)"; contem "prod-update avisa quando falta o queue-videos" 'AVISO: sdc_queue-videos nao existe' "$s"
    FALHA_UPDATE=1 falso just prod-update t9 >/dev/null 2>&1 && falhou "prod-update para no primeiro erro" "saiu com 0" || {
        [ "$(grep -c '^service update' "$REGISTRO")" = 1 ] && passou "prod-update para no primeiro erro" || falhou "prod-update para no primeiro erro" "$(cat "$REGISTRO")"; }
    falso just prod-rollback queue >/dev/null 2>&1; contem "prod-rollback volta o service pedido" '^service rollback sdc_queue$' "$(pedidos)"
    recusa "prod-setup recusa sem .env.prod" ".env.prod nao encontrado" falso just prod-setup
    printf 'GITHUB_TOKEN=x\nJENKINS_ADMIN_PASSWORD=x\nREGISTRY=x\n' > "$C/.env.prod"
    falso just prod-setup >/dev/null 2>&1; contem "prod-setup builda e sobe o CI com o .env.prod" 'docker-compose.jenkins.yml --env-file .env.prod up -d$' "$(pedidos)"
    export SWARM=inactive

    # O resto: cada receita chega ao fim e chama alguma coisa.
    for r in $RECEITAS; do
        case "$r" in default|help|menu|urls|homolog-urls|test-just|test-e2e*|mobile-dev|prod-*|db-restore|clean-system|_*) continue ;; esac
        # shellcheck disable=SC2046
        s="$(falso just "$r" $(argumentos "$r") 2>&1)" || { falhou "$r roda ate o fim" "$s"; continue; }
        [ -s "$REGISTRO" ] && passou "$r roda ate o fim" || falhou "$r nao chamou nada"
    done
    s="$( : > "$REGISTRO"; cd "$C" && echo 4 | PATH="$B:$PATH" just menu 2>&1)"; contem "menu leva a receita escolhida" 'URLS E PORTAS' "$s"
    unset REGISTRO SDC_ONPREM_DIR SWARM
}

# ============================================================================
# 3. AO VIVO
# ============================================================================
PROJETO=sdc-teste-just
# Remove o que uma rodada interrompida ou com SDC_TESTE_MANTER deixou. Filtra
# pela etiqueta do projeto de teste: nao alcanca nada de outra stack.
sobras() {
    local e="label=com.docker.compose.project=$PROJETO"
    docker ps -aq --filter "$e" | xargs -r docker rm -f >/dev/null 2>&1
    docker volume ls -q --filter "$e" | xargs -r docker volume rm >/dev/null 2>&1
    docker network ls -q --filter "$e" | xargs -r docker network rm >/dev/null 2>&1
    docker volume rm "${PROJETO}_vendor" >/dev/null 2>&1
    docker image rm "$PROJETO-swoole:latest" >/dev/null 2>&1
    true
}
ao_vivo() {
    secao "3. Ao vivo: stack isolada, do zero (projeto $PROJETO)"
    # Em $HOME porque o Docker Desktop do Linux nao enxerga /tmp.
    VIVO="$HOME/.cache/$PROJETO"; sobras; rm -rf "$VIVO"; mkdir -p "$VIVO"
    git ls-files -z --cached --others --exclude-standard | grep -zvE '^(compose\.[^/]*|docker-compose[^/]*|Dockerfile[^/]*)$' \
        | while IFS= read -r -d '' a; do [ -e "$a" ] && printf '%s\0' "$a"; done | tar --null -T - -cf - | tar -xf - -C "$VIVO"
    cd "$VIVO" || exit 1
    unset APP_KEY DIRETORIO_CHAVE_ENTREGA DB_PASSWORD REDIS_PASSWORD

    # Mesmo compose do dev; muda so o que colidiria com a stack de quem roda.
    { echo 'services:'
      grep -E '^  [a-z][a-z0-9_-]*:' docker/compose.dev.yml | sed '/^  \(pgdata\|redisdata\)/d; s/:.*//; s/ //g' | sort -u | while read -r s; do
          printf '  %s:\n    container_name: !reset null\n    restart: "no"\n' "$s"
          case "$s" in
              app)     printf '    image: %s-swoole:latest\n    ports: !override ["127.0.0.1::8000"]\n' "$PROJETO" ;;
              mailhog) printf '    ports: !override ["127.0.0.1::8025"]\n' ;;
              queue*|scheduler|reverb) printf '    image: %s-swoole:latest\n    ports: !reset []\n' "$PROJETO" ;;
              *)       printf '    ports: !reset []\n' ;;
          esac
      done; } > docker/compose.teste.yml
    export SDC_COMPOSE_DEV="docker compose -p $PROJETO -f docker/compose.dev.yml -f docker/compose.teste.yml"
    export SDC_VOLUME_TESTES="${PROJETO}_vendor"
    limpa_vivo() {
        cd "$VIVO" 2>/dev/null || return 0
        sobras
        cd "$HOME" && rm -rf "$VIVO"
    }
    [ -n "${SDC_TESTE_MANTER:-}" ] || trap 'limpa_vivo; rm -rf "$TMP"' EXIT

    sql()     { $SDC_COMPOSE_DEV exec -T db psql -U sdc -d "${2:-sdc}" -tAc "$1" </dev/null | tr -d '\r'; }
    segue()   { timeout 8 "$@" </dev/null 2>&1 || true; }
    endereco(){ $SDC_COMPOSE_DEV port app 8000 | tail -n 1; }
    local s antes n pasta inicio=$SECONDS

    recusa "just dev sem imagem manda rodar o setup" "just setup" just dev
    rm -f docker/.env
    if ! s="$(just setup </dev/null 2>&1)"; then
        falhou "just setup num clone novo" "$(tail -n 25 <<<"$s")"; $SDC_COMPOSE_DEV ps -a; $SDC_COMPOSE_DEV logs --tail 25 app; return
    fi
    passou "just setup num clone novo ($(((SECONDS - inicio) / 60)) min)"
    s="$(curl -s -o "$TMP/login.html" -w '%{http_code}' "http://$(endereco)/login")"; contem "a tela de login abre" '^200$' "$s"
    s="$(grep -oE '/build/js/app-[^"]+\.js' "$TMP/login.html" | head -n 1)"
    contem "o JavaScript da tela de login carrega ($s)" '^200$' "$(curl -s -o /dev/null -w '%{http_code}' "http://$(endereco)${s:-/sem-asset}")"
    n="$(sql 'select count(*) from users')"; contem "o setup deixa usuarios para entrar ($n)" '^[1-9]' "$n"
    n="$(sql "select string_agg(datname, ' ' order by datname) from pg_database where datname like 'sdc%'")"
    contem "o boot cria os bancos dedicados" '^sdc sdc_geoespacial sdc_ranking sdc_treinamento$' "$n"
    s="$($SDC_COMPOSE_DEV ps -a --format '{{.Service}} {{.State}}')"
    vazio "nenhum container caiu" "$(grep -v ' running$' <<<"$s")"

    roda "just health" just health
    for s in dev-ps status ps urls info routes cache-clear cache-optimize db-migrate db-seed; do roda "just $s" just "$s"; done
    roda "just artisan about" just artisan about
    contem "just tables rat lista as tabelas do modulo" 'rat' "$(just tables rat </dev/null 2>&1)"
    contem "just shell entra no app" 'artisan' "$(echo ls | just shell 2>&1)"
    contem "just shell-root entra como root" '^0' "$(echo 'id -u' | just shell-root 2>&1)"
    contem "just shell-queue entra na fila" 'artisan' "$(echo ls | just shell-queue 2>&1)"
    contem "just shell-db abre o psql" '42' "$(echo 'select 40+2' | just shell-db 2>&1)"
    contem "just shell-redis abre o redis-cli" 'PONG' "$(echo ping | just shell-redis 2>&1)"
    contem "just tinker executa" '42' "$(echo 'echo 40+2;' | just tinker 2>&1)"
    for s in logs dev-logs logs-app logs-db logs-queue; do contem "just $s mostra log" '.' "$(segue just "$s")"; done

    # Ida e volta do backup: estraga, restaura, confere.
    roda "just db-backup" just db-backup
    pasta="$(ls -d storage/backups/*/ | tail -n 1)"
    vazio "backup com os quatro bancos" "$(faltam "$(linhas sdc.sql sdc_geoespacial.sql sdc_ranking.sql sdc_treinamento.sql)" "$(find "$pasta" -name '*.sql' -size +1k -exec basename {} \;)")"
    antes="$(sql 'select count(*) from users')"; sql "create table zz_teste(a int)" >/dev/null; sql "update users set name='ESTRAGADO'" >/dev/null
    printf 'update users set name=1;\nselect erro_de_proposito;\n' > ruim.sql
    just db-restore ruim.sql </dev/null >/dev/null 2>&1 && falhou "restore com erro sai com erro" || contem "restore com erro nao muda o banco" '^0$' "$(sql "select count(*) from users where name='1'")"
    roda "just db-restore do banco principal" just db-restore "${pasta}sdc.sql"
    contem "o restore traz os dados de volta" "^$antes 0$" "$(sql "select count(*)||' '||count(*) filter (where name='ESTRAGADO') from users")"
    roda "just db-restore de um banco dedicado" just db-restore "${pasta}sdc_treinamento.sql"
    roda "o app segue de pe depois do restore" just health

    roda "just db-rollback" just db-rollback
    roda "just db-migrate refaz o que o rollback desfez" just db-migrate
    vazio "sem migration pendente" "$(just artisan migrate:status </dev/null 2>&1 | grep -i pending)"

    s="$(ls tests/Unit/*.php tests/Unit/*/*Test.php 2>/dev/null | head -n 1)"
    contem "just test roda o PHPUnit" 'OK|Tests: ' "$(just test "$s" </dev/null 2>&1 | tail -n 6)"
    contem "just test-filter filtra" 'OK|Tests: ' "$(just test-filter "$(basename "$s" .php)" </dev/null 2>&1 | tail -n 6)"
    contem "just test-coverage mede cobertura" 'Lines:' "$(just test-coverage "$s" </dev/null 2>&1)"

    rm -rf public/build
    roda "just dev-rebuild-assets" just dev-rebuild-assets
    [ -f public/build/manifest.json ] && passou "dev-rebuild-assets gera o manifest" || falhou "dev-rebuild-assets gera o manifest"
    [ -O public/build/manifest.json ] && passou "os assets ficam com o dono do host" || falhou "os assets ficam com o dono do host"

    n="$(sql 'select count(*) from users')"
    roda "just dev-down" just dev-down
    vazio "dev-down nao deixa container" "$($SDC_COMPOSE_DEV ps -aq)"
    roda "just dev-minimal" just dev-minimal
    contem "dev-minimal sobe so app, db e redis" '^app db redis$' "$($SDC_COMPOSE_DEV ps --format '{{.Service}}' | sort | tr '\n' ' ' | sed 's/ $//')"
    contem "os dados sobrevivem ao dev-down" "^$n\$" "$(sql 'select count(*) from users')"
    roda "just dev-build" just dev-build
    roda "o app volta depois do dev-build" just _espera-app
    roda "just db-fresh" just db-fresh
    contem "db-fresh recria os usuarios" '^[1-9]' "$(sql 'select count(*) from users')"
    vazio "db-fresh deixa todas as migrations aplicadas" "$(just artisan migrate:status </dev/null 2>&1 | grep -i pending)"
    roda "just reset" just reset
    roda "just health depois do reset" just health
    roda "just clean" just clean
    contem "clean preserva os volumes" 'pgdata' "$(docker volume ls -q | grep "^${PROJETO}_")"
    roda "just clean-volumes" just clean-volumes
    vazio "clean-volumes apaga os volumes" "$(docker volume ls -q | grep "^${PROJETO}_" | grep -v '_vendor$')"
    cd "$RAIZ" || true
}

trap 'rm -rf "$TMP"' EXIT
estatica
simulada
[ "$NIVEL" = completo ] && ao_vivo

printf '\n\033[1m%s passaram, %s falharam\033[0m\n' "$OKS" "${#FALHAS[@]}"
for f in "${FALHAS[@]+"${FALHAS[@]}"}"; do printf '  \033[31m-\033[0m %s\n' "$f"; done
[ "${#FALHAS[@]}" -eq 0 ]
