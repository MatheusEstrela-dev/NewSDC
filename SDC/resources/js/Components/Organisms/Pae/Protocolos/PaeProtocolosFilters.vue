<template>
  <FilterSection title="Filtros de Pesquisa" :columns="4" class="mb-6" :default-collapsed="!temFiltro">
    <FilterField v-model="rascunho.search" label="Buscar" type="text" placeholder="Protocolo, SEI, empreendedor ou barragem" @keyup.enter="aplicar" />
    <FilterField v-model="rascunho.status" label="Situação" type="select" :options="situacoes" placeholder="Todas as situações" />
    <FilterField v-model="rascunho.analista_id" label="Analista" type="select" :options="analistas" placeholder="Todos os analistas" />
    <FilterField v-model="rascunho.empreendedor" label="Empreendedor" type="select" :options="empreendedores" placeholder="Todos os empreendedores" />

    <FormDateRange
      label="Período (Entrada)"
      start-label="Data Inicial"
      end-label="Data Final"
      :model-value="{ start: rascunho.data_inicio, end: rascunho.data_fim }"
      label-size="sm"
      @update:model-value="({ start, end }) => Object.assign(rascunho, { data_inicio: start, data_fim: end })"
    />

    <div class="md:col-span-2 lg:col-span-4 flex justify-end items-end pt-1">
      <FilterActions @search="aplicar" @clear="$emit('filter-reset')" />
    </div>
  </FilterSection>
</template>

<script setup>
import FilterSection from '@/Components/Molecules/Filter/FilterSection.vue';
import FilterField from '@/Components/Molecules/Filter/FilterField.vue';
import FilterActions from '@/Components/Molecules/Filter/FilterActions.vue';
import FormDateRange from '@/Components/Molecules/Form/FormDateRange.vue';
import { reactive, watch } from 'vue';

const props = defineProps({
  filters: { type: Object, default: () => ({}) },
  situacoes: { type: Array, default: () => [] },
  analistas: { type: Array, default: () => [] },
  empreendedores: { type: Array, default: () => [] },
});

const emit = defineEmits(['filter-change', 'filter-reset']);

// Mesmos nomes que o servidor le (PaeProtocoloController::FILTROS).
const CAMPOS = ['search', 'status', 'analista_id', 'empreendedor', 'data_inicio', 'data_fim'];
const doServidor = () => Object.fromEntries(CAMPOS.map((campo) => [campo, props.filters[campo] ?? '']));

// O que se digita fica aqui ate "Aplicar": cada tecla nao vira uma busca.
const rascunho = reactive(doServidor());
const temFiltro = CAMPOS.some((campo) => rascunho[campo] !== '');
watch(() => props.filters, () => Object.assign(rascunho, doServidor()));

function aplicar() {
  emit('filter-change', { ...rascunho });
}
</script>
