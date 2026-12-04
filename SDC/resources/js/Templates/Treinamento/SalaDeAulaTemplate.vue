<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { CalendarDaysIcon, LockClosedIcon } from '@heroicons/vue/24/outline';
import axios from 'axios';
import Button from '@/Components/Atoms/Button/Button.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import TextoRico from '@/Components/Atoms/Typography/TextoRico.vue';
import EtapaAvaliacao from '@/Components/Organisms/Treinamento/Sala/EtapaAvaliacao.vue';
import ItemProjeto from '@/Components/Organisms/Treinamento/Sala/ItemProjeto.vue';
import ItemProva from '@/Components/Organisms/Treinamento/Sala/ItemProva.vue';
import PlayerVideo from '@/Components/Organisms/Treinamento/Sala/PlayerVideo.vue';
import TrilhaLateral from '@/Components/Organisms/Treinamento/Sala/TrilhaLateral.vue';
import VisualizadorPdf from '@/Components/Organisms/Treinamento/Sala/VisualizadorPdf.vue';
import { useProgressoVideo } from '@/Composables/treinamento/useProgressoVideo';
import { useRotasSala } from '@/Composables/treinamento/useRotasSala';
import { useToast } from '@/Composables/useToast';
import { SEGUNDOS_POR_PAGINA_PDF } from '@/Support/leituraDePdf';

const ATRASO_PROGRESSO_MS = 1000;
const ATRASO_RETENTATIVA_MS = 3000;
const MAX_RETENTATIVAS = 3;
// Zerada a contagem, a sala que ainda nao abriu no servidor (relogios diferentes) tenta de novo.
const RECARGA_DA_SALA_MS = 30000;

const props = defineProps({
  curso: { type: Object, required: true },
  estado: { type: Object, required: true },
  escopo: { type: String, required: true, validator: (v) => ['aluno', 'portal', 'previa'].includes(v) },
  versaoRotulo: { type: String, default: null },
  /** Etapa final, a avaliacao do curso (SalaDeAulaProps::avaliacaoFinal); null na previa. */
  avaliacaoFinal: { type: Object, default: null },
  notasAvaliacao: { type: Array, default: () => [] },
  notasRelevancia: { type: Array, default: () => [] },
  /** Turma da inscricao (SalaDeAulaProps::turma); null na previa. */
  turma: { type: Object, default: null },
});

const { show: toast } = useToast();

const previa = computed(() => props.escopo === 'previa');
// Antes do inicio das aulas da turma a sala nao abre: so a data de inicio.
const aguardandoInicio = computed(() => !previa.value && props.turma?.aguardando_inicio === true);

// Contagem ate a sala abrir (00:00 do inicio das aulas, America/Sao_Paulo). Os segundos vem do
// servidor e sao ancorados no relogio do aparelho ao carregar: relogio adiantado ou atrasado nao
// muda a conta, e a suspensao do aparelho conta (Date.now segue andando).
const segundosRestantes = ref(null);
let fimDaContagem = 0;
let relogioDaContagem = null;
let ultimaRecarga = 0;

function atualizarContagem() {
  if (relogioDaContagem === null) return;
  segundosRestantes.value = Math.max(0, Math.ceil((fimDaContagem - Date.now()) / 1000));
  if (segundosRestantes.value > 0 || Date.now() - ultimaRecarga < RECARGA_DA_SALA_MS) return;

  ultimaRecarga = Date.now();
  router.reload();
}

// Turma pausada (agente de Turmas) tambem fecha a sala, mas sem data para abrir: so a mensagem.
const turmaPausada = computed(() => props.turma?.pausada === true);

function iniciarContagem() {
  window.clearInterval(relogioDaContagem);
  relogioDaContagem = null;
  const segundos = props.turma?.segundos_para_inicio;
  if (!aguardandoInicio.value || turmaPausada.value || typeof segundos !== 'number') {
    segundosRestantes.value = null;
    return;
  }

  fimDaContagem = Date.now() + segundos * 1000;
  relogioDaContagem = window.setInterval(atualizarContagem, 1000);
  atualizarContagem();
}

