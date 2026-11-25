<script setup>
/**
 * Campo de busca das listas paginadas no servidor: espera a pessoa parar de
 * digitar e avisa o termo ja sem espacos nas pontas. Nao busca duas vezes o
 * mesmo termo e acompanha o valor vindo de fora (voltar do navegador).
 */
import { onBeforeUnmount, ref, watch } from 'vue';
import SearchInput from '@/Components/Atoms/Input/SearchInput.vue';

const ESPERA_MS = 350;

const props = defineProps({
  valor: { type: String, default: '' },
  placeholder: { type: String, default: 'Buscar...' },
});
const emit = defineEmits(['buscar']);

const texto = ref(props.valor ?? '');
let timer = null;

watch(texto, (valor) => {
  clearTimeout(timer);
  const termo = valor.trim();
  if (termo === (props.valor ?? '').trim()) return;
  timer = setTimeout(() => emit('buscar', termo), ESPERA_MS);
});

watch(() => props.valor, (valor) => {
  if ((valor ?? '') !== texto.value.trim()) texto.value = valor ?? '';
});

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
  <SearchInput v-model="texto" size="sm" :placeholder="placeholder" />
</template>
