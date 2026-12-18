<template>
  <!-- Celula da grade, como os demais campos: o rotulo do campo de busca e o do bloco. -->
  <div class="min-w-0">
    <FormSelectBusca v-if="podeEditar" model-value="" :label="ROTULO" required :options="disponiveis" placeholder="Digite o nome para adicionar" :error="erro" @update:model-value="adicionar" />
    <Label v-else required>{{ ROTULO }}</Label>
    <p v-if="regulariza && podeEditar" class="mt-1 text-xs text-slate-500 dark:text-slate-400">Protocolo anterior à triagem: mudar esta lista também cria as comunicações oficiais que faltam.</p>

    <ul v-if="modelValue.length" :aria-label="ROTULO" class="mt-3 divide-y divide-slate-200 rounded-lg border border-slate-200 text-sm text-slate-800 dark:divide-slate-700 dark:border-slate-700 dark:text-slate-100">
      <li v-for="(municipio, indice) in modelValue" :key="municipio.municipio_id" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-3 py-2">
        <span class="min-w-[9rem] flex-1">{{ nomeDe(municipio.municipio_id) }}</span>
        <label v-for="zona in ZONAS" :key="zona.campo" class="inline-flex items-center gap-1.5">
          <input type="checkbox" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 dark:border-slate-600 dark:bg-slate-900" :checked="municipio[zona.campo]" :disabled="!podeEditar" @change="mudar(indice, { [zona.campo]: $event.target.checked })">
          {{ zona.rotulo }}
        </label>
        <button v-if="podeEditar" type="button" class="font-medium text-red-700 hover:underline dark:text-red-300" :aria-label="`Remover ${nomeDe(municipio.municipio_id)}`" @click="remover(indice)">Remover</button>
        <p v-if="erros[`municipios.${indice}.na_zss`]" class="w-full text-xs text-red-600 dark:text-red-400">{{ erros[`municipios.${indice}.na_zss`] }}</p>
      </li>
    </ul>
    <p v-else class="mt-3 text-sm text-slate-500 dark:text-slate-400">Nenhum município informado.</p>
  </div>
</template>

<script setup>
import Label from '@/Components/Atoms/Typography/Label.vue';
import FormSelectBusca from '@/Components/Molecules/Form/FormSelectBusca.vue';
import { computed } from 'vue';

const props = defineProps({
  // [{ municipio_id, na_zas, na_zss }]
  modelValue: { type: Array, required: true },
  opcoes: { type: Array, required: true },
  podeEditar: { type: Boolean, default: false },
  regulariza: { type: Boolean, default: false },
  erros: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['update:modelValue']);

const ROTULO = 'Municípios da ZAS e da ZSS';
const ZONAS = [{ campo: 'na_zas', rotulo: 'ZAS' }, { campo: 'na_zss', rotulo: 'ZSS' }];

const nomes = computed(() => new Map(props.opcoes.map(({ value, label }) => [Number(value), label])));
const nomeDe = (id) => nomes.value.get(Number(id)) ?? `Município ${id}`;
const disponiveis = computed(() => {
  const usados = new Set(props.modelValue.map((municipio) => Number(municipio.municipio_id)));
  return props.opcoes.filter(({ value }) => !usados.has(Number(value)));
});
const erro = computed(() => props.erros.municipios ?? '');

const adicionar = (id) => emit('update:modelValue', [...props.modelValue, { municipio_id: Number(id), na_zas: true, na_zss: false }]);
const remover = (indice) => emit('update:modelValue', props.modelValue.filter((_, i) => i !== indice));
const mudar = (indice, parcial) => emit('update:modelValue', props.modelValue.map((municipio, i) => (i === indice ? { ...municipio, ...parcial } : municipio)));
</script>