const partesDaContagem = computed(() => {
  const total = segundosRestantes.value ?? 0;
  const partes = [
    { rotulo: total >= 172800 ? 'dias' : 'dia', valor: Math.floor(total / 86400) },
    { rotulo: 'h', valor: Math.floor((total % 86400) / 3600) },
    { rotulo: 'min', valor: Math.floor((total % 3600) / 60) },
    { rotulo: 's', valor: total % 60 },
  ];
  return partes[0].valor > 0 ? partes : partes.slice(1);
});
const contagemPorExtenso = computed(() => partesDaContagem.value.map((p) => `${p.valor} ${p.rotulo}`).join(' '));

// Ao voltar a aba o intervalo pode ter ficado para tras: acerta na hora.
onMounted(() => {
  iniciarContagem();
  document.addEventListener('visibilitychange', atualizarContagem);
});
watch(() => [aguardandoInicio.value, turmaPausada.value, props.turma?.segundos_para_inicio], iniciarContagem);
onBeforeUnmount(() => {
  window.clearInterval(relogioDaContagem);
  relogioDaContagem = null;
  document.removeEventListener('visibilitychange', atualizarContagem);
});

const faixaDaTurma = computed(() => [props.turma?.varias ? props.turma.nome : null, props.turma?.prazo_rotulo].filter(Boolean).join(' · '));
const rotas = useRotasSala(props.escopo, props.escopo === 'portal' ? props.curso.slug : props.curso.id);

// Estado da trilha: nasce da pagina e e substituido pela resposta de cada progresso.
const estadoLocal = ref(props.estado);
watch(() => props.estado, (novo) => { estadoLocal.value = novo; });

// Etapa final (avaliacao do curso). O backend manda a situacao na carga; a
// trilha que fecha durante a visita (resposta do progresso/prova) libera a
// etapa aqui mesmo, sem recarregar. Na previa ela aparece aberta, sem envio.
const trilhaCompleta = computed(() => estadoLocal.value.total > 0 && estadoLocal.value.concluidos >= estadoLocal.value.total);
const concluido = computed(() => props.avaliacaoFinal?.concluido === true);
const situacaoAvaliacao = computed(() => {
  if (previa.value) return 'LIBERADA';
  if (props.avaliacaoFinal?.situacao === 'ENVIADA') return 'ENVIADA';
  if (props.avaliacaoFinal?.situacao === 'LIBERADA' || concluido.value || trilhaCompleta.value) return 'LIBERADA';
  return 'BLOQUEADA';
});
const faltam = computed(() => Math.max(0, estadoLocal.value.total - estadoLocal.value.concluidos));

// A avaliacao conta como uma etapa a mais: trilha completa sem avaliar nao
// mostra 100%. Mesma conta de EstadoTrilha::percentualDoCurso (backend).
const percentualCurso = computed(() => {
  const { total, concluidos } = estadoLocal.value;
  if (total === 0) return 0;
  const etapaFinal = situacaoAvaliacao.value === 'ENVIADA' || concluido.value ? 1 : 0;
  return Math.round((1000 * (concluidos + etapaFinal)) / (total + 1)) / 10;
});

watch(trilhaCompleta, (completa, antes) => {
  if (completa && !antes && !previa.value && situacaoAvaliacao.value !== 'ENVIADA' && !concluido.value) {
    toast('Você concluiu todos os módulos! A avaliação do curso foi liberada.', 'success');
  }
});

const itens = computed(() => estadoLocal.value.pastas.flatMap((pasta, indice) => pasta.itens.map((item) => ({
  ...item,
  pasta: pasta.titulo,
  pastaIndice: indice + 1,
}))));

const itemAtualId = ref(estadoLocal.value.proximo_item_id ?? itens.value[0]?.id ?? null);

// A sala aberta pela contagem (router.reload) mantem este componente: posiciona no item como na carga.
watch(aguardandoInicio, (aguardando, antes) => {
  if (antes && !aguardando) itemAtualId.value = estadoLocal.value.proximo_item_id ?? itens.value[0]?.id ?? null;
});

