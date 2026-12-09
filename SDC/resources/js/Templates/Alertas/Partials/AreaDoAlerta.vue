<script setup>
import axios from 'axios';
import { computed, ref } from 'vue';
import MapaDoAlerta from '@/Components/Molecules/Alertas/MapaDoAlerta.vue';
import MunicipiosAtingidos from '@/Components/Molecules/Alertas/MunicipiosAtingidos.vue';
import { formatarArea } from '@/Composables/useFormatoAlerta';
import CampoArquivoDaArea from './CampoArquivoDaArea.vue';
import PassoDoFormulario from './PassoDoFormulario.vue';

const props = defineProps({
  bbox: { type: Object, default: null },
  limiteMb: { type: Number, default: 20 },
  cor: { type: String, default: '#dc2626' },
  // Erro do arquivo devolvido pelo salvamento: o servidor recalcula a area a
  // partir do arquivo enviado e pode recusar o que a previa aceitou.
  erroServidor: { type: String, default: '' },
});

const emit = defineEmits(['carregada']);

const area = ref(null);
const nomeArquivo = ref('');
const carregando = ref(false);
const erroPrevia = ref('');

const erro = computed(() => erroPrevia.value || props.erroServidor || '');

const semMunicipios = computed(() => area.value !== null && area.value.total_municipios === 0);

// A resposta da previa traz FeatureCollections ja decodificadas pelo axios; o
// mapa quer so a lista de Features.
const feicoes = computed(() => area.value?.feicoes_geojson?.features ?? []);
const contornosMunicipais = computed(() => area.value?.municipios_geojson?.features ?? []);

const numeros = computed(() => (area.value
  ? [
    { rotulo: 'Polígonos', valor: area.value.feicoes.length },
    { rotulo: 'Área total', valor: formatarArea(area.value.area_total_km2) },
    { rotulo: 'Municípios', valor: area.value.total_municipios },
  ]
  : []));

/*
 * Previa por axios e nao pelo Inertia: e so leitura (nada e gravado) e a
 * resposta e JSON montado pelo Postgres. O erro 422 vem no formato do Laravel
 * e cai no campo do arquivo.
 */
async function carregar(arquivo) {
  const dados = new FormData();
  dados.append('arquivo', arquivo);

  nomeArquivo.value = arquivo.name;
  carregando.value = true;
  erroPrevia.value = '';

  try {
    const { data } = await axios.post(route('alertas.area.previa'), dados);

    area.value = data;
    emit('carregada', { area: data, nomeArquivo: arquivo.name, arquivo });
  } catch (e) {
    area.value = null;
    erroPrevia.value = e.response?.data?.errors?.arquivo?.[0]
      ?? e.response?.data?.message
      ?? 'Não foi possível ler o arquivo.';
    emit('carregada', { area: null, nomeArquivo: arquivo.name, arquivo: null });
  } finally {
    carregando.value = false;
  }
}
</script>

<template>
  <PassoDoFormulario
    :numero="1"
    titulo="Área do alerta"
    descricao="Suba o polígono e confira no mapa os municípios que ele atinge."
    :concluido="Boolean(area) && !semMunicipios"
  >
    <div class="space-y-4">
      <CampoArquivoDaArea
        :nome-arquivo="nomeArquivo"
        :detalhe="area?.nome_documento ?? ''"
        :carregando="carregando"
        :erro="erro"
        :limite-mb="limiteMb"
        @selecionado="carregar"
      />

      <MapaDoAlerta
        :areas="feicoes"
        :municipios="contornosMunicipais"
        :bbox="area?.bbox ?? bbox"
        :cor="cor"
        :carregando="carregando"
        altura="h-[300px] sm:h-[380px] xl:h-[420px]"
      />

      <p v-if="!area && !carregando" class="text-xs text-slate-500 dark:text-slate-400">
        O mapa mostra Minas Gerais. A área e os municípios aparecem assim que o arquivo for lido.
      </p>

      <template v-if="area">
        <dl class="grid grid-cols-3 gap-2 sm:gap-3">
          <div
            v-for="n in numeros"
            :key="n.rotulo"
            class="min-w-0 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-2 sm:px-3 dark:border-slate-700/50 dark:bg-slate-800/40"
          >
            <dt class="truncate text-[11px] font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ n.rotulo }}</dt>
            <dd class="mt-0.5 break-words text-base font-semibold tabular-nums text-slate-900 sm:text-xl dark:text-slate-100">{{ n.valor }}</dd>
          </div>
        </dl>

        <p
          v-if="semMunicipios"
          class="rounded-lg border border-red-300 bg-red-50 px-3 py-2 text-xs text-red-700 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300"
        >
          Nenhum município dentro da área: confira se o arquivo é o polígono certo.
        </p>

        <MunicipiosAtingidos
          v-else
          :municipios="area.municipios"
          :criterio="area.criterio_municipios"
        />
      </template>
    </div>
  </PassoDoFormulario>
</template>
