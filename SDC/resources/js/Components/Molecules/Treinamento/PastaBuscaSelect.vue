<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import TextInput from '@/Components/Atoms/Input/TextInput.vue';

/*
 * Select pesquisavel de uma pasta de capacitacoes, com atalho "Nova pasta"
 * que o pai trata abrindo o modal de criacao.
 * v-model recebe o id (ou null).
 */
const props = defineProps({
  modelValue: { type: [Number, String], default: null },
  pastas: { type: Array, default: () => [] },
  placeholder: { type: String, default: 'Digite para buscar a pasta...' },
});
const emit = defineEmits(['update:modelValue', 'novo']);

const busca = ref('');
const listaAberta = ref(false);
const caixa = ref(null);

const semAcento = (v) => (v ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

const selecionada = computed(
  () => props.pastas.find((p) => p.id === Number(props.modelValue)) ?? null,
);

const filtradas = computed(() => {
  const termo = semAcento(busca.value).trim();
  if (!termo) return props.pastas.slice(0, 50);
  return props.pastas
    .filter((p) => semAcento(`${p.nome} ${p.descricao ?? ''}`).includes(termo))
    .slice(0, 50);
});

function escolher(pasta) {
  emit('update:modelValue', pasta.id);
  busca.value = '';
  listaAberta.value = false;
}

function limpar() {
  emit('update:modelValue', null);
}

function nova() {
  listaAberta.value = false;
  emit('novo');
}

function fecharAoClicarFora(e) {
  if (caixa.value && !caixa.value.contains(e.target)) listaAberta.value = false;
}

onMounted(() => document.addEventListener('mousedown', fecharAoClicarFora));
onBeforeUnmount(() => document.removeEventListener('mousedown', fecharAoClicarFora));
</script>

<template>
  <div ref="caixa" class="relative">
    <div
      v-if="selecionada"
      class="flex items-center justify-between gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
    >
      <span class="truncate">{{ selecionada.nome }}</span>
      <button
        type="button"
        class="min-h-[44px] shrink-0 px-2 text-xs text-slate-500 hover:text-red-600 dark:text-slate-400"
        aria-label="Remover pasta"
        @click="limpar"
      >
        Trocar
      </button>
    </div>

    <template v-else>
      <TextInput
        v-model="busca"
        type="search"
        class="block w-full text-sm"
        :placeholder="placeholder"
        autocomplete="off"
        @input="listaAberta = true"
        @click="listaAberta = true"
        @keydown.esc="listaAberta = false"
      />
      <ul
        v-if="listaAberta"
        class="absolute z-20 mt-1 max-h-60 w-full overflow-y-auto rounded-md border border-slate-300 bg-white p-1 shadow-lg dark:border-slate-700 dark:bg-slate-900"
      >
        <li v-for="p in filtradas" :key="p.id">
          <button
            type="button"
            class="min-h-[44px] w-full rounded px-2 py-1.5 text-left text-sm text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
            @click="escolher(p)"
          >
            {{ p.nome }}
            <span v-if="p.descricao" class="block text-xs text-slate-400">{{ p.descricao }}</span>
          </button>
        </li>
        <li v-if="filtradas.length === 0" class="px-2 py-2 text-sm text-slate-400">
          Nenhuma pasta encontrada.
        </li>
        <li class="border-t border-slate-200 pt-1 dark:border-slate-700">
          <button
            type="button"
            class="min-h-[44px] w-full rounded px-2 py-1.5 text-left text-sm font-medium text-blue-600 hover:bg-slate-100 dark:text-blue-400 dark:hover:bg-slate-800"
            @click="nova"
          >
            + Nova pasta
          </button>
        </li>
      </ul>
    </template>
  </div>
</template>