// Com a trilha cumprida (nada mais a fazer nos modulos) a sala abre direto na etapa final.
const avaliacaoAberta = ref(!previa.value && situacaoAvaliacao.value !== 'BLOQUEADA' && estadoLocal.value.proximo_item_id === null);

const indiceAtual = computed(() => itens.value.findIndex((i) => i.id === itemAtualId.value));
const itemAtual = computed(() => (avaliacaoAberta.value ? null : itens.value[indiceAtual.value] ?? null));
const ultimo = computed(() => itens.value[itens.value.length - 1] ?? null);
// Na previa o professor folheia sem trava; sem o campo (item antigo), vale a trava.
const segundosPorPagina = (item) => (previa.value || item?.exige_tempo_leitura === false ? 0 : SEGUNDOS_POR_PAGINA_PDF);
// A trilha nao abre item bloqueado; se a sala cair num mesmo assim, o cadeado fica no lugar do
// conteudo (o servidor recusa o arquivo). A prova tem a tela de bloqueio dela (ItemProva).
const itemBloqueado = computed(() => !previa.value && itemAtual.value?.liberado === false && itemAtual.value.tipo !== 'PROVA');
const anterior = computed(() => (avaliacaoAberta.value ? ultimo.value : itens.value[indiceAtual.value - 1] ?? null));
const proximo = computed(() => (avaliacaoAberta.value ? null : itens.value[indiceAtual.value + 1] ?? null));
// Depois do ultimo item vem a etapa final, que so abre com a trilha completa.
const proximoEhAvaliacao = computed(() => !avaliacaoAberta.value && proximo.value === null && itemAtual.value !== null);
const podeAvancar = computed(() => (proximoEhAvaliacao.value
  ? situacaoAvaliacao.value !== 'BLOQUEADA'
  : proximo.value?.liberado === true));

// Progresso (pagina do PDF ou segundo do video): um envio por pausa de 1 s.
let temporizador = null;
let pendente = null;
let falhou = false;
let retentativas = 0;

// Falha de rede nao pode perder o progresso (principalmente o da conclusao): reenfileira
// com recuo, a menos que ja exista um valor mais novo esperando.
function reenfileirar(url, posicao) {
  if (pendente || retentativas >= MAX_RETENTATIVAS) return;

  retentativas++;
  pendente = { url, posicao };
  temporizador = setTimeout(enviarPendente, ATRASO_RETENTATIVA_MS * retentativas);
}

async function enviarPendente() {
  clearTimeout(temporizador);
  temporizador = null;
  if (!pendente) return;

  const { url, posicao } = pendente;
  pendente = null;

  try {
    const { data } = await axios.post(url, { posicao });
    estadoLocal.value = data;
    falhou = false;
    retentativas = 0;
  } catch {
    if (!falhou) toast('Não foi possível salvar seu progresso agora. Você pode continuar lendo.', 'warning');
    falhou = true;
    reenfileirar(url, posicao);
  }
}

function registrarProgresso(item, valor) {
  const url = rotas.progresso(item.id);
  if (!url || valor <= item.posicao) return;

  if (pendente && pendente.url !== url) enviarPendente();
  pendente = { url, posicao: pendente?.url === url ? Math.max(pendente.posicao, valor) : valor };
  clearTimeout(temporizador);
  temporizador = setTimeout(enviarPendente, ATRASO_PROGRESSO_MS);
}

// Controle único de progresso dos vídeos: o item vem do id do evento, nunca do item aberto agora.
const progressoVideo = useProgressoVideo({
  resolverItem: (id) => itens.value.find((item) => item.id === id) ?? null,
  enviar: (item, segundos) => registrarProgresso(item, segundos),
});

// No celular a trilha fica recolhida (aberta so no desktop): ao escolher um item ela fecha e a
// tela rola ate o conteudo, que senao ficaria abaixo da lista inteira.
const trilhaAberta = ref(false);
const conteudo = ref(null);

