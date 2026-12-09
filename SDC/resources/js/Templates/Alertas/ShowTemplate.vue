<script setup>
import Button from '@/Components/Atoms/Button/Button.vue';
import CanalAlertaChip from '@/Components/Atoms/Alertas/CanalAlertaChip.vue';
import StatusAlertaBadge from '@/Components/Atoms/Alertas/StatusAlertaBadge.vue';
import MapaDoAlerta from '@/Components/Molecules/Alertas/MapaDoAlerta.vue';
import MunicipiosAtingidos from '@/Components/Molecules/Alertas/MunicipiosAtingidos.vue';
import ListEmptyState from '@/Components/Molecules/ListEmptyState.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import { formatarArea, formatarDataHora, formatarVigencia } from '@/Composables/useFormatoAlerta';
import { usePermissions } from '@/Composables/usePermissions';
import { moduleIcon } from '@/Support/moduleIcons';
import {
  ChatBubbleBottomCenterTextIcon,
  ClipboardDocumentListIcon,
  LockClosedIcon,
  MapIcon,
  MegaphoneIcon,
  PaperAirplaneIcon,
} from '@heroicons/vue/24/outline';
import { computed, ref } from 'vue';

const props = defineProps({
  alerta: { type: Object, required: true },
  bbox: { type: Object, default: null },
  cor: { type: String, default: '#dc2626' },
  disparoHabilitado: { type: Boolean, default: false },
  motivoBloqueio: { type: String, default: null },
});

const { can } = usePermissions();

// O botao so aparece para quem pode disparar: para os demais, um botao
// travado com motivo tecnico seria ruido sobre algo que nunca vai usar.
const podeEnviar = computed(() => can('alertas.disparos.enviar'));

const titulo = computed(() => `${props.alerta.dominio_rotulo} · nível ${props.alerta.nivel_rotulo}`);
const descricao = computed(() => `Alerta #${props.alerta.id} · vigência de ${formatarVigencia(props.alerta.vigencia_inicio, props.alerta.vigencia_fim)}`);

// AlertaResource manda a geometria crua; o MapaDoAlerta espera Feature, com o
// rotulo do poligono no properties.nome.
const areas = computed(() => props.alerta.feicoes.map((f) => ({
  type: 'Feature',
  properties: {
    id: f.id,
    nome: f.nome ?? `Área ${f.ordem} - ${formatarArea(f.area_km2)}`,
    area_km2: f.area_km2,
  },
  geometry: f.geojson,
})));

const resumoDaArea = computed(() => [
  { rotulo: 'Polígonos', valor: props.alerta.feicoes.length },
  { rotulo: 'Área total', valor: formatarArea(props.alerta.area_km2) },
  { rotulo: 'Municípios', valor: props.alerta.total_municipios },
]);

// Hash curto na tela, inteiro no title: basta para conferir com o arquivo e
// nao estoura a coluna estreita.
const hashCurto = computed(() => (props.alerta.arquivo_hash ? `${props.alerta.arquivo_hash.slice(0, 12)}…` : '-'));

const copiado = ref(false);

async function copiarMensagem() {
  await navigator.clipboard.writeText(props.alerta.mensagem ?? '');
  copiado.value = true;
  setTimeout(() => { copiado.value = false; }, 2000);
}

// Vocabulario do CHECK ck_alerta_envios_status/operacao. Cor fica aqui, nunca
// no PHP (Tailwind nao escaneia app/**/*.php).
const STATUS_ENVIO = {
  pendente: { rotulo: 'Pendente', ponto: 'bg-slate-400' },
  enviando: { rotulo: 'Enviando', ponto: 'bg-sky-500' },
  aceito: { rotulo: 'Aceito pelo provedor', ponto: 'bg-emerald-500' },
  falhou: { rotulo: 'Falhou', ponto: 'bg-red-500' },
};
const OPERACAO = { envio: 'Envio', cancelamento: 'Cancelamento' };

const envios = computed(() => props.alerta.envios.map((e) => ({
  ...e,
  operacao_rotulo: OPERACAO[e.operacao] ?? e.operacao,
  status_rotulo: STATUS_ENVIO[e.status]?.rotulo ?? e.status,
  ponto: STATUS_ENVIO[e.status]?.ponto ?? STATUS_ENVIO.pendente.ponto,
})));

