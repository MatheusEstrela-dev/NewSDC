<script setup>
import { computed } from 'vue';
import {
  DocumentIcon, DocumentTextIcon, FilmIcon, MapIcon, PhotoIcon, PresentationChartBarIcon,
  BookOpenIcon, NewspaperIcon, SwatchIcon, Square2StackIcon,
} from '@heroicons/vue/24/outline';

/*
 * Capa do material da Biblioteca: a imagem enviada (ou gerada da 1a pagina do PDF)
 * ou, sem ela, o icone do tipo sobre degrade com a extensao do arquivo.
 * Preenche o pai (w-full h-full): quem usa define a proporcao (ex.: aspect-[3/4]).
 */
const props = defineProps({
  material: { type: Object, required: true },
  // Escala do icone: sm (cards pequenos), md, lg (painel e destaques).
  tamanho: { type: String, default: 'md', validator: (v) => ['sm', 'md', 'lg'].includes(v) },
});

const ICONES = {
  CARTILHA: BookOpenIcon,
  FOLDER: NewspaperIcon,
  BANNER: PhotoIcon,
  MANUAL: DocumentTextIcon,
  APRESENTACAO: PresentationChartBarIcon,
  LOGOMARCA: SwatchIcon,
  MAPA: MapIcon,
  MODELO: Square2StackIcon,
  VIDEO: FilmIcon,
};

// Degrades por tipo (classes literais aqui para o Tailwind enxerga-las).
const DEGRADES = {
  CARTILHA: 'from-sky-500 to-blue-800',
  FOLDER: 'from-indigo-500 to-violet-800',
  BANNER: 'from-amber-500 to-orange-700',
  MANUAL: 'from-emerald-500 to-teal-800',
  APRESENTACAO: 'from-rose-500 to-red-800',
  LOGOMARCA: 'from-fuchsia-500 to-purple-800',
  MAPA: 'from-teal-500 to-cyan-800',
  MODELO: 'from-lime-600 to-green-800',
  VIDEO: 'from-slate-500 to-slate-800',
};

const icone = computed(() => ICONES[props.material.tipo] ?? DocumentIcon);
const degrade = computed(() => DEGRADES[props.material.tipo] ?? 'from-slate-500 to-slate-800');
const tamanhoIcone = computed(() => ({ sm: 'h-8 w-8', md: 'h-12 w-12', lg: 'h-20 w-20' }[props.tamanho]));
</script>

<template>
  <div class="relative h-full w-full overflow-hidden bg-slate-100 dark:bg-slate-700">
    <img
      v-if="material.url_capa"
      :src="material.url_capa"
      :alt="`Capa de ${material.titulo}`"
      loading="lazy"
      class="h-full w-full object-cover"
    />
    <div v-else :class="['flex h-full w-full flex-col items-center justify-center gap-2 bg-gradient-to-br text-white', degrade]">
      <component :is="icone" :class="['text-white/85', tamanhoIcone]" aria-hidden="true" />
      <span
        v-if="material.extensao"
        class="rounded bg-white/20 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide"
      >
        {{ material.extensao }}
      </span>
    </div>
  </div>
</template>