async function irParaConteudo() {
  trilhaAberta.value = false;
  await nextTick();
  const reduzido = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  conteudo.value?.scrollIntoView({ behavior: reduzido ? 'auto' : 'smooth', block: 'start' });
}

function selecionar(id) {
  enviarPendente();
  avaliacaoAberta.value = false;
  itemAtualId.value = id;
  irParaConteudo();
}

// Bloqueada tambem abre: mostra o cadeado e o que falta para liberar.
function abrirAvaliacao() {
  enviarPendente();
  avaliacaoAberta.value = true;
  irParaConteudo();
}

// Por que o "Proximo" esta desabilitado (null quando esta liberado).
const motivoProximo = computed(() => {
  if (podeAvancar.value || itemAtual.value === null) return null;
  if (itemBloqueado.value) return 'Conclua os itens anteriores para continuar.';
  if (proximoEhAvaliacao.value) return 'A avaliação do curso abre quando você concluir todos os itens.';
  if (proximo.value && proximo.value.tipo === 'PROVA') return 'Conclua antes os demais itens obrigatórios desta pasta para liberar a prova.';
  // Leitura e video obrigatorios seguem em ordem (TrilhaService): o que segura e o item aberto.
  const atual = itemAtual.value;
  if (atual.obrigatorio && atual.status !== 'CONCLUIDO' && ['PDF', 'VIDEO'].includes(atual.tipo)) return 'Conclua este item para liberar o próximo.';

  return 'Conclua os itens obrigatórios desta pasta para liberar o próximo.';
});

function avancar() {
  if (proximoEhAvaliacao.value) abrirAvaliacao();
  else selecionar(proximo.value.id);
}

onBeforeUnmount(enviarPendente);
</script>

