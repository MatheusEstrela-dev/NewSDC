<script setup>
/**
 * Leitor paginado do material de aula na sala: PDF (pdf.js, em canvas) ou apresentacao PPTX
 * (pptx-renderer, em DOM). So o motor muda; pagina, tempo minimo de leitura, zoom, tela cheia e
 * progresso sao os mesmos, e nenhum dos dois oferece download.
 *
 * O slide cabe na largura e na altura da tela (o PDF segue a escala fixa: uma pagina em pe
 * ajustada a altura ficaria ilegivel). Acima de 100% o material fica centralizado e rola nos
 * dois sentidos: margem automatica num flex, que centraliza com folga e nao corta o que vaza.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { ArrowsPointingInIcon, ArrowsPointingOutIcon } from '@heroicons/vue/24/outline';
import { usePdf } from '@/Composables/treinamento/usePdf';
import { useApresentacao } from '@/Composables/treinamento/useApresentacao';
import { useBloqueioDeRolagem } from '@/Composables/ui/useBloqueioDeRolagem';

const props = defineProps({
  url: { type: String, required: true },
  // PDF ou PPTX (EstadoItem.formato); a sala recria o leitor a cada item.
  formato: { type: String, default: 'PDF' },
  posicaoInicial: { type: Number, default: 0 },
  totalPaginas: { type: Number, default: 1 },
  concluido: { type: Boolean, default: false },
  // Tempo minimo em cada pagina ainda nao lida; 0 desliga (previa do professor).
  segundosPorPagina: { type: Number, default: 0 },
});

const emit = defineEmits(['pagina']);

const ehApresentacao = props.formato === 'PPTX';
const { abrirDocumento, renderizarPagina } = ehApresentacao ? useApresentacao() : usePdf();

const ANEL_RAIO = 9;
const ANEL_CIRCUNFERENCIA = 2 * Math.PI * ANEL_RAIO;
const TICK_MS = 250;

const ZOOM_MIN = 0.6;
const ZOOM_MAX = 2.4;
const ZOOM_PASSO = 0.2;
const ZOOM_BASE = 1.2;

// Fora da tela cheia, a altura do slide desconta o que fica fora do leitor com ele rolado ate o
// topo: a barra fixa do sistema e a navegacao da sala (Anterior/Proximo). A barra do leitor e medida.
const RESERVA_FORA_DO_LEITOR_PX = 120;
const ALTURA_MINIMA_DO_SLIDE_PX = 160;

const canvas = ref(null);
// Onde a apresentacao e desenhada (o PDF usa o canvas).
const alvo = ref(null);
const raiz = ref(null);
const barra = ref(null);
const area = ref(null);
const carregando = ref(true);
const erro = ref(false);
const zoom = ref(ZOOM_BASE);
const total = ref(Math.max(1, props.totalPaginas));
const pagina = ref(Math.min(Math.max(1, props.posicaoInicial), total.value));

// Leitura minima: a pagina que o aluno alcanca pela primeira vez segura a
// seta de avancar ate cumprir o tempo. So conta com a aba visivel, e a
// ultima pagina so e registrada (o que conclui o item) depois do tempo dela.
const exigeTempo = computed(() => props.segundosPorPagina > 0 && !props.concluido);
const liberadaAte = ref(exigeTempo.value ? Math.min(Math.max(1, props.posicaoInicial), total.value) : Number.MAX_SAFE_INTEGER);
const decorridoMs = ref(0);

const emLeituraMinima = computed(() => exigeTempo.value && !carregando.value && !erro.value && pagina.value >= liberadaAte.value);
const restante = computed(() => Math.max(0, Math.ceil(props.segundosPorPagina - decorridoMs.value / 1000)));
// Para leitor de tela: anuncia em degraus de 10 s (anunciar a cada segundo seria ruido).
const restanteAnunciado = computed(() => Math.ceil(restante.value / 10) * 10);
const fracaoRestante = computed(() => Math.max(0, 1 - decorridoMs.value / (props.segundosPorPagina * 1000)));

const zoomPercentual = computed(() => Math.round((zoom.value / ZOOM_BASE) * 100));
const temAnterior = computed(() => pagina.value > 1);
const temProxima = computed(() => pagina.value < total.value && !emLeituraMinima.value);

// ---- Tela cheia ---------------------------------------------------------
// Nativa quando o navegador deixa; senao (iPhone) a raiz cobre a janela com fixed inset-0.
const telaCheiaNativa = ref(false);
const telaCheiaSimulada = ref(false);
const emTelaCheia = computed(() => telaCheiaNativa.value || telaCheiaSimulada.value);
useBloqueioDeRolagem(() => telaCheiaSimulada.value);

const elementoEmTelaCheia = () => document.fullscreenElement ?? document.webkitFullscreenElement ?? null;

function aoMudarTelaCheia() {
  telaCheiaNativa.value = raiz.value !== null && elementoEmTelaCheia() === raiz.value;
}

async function entrarEmTelaCheia() {
  const elemento = raiz.value;
  const pedir = elemento?.requestFullscreen ?? elemento?.webkitRequestFullscreen;
  if (pedir && (document.fullscreenEnabled || document.webkitFullscreenEnabled)) {
    try {
      await pedir.call(elemento);
      return;
    } catch {
      // Recusada (permissao, iframe): segue para a simulada.
    }
  }
  telaCheiaSimulada.value = true;
}

function sairDaTelaCheia() {
  if (telaCheiaSimulada.value) {
    telaCheiaSimulada.value = false;
    return;
  }
  (document.exitFullscreen ?? document.webkitExitFullscreen)?.call(document);
}

const alternarTelaCheia = () => (emTelaCheia.value ? sairDaTelaCheia() : entrarEmTelaCheia());

// Em tela cheia as setas passam os slides/paginas; Esc sai da simulada (a nativa o navegador trata).
function aoTeclar(evento) {
  if (!emTelaCheia.value || evento.target?.closest?.('input, textarea, select, [contenteditable]')) return;
  if (evento.key === 'Escape' && telaCheiaSimulada.value) sairDaTelaCheia();
  else if ((evento.key === 'ArrowRight' || evento.key === 'PageDown') && temProxima.value) irPara(pagina.value + 1);
  else if ((evento.key === 'ArrowLeft' || evento.key === 'PageUp') && temAnterior.value) irPara(pagina.value - 1);
  else return;
  evento.preventDefault();
}

// ---- Espaco do slide (so PPTX) ------------------------------------------
// Largura que cabe na area e na altura disponivel; o zoom multiplica so depois.
const larguraQueCabe = ref(0);
const larguraDoSlide = computed(() => (larguraQueCabe.value ? Math.floor((larguraQueCabe.value * zoomPercentual.value) / 100) : 0));
const alturaMaximaDaArea = ref(null);
let observador = null;

function medirEspaco() {
  const elemento = area.value;
  if (!ehApresentacao || !elemento || !documento?.proporcao) return;

  const estilo = window.getComputedStyle(elemento);
  const folgaX = parseFloat(estilo.paddingLeft) + parseFloat(estilo.paddingRight);
  const folgaY = parseFloat(estilo.paddingTop) + parseFloat(estilo.paddingBottom);
  // Largura com a barra de rolagem: o zoom acima de 100% faz a barra aparecer, e a conta nao pode mudar por isso.
  const largura = elemento.getBoundingClientRect().width - folgaX;

  let altura;
  if (emTelaCheia.value) {
    altura = elemento.clientHeight - folgaY;
    alturaMaximaDaArea.value = null;
  } else {
    // Altura estavel da janela (a do celular nao muda quando a barra de endereco entra e sai).
    const janela = document.documentElement.clientHeight || window.innerHeight;
    const reservada = RESERVA_FORA_DO_LEITOR_PX + (barra.value?.offsetHeight ?? 0);
    altura = Math.max(ALTURA_MINIMA_DO_SLIDE_PX, janela - reservada - folgaY);
    alturaMaximaDaArea.value = Math.round(altura + folgaY);
  }

  const cabe = Math.floor(Math.min(largura, altura * documento.proporcao));
  if (cabe > 0 && cabe !== larguraQueCabe.value) larguraQueCabe.value = cabe;
}

let relogio = null;
// O tempo vem de timestamps (aba em segundo plano atrasa o intervalo, mas nao o relogio): `marca` e
// o inicio do trecho visivel em curso e `acumulado` o que ja foi contado nesta pagina.
let marca = null;
let acumulado = 0;

function zerarContagem() {
  marca = null;
  acumulado = 0;
  decorridoMs.value = 0;
}

function contar() {
  const agora = Date.now();
  if (!emLeituraMinima.value || document.hidden) {
    if (marca !== null) {
      acumulado += agora - marca;
      marca = null;
    }
    return;
  }

  marca ??= agora;
  decorridoMs.value = acumulado + (agora - marca);
  if (decorridoMs.value < props.segundosPorPagina * 1000) return;

  zerarContagem();
  if (pagina.value < total.value) {
    liberadaAte.value = Math.min(pagina.value + 1, total.value);
  } else {
    liberadaAte.value = Number.MAX_SAFE_INTEGER;
    emit('pagina', pagina.value);
  }
}

function deveRegistrar(numero) {
  return !exigeTempo.value || numero < total.value;
}

let documento = null;
let tarefa = null;
let desmontado = false;
let geracao = 0;
let fila = Promise.resolve();

// Renders em serie: cada chamada cancela a anterior, espera ela terminar e so
// entao usa o canvas. Chamadas superadas por uma mais nova nao fazem nada.
function desenhar() {
  const minha = ++geracao;
  tarefa?.cancel();

  fila = fila.then(async () => {
    const destino = ehApresentacao ? alvo.value : canvas.value;
    if (minha !== geracao || desmontado || !documento || !destino) return;
    try {
      tarefa = await renderizarPagina(documento, pagina.value, destino, zoom.value, zoomPercentual.value);
      await tarefa.promise;
    } catch (e) {
      if (e?.name !== 'RenderingCancelledException' && minha === geracao && !desmontado) erro.value = true;
    }
  });

  return fila;
}

function irPara(numero) {
  pagina.value = Math.min(Math.max(1, numero), total.value);
}

function ajustarZoom(delta) {
  zoom.value = Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, Math.round((zoom.value + delta) * 10) / 10));
}

onMounted(async () => {
  document.addEventListener('fullscreenchange', aoMudarTelaCheia);
  document.addEventListener('webkitfullscreenchange', aoMudarTelaCheia);
  document.addEventListener('keydown', aoTeclar);

  let aberto = null;
  try {
    aberto = await abrirDocumento(props.url, alvo.value);
    if (desmontado) {
      aberto.destroy();
      return;
    }
    documento = aberto;
    total.value = documento.numPages;
    pagina.value = Math.min(pagina.value, total.value);
    liberadaAte.value = Math.min(liberadaAte.value, total.value);
    carregando.value = false;
    if (deveRegistrar(pagina.value)) emit('pagina', pagina.value);
    relogio = window.setInterval(contar, TICK_MS);
    document.addEventListener('visibilitychange', contar);
    if (ehApresentacao) {
      // O alvo ganha a largura certa antes do primeiro desenho: o slide nasce no tamanho final.
      medirEspaco();
      await nextTick();
      if (desmontado) return;
      observador = new ResizeObserver(() => medirEspaco());
      observador.observe(raiz.value);
      window.addEventListener('resize', medirEspaco);
    }
    await desenhar();
  } catch {
    if (desmontado) return;
    erro.value = true;
    carregando.value = false;
  }
});

watch(pagina, (n) => {
  zerarContagem();
  if (deveRegistrar(n)) emit('pagina', n);
  desenhar();
});
// No PPTX o zoom so muda a largura do alvo (a biblioteca redesenha sozinha); o PDF redesenha.
watch(zoom, () => {
  if (!ehApresentacao) desenhar();
});
// A area muda de tamanho ao entrar e sair da tela cheia: mede depois que o DOM assentar.
watch(emTelaCheia, async () => {
  await nextTick();
  medirEspaco();
});

onBeforeUnmount(() => {
  window.clearInterval(relogio);
  document.removeEventListener('visibilitychange', contar);
  document.removeEventListener('fullscreenchange', aoMudarTelaCheia);
  document.removeEventListener('webkitfullscreenchange', aoMudarTelaCheia);
  document.removeEventListener('keydown', aoTeclar);
  window.removeEventListener('resize', medirEspaco);
  observador?.disconnect();
  desmontado = true;
  geracao++;
  tarefa?.cancel();
  documento?.destroy();
});
</script>

<template>
  <div
    ref="raiz"
    class="flex min-h-0 flex-1 flex-col"
    :class="{ 'h-full w-full bg-slate-900': telaCheiaNativa, 'fixed inset-0 z-[9990] bg-slate-900': telaCheiaSimulada }"
  >
    <div ref="barra" class="flex flex-wrap items-center justify-center gap-3 bg-slate-700 px-3 py-2 text-xs text-white">
      <button type="button" class="rounded px-2 py-1 hover:bg-slate-600 disabled:opacity-40" :disabled="!temAnterior" :aria-label="ehApresentacao ? 'Slide anterior' : 'Página anterior'" @click="irPara(pagina - 1)">&lsaquo;</button>
      <span>{{ ehApresentacao ? 'slide' : 'pág.' }} {{ pagina }} / {{ total }}</span>
      <button type="button" class="rounded px-2 py-1 hover:bg-slate-600 disabled:opacity-40" :disabled="!temProxima" :aria-label="ehApresentacao ? 'Próximo slide' : 'Próxima página'" @click="irPara(pagina + 1)">&rsaquo;</button>
      <span
        v-if="emLeituraMinima"
        class="relative inline-flex h-7 w-7 items-center justify-center"
        role="timer"
        :aria-label="`Leitura mínima: faltam ${restante} segundos ${ehApresentacao ? 'neste slide' : 'nesta página'}`"
        :title="pagina < total ? `Avance em ${restante}s` : `Conclui em ${restante}s`"
      >
        <svg class="absolute inset-0 h-7 w-7 -rotate-90" viewBox="0 0 22 22" aria-hidden="true">
          <circle cx="11" cy="11" :r="ANEL_RAIO" fill="none" stroke-width="2.5" class="stroke-slate-500" />
          <circle
            cx="11"
            cy="11"
            :r="ANEL_RAIO"
            fill="none"
            stroke-width="2.5"
            stroke-linecap="round"
            class="anel-leitura stroke-amber-400"
            :stroke-dasharray="ANEL_CIRCUNFERENCIA"
            :stroke-dashoffset="ANEL_CIRCUNFERENCIA * (1 - fracaoRestante)"
          />
        </svg>
        <span class="relative text-[10px] font-bold tabular-nums">{{ restante }}</span>
      </span>
      <span v-if="emLeituraMinima" class="text-amber-200" aria-hidden="true">
        Leitura mínima: aguarde {{ restante }} s para {{ pagina < total ? 'avançar' : 'concluir' }}
      </span>
      <span v-if="emLeituraMinima" class="sr-only" role="status" aria-live="polite">
        Leitura mínima: faltam cerca de {{ restanteAnunciado }} segundos para {{ pagina < total ? 'avançar' : 'concluir' }}.
      </span>
      <span class="hidden h-4 w-px bg-slate-500 sm:inline-block" />
      <button type="button" class="rounded px-2 py-1 hover:bg-slate-600 disabled:opacity-40" :disabled="zoom <= ZOOM_MIN" aria-label="Diminuir zoom" @click="ajustarZoom(-ZOOM_PASSO)">&minus;</button>
      <span>{{ zoomPercentual }}%</span>
      <button type="button" class="rounded px-2 py-1 hover:bg-slate-600 disabled:opacity-40" :disabled="zoom >= ZOOM_MAX" aria-label="Aumentar zoom" @click="ajustarZoom(ZOOM_PASSO)">+</button>
      <span class="hidden h-4 w-px bg-slate-500 sm:inline-block" />
      <button
        type="button"
        class="inline-flex items-center gap-1 rounded px-2 py-1 hover:bg-slate-600"
        :aria-pressed="emTelaCheia"
        :title="emTelaCheia ? 'Sair da tela cheia' : 'Tela cheia'"
        @click="alternarTelaCheia"
      >
        <component :is="emTelaCheia ? ArrowsPointingInIcon : ArrowsPointingOutIcon" class="h-4 w-4" aria-hidden="true" />
        <span class="sr-only sm:not-sr-only">{{ emTelaCheia ? 'Sair da tela cheia' : 'Tela cheia' }}</span>
      </button>
    </div>

    <!-- Flex com margem automatica no filho: centraliza com folga e, quando o zoom passa da area, rola nos dois sentidos. -->
    <div
      ref="area"
      class="relative flex flex-1 overflow-auto bg-slate-500 p-2 dark:bg-slate-900 sm:p-4"
      :class="emTelaCheia ? 'min-h-0' : 'min-h-[180px] sm:min-h-[320px]'"
      :style="alturaMaximaDaArea && !emTelaCheia ? { maxHeight: `${alturaMaximaDaArea}px` } : null"
    >
      <p v-if="carregando" class="absolute inset-0 flex items-center justify-center text-sm text-white">
        Carregando {{ ehApresentacao ? 'a apresentação' : 'o PDF' }}...
      </p>
      <p v-else-if="erro" class="m-auto text-sm text-white">
        Não foi possível exibir {{ ehApresentacao ? 'esta apresentação' : 'este PDF' }}. Recarregue a página; se continuar, fale com o gestor do curso.
      </p>
      <!-- A apresentacao precisa do alvo visivel ja ao abrir: a largura dele define a escala do slide.
           Sem sombra propria: a biblioteca ja desenha a do slide, no tamanho exato dele. -->
      <div
        v-if="ehApresentacao"
        v-show="!erro"
        ref="alvo"
        class="m-auto shrink-0"
        :style="larguraDoSlide ? { width: `${larguraDoSlide}px` } : { width: '100%' }"
      />
      <canvas v-else v-show="!carregando && !erro" ref="canvas" class="mx-auto shrink-0 self-start bg-white shadow-lg" />
    </div>
  </div>
</template>

<style scoped>
.anel-leitura {
  transition: stroke-dashoffset 250ms linear;
}

@media (prefers-reduced-motion: reduce) {
  .anel-leitura {
    transition: none;
  }
}
</style>
