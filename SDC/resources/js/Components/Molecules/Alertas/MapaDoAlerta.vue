<script setup>
import { computed, ref, watch } from 'vue';
import MapaLeaflet from '@/Components/Mapa/MapaLeaflet.vue';
import { formatarArea, formatarPercentual } from '@/Composables/useFormatoAlerta';

/**
 * Mapa da area do alerta, usado na criacao e no detalhe.
 *
 * Altura FIXA no wrapper e o MapaLeaflet em h-full, como no Geoespacial: o
 * MapaLeaflet enquadra a bbox na primeira medida com altura de verdade, e
 * altura herdada por :deep chegava zerada nessa hora -- o mapa abria no mundo
 * inteiro em vez de Minas.
 */
const props = defineProps({
  // Features GeoJSON da area: { properties: { id, nome, area_km2 }, geometry }.
  areas: { type: Array, default: () => [] },
  // Features GeoJSON dos municipios atingidos (contexto, por baixo da area).
  municipios: { type: Array, default: () => [] },
  bbox: { type: Object, default: null },
  cor: { type: String, default: '#dc2626' },
  carregando: { type: Boolean, default: false },
  altura: { type: String, default: 'h-[420px]' },
});

// Cor neutra: o contorno municipal e contexto, nao dado.
const COR_MUNICIPIOS = '#94a3b8';

// O MapaLeaflet so aplica a bbox ao montar: bbox nova remonta o mapa.
const chave = ref(0);
watch(() => JSON.stringify(props.bbox), () => { chave.value += 1; });

// Municipios ANTES: no Leaflet a ordem de adicao empilha, e a area fica por cima.
const poligonos = computed(() => [
  ...props.municipios.map((f) => ({
    id: `m-${f.properties?.id}`,
    geojson: f,
    cor: COR_MUNICIPIOS,
    rotulo: f.properties?.percentual != null
      ? `${f.properties.nome} - ${formatarPercentual(f.properties.percentual)} do território`
      : f.properties?.nome,
  })),
  ...props.areas.map((f, i) => ({
    id: `a-${f.properties?.id ?? i}`,
    geojson: f,
    cor: props.cor,
    rotulo: f.properties?.nome ?? `Área ${f.properties?.id ?? i + 1} - ${formatarArea(f.properties?.area_km2)}`,
  })),
]);
</script>

<template>
  <div :class="altura" class="relative isolate z-0 w-full overflow-hidden rounded-lg border border-slate-200 bg-slate-100 dark:border-slate-700/50 dark:bg-slate-800">
    <MapaLeaflet :key="chave" :poligonos="poligonos" :bbox="bbox" class="h-full w-full" />

    <div
      v-if="carregando"
      class="absolute inset-0 z-[500] flex items-center justify-center bg-slate-900/40 text-sm font-semibold text-white backdrop-blur-[1px]"
    >
      Calculando a área...
    </div>

    <div v-if="$slots.legenda" class="absolute bottom-3 right-3 z-[500]">
      <slot name="legenda" />
    </div>
  </div>
</template>