<template>
  <div class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800/80">
    <div class="flex items-center gap-3 bg-slate-900 px-4 py-3 text-white">
      <Heading :level="1" class="min-w-0 flex-1 truncate text-sm font-bold sm:text-base">
        {{ curso.titulo }}
        <span v-if="versaoRotulo" class="ml-1.5 rounded bg-white/15 px-1.5 py-0.5 text-[11px] font-semibold">{{ versaoRotulo }}</span>
      </Heading>
      <span class="rounded-full bg-amber-500 px-2.5 py-0.5 text-xs font-semibold">{{ Math.round(percentualCurso) }}%</span>
      <Link :href="rotas.fechar()" class="text-xs hover:underline">Fechar &#10005;</Link>
    </div>

    <div v-if="previa" class="bg-amber-100 px-4 py-2 text-center text-sm font-medium text-amber-800">
      Pré-visualização: o progresso não é salvo
    </div>

    <div v-if="aguardandoInicio" class="flex min-h-[320px] flex-col items-center justify-center gap-3 p-8 text-center">
      <CalendarDaysIcon class="h-10 w-10 text-slate-400 dark:text-slate-500" aria-hidden="true" />
      <Heading :level="2" class="text-base font-semibold text-slate-800 dark:text-slate-100">{{ curso.titulo }}</Heading>
      <p v-if="turma.varias" class="text-sm text-slate-500 dark:text-slate-400">{{ turma.nome }}</p>
      <p class="max-w-md text-sm text-slate-600 dark:text-slate-300">{{ turma.mensagem_inicio }}</p>

      <template v-if="segundosRestantes !== null">
        <div v-if="segundosRestantes > 0" class="mt-2 flex flex-col items-center gap-2" role="timer" :aria-label="`A sala abre em ${contagemPorExtenso}`">
          <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400" aria-hidden="true">A sala abre em</p>
          <div class="flex items-stretch gap-2" aria-hidden="true">
            <div
              v-for="parte in partesDaContagem"
              :key="parte.rotulo"
              class="flex min-w-[3.5rem] flex-col items-center rounded-lg bg-slate-900 px-2 py-2 text-white dark:bg-slate-700"
            >
              <span class="text-xl font-bold tabular-nums sm:text-2xl">{{ String(parte.valor).padStart(2, '0') }}</span>
              <span class="text-[11px] text-slate-300">{{ parte.rotulo }}</span>
            </div>
          </div>
        </div>
        <p v-else class="text-sm font-medium text-slate-700 dark:text-slate-200" role="status">Abrindo a sala...</p>
      </template>
    </div>

    <div v-else-if="faixaDaTurma" class="border-b border-slate-200 bg-slate-50 px-4 py-2 text-xs text-slate-600 dark:border-slate-700 dark:bg-slate-900/40 dark:text-slate-300">
      {{ faixaDaTurma }}
    </div>

    <!-- Tela estreita: a linha do botao da trilha fica com a altura dele e o conteudo ocupa o resto (sem faixa vazia);
         a altura minima so vale com a trilha ao lado: no celular quem define a altura e o proprio conteudo. -->
    <div v-if="!aguardandoInicio" class="grid grid-cols-1 lg:min-h-[520px] grid-rows-[auto_1fr] lg:grid-cols-[300px_1fr] lg:grid-rows-none">
      <div class="min-w-0">
        <button
          type="button"
          class="flex min-h-[44px] w-full items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-2 text-left text-sm font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-900/40 dark:text-slate-200 lg:hidden"
          :aria-expanded="trilhaAberta"
          aria-controls="trilha-do-curso"
          @click="trilhaAberta = !trilhaAberta"
        >
          <span>Conteúdo do curso ({{ itens.length }} {{ itens.length === 1 ? 'item' : 'itens' }})</span>
          <span aria-hidden="true">{{ trilhaAberta ? '&#9650;' : '&#9660;' }}</span>
        </button>
      <TrilhaLateral
        id="trilha-do-curso"
        class="lg:!block"
        :class="trilhaAberta ? 'block' : 'hidden'"
        :estado="estadoLocal"
        :item-atual-id="avaliacaoAberta ? null : itemAtualId"
        :percentual="percentualCurso"
        :avaliacao="situacaoAvaliacao"
        :concluido="concluido"
        :avaliacao-aberta="avaliacaoAberta"
        @selecionar="selecionar"
        @abrir-avaliacao="abrirAvaliacao"
      />
      </div>

      <div ref="conteudo" class="flex min-w-0 scroll-mt-2 flex-col">
        <template v-if="avaliacaoAberta">
          <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-5 py-3 text-xs text-slate-500 dark:border-slate-700 dark:text-slate-400">
            <span>Etapa final &rsaquo;</span>
            <b class="text-slate-800 dark:text-slate-100">Avaliação do curso</b>
          </div>

          <EtapaAvaliacao
            :situacao="situacaoAvaliacao"
            :avaliacao-final="avaliacaoFinal"
            :notas="notasAvaliacao"
            :relevancias="notasRelevancia"
            :faltam="faltam"
            :url-avaliar="rotas.avaliacao()"
            :url-certificado="rotas.certificado"
            :previa="previa"
          />
        </template>

        <template v-else-if="itemAtual">
          <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-5 py-3 text-xs text-slate-500 dark:border-slate-700 dark:text-slate-400">
            <span>Pasta {{ itemAtual.pastaIndice }} · {{ itemAtual.pasta }} &rsaquo;</span>
            <b class="min-w-0 break-words text-slate-800 dark:text-slate-100">{{ itemAtual.titulo }}</b>
            <span
              v-if="itemAtual.data_rotulo"
              class="rounded px-1.5 py-0.5 text-[11px]"
              :class="itemAtual.data_e_abertura
                ? 'bg-amber-100 font-semibold text-amber-700 dark:bg-amber-500/10 dark:text-amber-400'
                : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'"
            >{{ itemAtual.data_e_abertura ? `Abre ${itemAtual.data_rotulo}` : itemAtual.data_rotulo }}</span>
          </div>

          <!-- Descricao do item (texto rico do professor); o projeto a mostra no proprio corpo. -->
          <div
            v-if="itemAtual.descricao && itemAtual.tipo !== 'PROJETO' && !itemBloqueado"
            class="max-h-48 overflow-y-auto border-b border-slate-200 px-5 py-3 dark:border-slate-700"
          >
            <TextoRico :html="itemAtual.descricao" />
          </div>

          <div v-if="itemBloqueado" class="flex flex-1 flex-col items-center justify-center gap-3 p-8 text-center">
            <LockClosedIcon class="h-10 w-10 text-slate-400 dark:text-slate-500" aria-hidden="true" />
            <p class="text-base font-semibold text-slate-800 dark:text-slate-100">Este conteúdo ainda está bloqueado</p>
            <p class="max-w-md text-sm text-slate-500 dark:text-slate-400">Conclua os itens anteriores para liberar este conteúdo.</p>
          </div>

          <VisualizadorPdf
            v-else-if="itemAtual.tipo === 'PDF' && itemAtual.tem_arquivo"
            :key="itemAtual.id"
            :url="rotas.arquivo(itemAtual.id)"
            :formato="itemAtual.formato ?? 'PDF'"
            :posicao-inicial="itemAtual.posicao"
            :total-paginas="itemAtual.total_paginas ?? 1"
            :concluido="itemAtual.status === 'CONCLUIDO'"
            :segundos-por-pagina="segundosPorPagina(itemAtual)"
            @pagina="registrarProgresso(itemAtual, $event)"
          />
          <PlayerVideo
            v-else-if="itemAtual.tipo === 'VIDEO' && itemAtual.video?.url_master"
            :key="itemAtual.id"
            :item-id="itemAtual.id"
            :url-master="itemAtual.video.url_master"
            :posicao-inicial="itemAtual.posicao"
            :concluido="itemAtual.status === 'CONCLUIDO'"
            :url-progresso="rotas.progresso(itemAtual.id) ?? ''"
            :url-pulso="rotas.pulso() ?? ''"
            @posicao="progressoVideo.aoPosicao"
            @terminou="progressoVideo.aoTerminar"
          />
          <p v-else-if="itemAtual.tipo === 'VIDEO'" class="p-6 text-sm text-slate-500">
            Vídeo em preparação<template v-if="itemAtual.video?.status_label">: {{ itemAtual.video.status_label }}</template>
          </p>
          <ItemProva
            v-else-if="itemAtual.tipo === 'PROVA'"
            :key="itemAtual.id"
            :item="itemAtual"
            :urls="rotas.prova(itemAtual.id)"
            @estado="estadoLocal = $event"
            @revisar="anterior && selecionar(anterior.id)"
          />
          <ItemProjeto
            v-else-if="itemAtual.tipo === 'PROJETO'"
            :key="itemAtual.id"
            :item="itemAtual"
            :url-entrega="rotas.entrega(itemAtual.id)"
            :url-arquivo="rotas.arquivo(itemAtual.id, true)"
          />
          <p v-else class="p-6 text-sm text-slate-500">Este item ainda não tem arquivo.</p>
        </template>
        <p v-else class="p-6 text-sm text-slate-500">Este curso ainda não tem conteúdo.</p>

        <div class="mt-auto flex items-center gap-3 border-t border-slate-200 px-5 py-3 text-xs dark:border-slate-700">
          <Button variant="outline" size="sm" :disabled="!anterior" @click="selecionar(anterior.id)">&lsaquo; Anterior</Button>
          <span class="flex-1 text-center text-slate-500 dark:text-slate-400" aria-live="polite">
            <template v-if="motivoProximo">{{ motivoProximo }}</template>
            <template v-else-if="!previa && itemAtual?.tipo === 'PDF' && itemAtual.posicao > 1">Retoma na página em que você parou</template>
          </span>
          <Button size="sm" :disabled="!podeAvancar" :title="motivoProximo ?? undefined" @click="avancar">{{ proximoEhAvaliacao ? 'Avaliar o curso' : 'Próximo' }} &rsaquo;</Button>
        </div>
      </div>
    </div>
  </div>
</template>