const CARTAO = 'rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6 dark:border-slate-700/50 dark:bg-slate-900/40';
const TITULO = 'flex items-center gap-2 text-sm font-semibold text-slate-900 dark:text-slate-100';
const ICONE_TITULO = 'h-5 w-5 shrink-0 text-slate-400';
const DT = 'text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400';
const DD = 'mt-1 text-sm text-slate-900 dark:text-slate-100 [overflow-wrap:anywhere]';
</script>

<template>
  <div class="w-full pb-8">
    <PageHeader
      :title="titulo"
      :description="descricao"
      :icon="MegaphoneIcon"
      :icon-image="moduleIcon('alertas')"
      variant="gradient"
    >
      <template #actions>
        <StatusAlertaBadge :status="alerta.status" :rotulo="alerta.status_rotulo" />
        <Button
          v-if="podeEnviar"
          variant="danger"
          size="md"
          :icon="PaperAirplaneIcon"
          :disabled="!disparoHabilitado"
          :title="motivoBloqueio || null"
        >
          Disparar alerta
        </Button>
      </template>
    </PageHeader>

    <!--
      Motivo do bloqueio escrito na pagina, nao so no title: botao desabilitado
      nao recebe hover em todo navegador, e no celular nao ha hover nenhum. Um
      botao que parece funcionar e nao envia e pior que um travado que explica.
    -->
    <div
      v-if="podeEnviar && !disparoHabilitado && motivoBloqueio"
      class="mb-6 flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-700/60 dark:bg-amber-900/20 dark:text-amber-300"
    >
      <LockClosedIcon class="h-5 w-5 shrink-0" />
      <div class="min-w-0">
        <p class="font-semibold">Disparo travado</p>
        <p>{{ motivoBloqueio }}</p>
      </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-5">
      <!-- Area: mapa, resumo e municipios. -->
      <section :class="[CARTAO, 'min-w-0 lg:col-span-3']">
        <h2 :class="[TITULO, 'mb-4']">
          <MapIcon :class="ICONE_TITULO" />
          Área do alerta
        </h2>

        <MapaDoAlerta :areas="areas" :bbox="bbox" :cor="cor" altura="h-[300px] sm:h-[380px] lg:h-[440px]" />

        <dl class="mt-4 grid grid-cols-3 gap-3">
          <div
            v-for="item in resumoDaArea"
            :key="item.rotulo"
            class="min-w-0 rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800/50"
          >
            <dt :class="DT">{{ item.rotulo }}</dt>
            <dd class="mt-0.5 truncate text-lg font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ item.valor }}</dd>
          </div>
        </dl>

        <div class="mt-6 border-t border-slate-200 pt-4 dark:border-slate-700/50">
          <MunicipiosAtingidos :municipios="alerta.municipios" :criterio="alerta.criterio_municipios" />
        </div>
      </section>

      <!--
        Coluna de leitura. No celular vem ANTES do mapa (order-first): a
        mensagem e o que foi dito a populacao, e o mapa de 300px mais a lista
        de municipios a empurravam para baixo da dobra.
      -->
      <div class="order-first min-w-0 space-y-6 lg:order-none lg:col-span-2">
        <section :class="CARTAO">
          <div class="mb-4 flex items-center justify-between gap-2">
            <h2 :class="TITULO">
              <ChatBubbleBottomCenterTextIcon :class="ICONE_TITULO" />
              Mensagem
            </h2>
            <button
              type="button"
              class="text-xs font-semibold text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300"
              @click="copiarMensagem"
            >
              {{ copiado ? 'Mensagem copiada' : 'Copiar' }}
            </button>
          </div>

          <!-- Borda na cor do dominio, a mesma do poligono no mapa. -->
          <blockquote
            class="whitespace-pre-wrap rounded-r-lg border-l-4 bg-slate-50 px-4 py-3 text-base leading-relaxed text-slate-900 [overflow-wrap:anywhere] dark:bg-slate-800/50 dark:text-slate-100"
            :style="{ borderLeftColor: cor }"
          >{{ alerta.mensagem }}</blockquote>

          <div class="mt-3 flex flex-wrap items-center gap-2">
            <CanalAlertaChip v-for="c in alerta.canais" :key="c.chave" :chave="c.chave" :rotulo="c.rotulo" completo />
            <span class="ml-auto text-xs tabular-nums text-slate-400">{{ (alerta.mensagem ?? '').length }} caracteres</span>
          </div>
        </section>

        <section :class="CARTAO">
          <h2 :class="[TITULO, 'mb-4']">
            <ClipboardDocumentListIcon :class="ICONE_TITULO" />
            Dados do alerta
          </h2>

          <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1 2xl:grid-cols-2">
            <div class="sm:col-span-2 lg:col-span-1 2xl:col-span-2">
              <dt :class="DT">Vigência</dt>
              <dd :class="DD">{{ formatarVigencia(alerta.vigencia_inicio, alerta.vigencia_fim) }}</dd>
            </div>
            <div v-if="alerta.severidade_dca_rotulo">
              <dt :class="DT">Severidade no DCA</dt>
              <dd :class="DD">{{ alerta.severidade_dca_rotulo }}</dd>
            </div>
            <div>
              <dt :class="DT">Criado por</dt>
              <dd :class="DD">
                {{ alerta.criado_por ?? '-' }}
                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ formatarDataHora(alerta.created_at) }}</span>
              </dd>
            </div>
            <div v-if="alerta.disparado_em">
              <dt :class="DT">Disparado por</dt>
              <dd :class="DD">
                {{ alerta.disparado_por ?? '-' }}
                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ formatarDataHora(alerta.disparado_em) }}</span>
              </dd>
            </div>
            <div v-if="alerta.cancelado_em" class="sm:col-span-2 lg:col-span-1 2xl:col-span-2">
              <dt :class="DT">Cancelado em</dt>
              <dd :class="DD">
                {{ formatarDataHora(alerta.cancelado_em) }}
                <span v-if="alerta.motivo_cancelamento" class="block text-xs text-slate-500 dark:text-slate-400">{{ alerta.motivo_cancelamento }}</span>
              </dd>
            </div>
            <div>
              <dt :class="DT">Arquivo da área</dt>
              <dd :class="DD">{{ alerta.arquivo_nome }}</dd>
            </div>
            <div v-if="alerta.nome_documento">
              <dt :class="DT">Documento KML</dt>
              <dd :class="DD">{{ alerta.nome_documento }}</dd>
            </div>
            <div>
              <dt :class="DT">SHA-256 do arquivo</dt>
              <dd :class="[DD, 'font-mono']" :title="alerta.arquivo_hash">{{ hashCurto }}</dd>
            </div>
          </dl>
        </section>

        <section :class="CARTAO">
          <h2 :class="[TITULO, 'mb-4']">
            <PaperAirplaneIcon :class="ICONE_TITULO" />
            Trilha de envios
          </h2>

          <ol v-if="envios.length" class="relative space-y-5 border-l border-slate-200 pl-5 dark:border-slate-700">
            <li v-for="e in envios" :key="e.id" class="relative">
              <span :class="e.ponto" class="absolute -left-[25px] top-1.5 h-2.5 w-2.5 rounded-full ring-4 ring-white dark:ring-slate-900" />
              <div class="flex flex-wrap items-center gap-2">
                <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ e.canal_rotulo }}</span>
                <span class="text-xs text-slate-500 dark:text-slate-400">{{ e.operacao_rotulo }} · {{ e.status_rotulo }}</span>
              </div>
              <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                {{ formatarDataHora(e.enviado_em) }}
                <template v-if="e.concluido_em"> → {{ formatarDataHora(e.concluido_em) }}</template>
                · {{ e.tentativas }} {{ e.tentativas === 1 ? 'tentativa' : 'tentativas' }}
              </p>
              <p v-if="e.protocolo_externo" class="mt-0.5 font-mono text-xs text-slate-500 [overflow-wrap:anywhere] dark:text-slate-400">
                Protocolo {{ e.protocolo_externo }}
              </p>
              <p v-if="e.erro" class="mt-1 rounded-md bg-red-50 px-2 py-1 text-xs text-red-700 [overflow-wrap:anywhere] dark:bg-red-900/20 dark:text-red-300">
                {{ e.erro }}
              </p>
            </li>
          </ol>

          <ListEmptyState
            v-else
            :icon="PaperAirplaneIcon"
            title="Nenhum envio ainda"
            helper="O alerta está guardado como foi montado; nada foi enviado à população."
          />
        </section>
      </div>
    </div>
  </div>
</template>
