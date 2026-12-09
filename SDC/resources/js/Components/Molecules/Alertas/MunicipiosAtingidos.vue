<script setup>
import { computed, ref } from 'vue';
import { formatarPercentual, listaComoBoletim } from '@/Composables/useFormatoAlerta';

const props = defineProps({
  // [{ id, nome, percentual }] -- percentual null quando entrou pela sede.
  municipios: { type: Array, default: () => [] },
  // 'territorio' (malha do IBGE) ou 'sede' (lista-piso).
  criterio: { type: String, default: 'sede' },
  // Quantos chips aparecem antes do "Mostrar todos".
  limite: { type: Number, default: 30 },
});

const aberta = ref(false);
const copiado = ref(false);

const visiveis = computed(() => (aberta.value ? props.municipios : props.municipios.slice(0, props.limite)));
const ocultos = computed(() => Math.max(0, props.municipios.length - props.limite));

// Encosto na divisa (<1%) vem tracejado: costuma ser so a borda do desenho, e
// o operador decide se entra no alerta.
const ehBorda = (m) => m.percentual !== null && m.percentual !== undefined && Number(m.percentual) < 1;

async function copiar() {
  await navigator.clipboard.writeText(listaComoBoletim(props.municipios.map((m) => m.nome)));
  copiado.value = true;
  setTimeout(() => { copiado.value = false; }, 2000);
}
</script>

<template>
  <div>
    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
      <h3 class="text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">
        Municípios atingidos
        <span class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">
          {{ municipios.length }}
        </span>
      </h3>
      <button
        type="button"
        class="text-xs font-semibold text-blue-600 hover:text-blue-700 disabled:cursor-default disabled:text-slate-400 dark:text-blue-400 dark:hover:text-blue-300"
        :disabled="municipios.length === 0"
        @click="copiar"
      >
        {{ copiado ? 'Lista copiada' : 'Copiar lista' }}
      </button>
    </div>

    <p
      v-if="criterio === 'sede'"
      class="mb-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-700/60 dark:bg-amber-900/20 dark:text-amber-300"
    >
      Contados pela <strong>sede</strong> dentro da área. Município cortado pelo polígono com a sede fora ainda não aparece.
    </p>
    <p v-else class="mb-3 text-xs text-slate-500 dark:text-slate-400">
      Território do IBGE tocado pela área, com a parte coberta. Abaixo de 1% costuma ser só encosto na divisa: confira.
    </p>

    <ul class="flex flex-wrap gap-1.5">
      <li
        v-for="m in visiveis"
        :key="m.id ?? m.codigo_ibge ?? m.nome"
        :class="ehBorda(m)
          ? 'border-dashed border-slate-300 text-slate-500 dark:border-slate-600 dark:text-slate-400'
          : 'border-slate-200 text-slate-700 dark:border-slate-700 dark:text-slate-200'"
        class="inline-flex items-center gap-1 rounded-full border bg-white px-2.5 py-0.5 text-xs dark:bg-slate-900/60"
      >
        {{ m.nome }}
        <span v-if="m.percentual !== null && m.percentual !== undefined" class="text-[10px] font-semibold text-slate-400 dark:text-slate-500">
          {{ formatarPercentual(m.percentual) }}
        </span>
      </li>
    </ul>

    <button
      v-if="ocultos > 0"
      type="button"
      class="mt-2 text-xs font-semibold text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300"
      @click="aberta = !aberta"
    >
      {{ aberta ? 'Mostrar menos' : `Mostrar mais ${ocultos}` }}
    </button>
  </div>
</template>
