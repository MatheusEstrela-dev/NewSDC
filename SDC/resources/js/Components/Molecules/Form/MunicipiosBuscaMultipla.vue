<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import TextInput from '@/Components/Atoms/Input/TextInput.vue';

/*
 * Selecao multipla de municipios com busca (sem acento/caixa). O catalogo de MG tem
 * 853 itens: a lista mostra so os 50 primeiros que casam, e quem ja foi escolhido sai
 * dela e vira chip removivel. v-model recebe a lista de ids.
 */
const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  // [{ id, nome }]
  municipios: { type: Array, default: () => [] },
  label: { type: String, default: 'Municípios' },
  placeholder: { type: String, default: 'Digite para buscar o município...' },
  erro: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue']);

const LIMITE_LISTA = 50;

const idBase = useId();
const idLista = `${idBase}-lista`;
const busca = ref('');
const listaAberta = ref(false);
const indiceAtivo = ref(0);
const caixa = ref(null);

const semAcento = (v) => (v ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

const escolhidosSet = computed(() => new Set(props.modelValue.map(Number)));

const escolhidos = computed(() => {
  const porId = new Map(props.municipios.map((m) => [Number(m.id), m]));
  return props.modelValue
    .map((id) => porId.get(Number(id)) ?? { id: Number(id), nome: `Município ${id}` })
    .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
});

const filtrados = computed(() => {
  const termo = semAcento(busca.value).trim();
  const lista = [];
  for (const m of props.municipios) {
    if (escolhidosSet.value.has(Number(m.id))) continue;
    if (termo && !semAcento(m.nome).includes(termo)) continue;
    lista.push(m);
    if (lista.length >= LIMITE_LISTA) break;
  }
  return lista;
});

watch(filtrados, () => { indiceAtivo.value = 0; });

const idOpcao = (i) => `${idBase}-op-${i}`;
const totalTexto = computed(() => {
  const n = props.modelValue.length;
  return `${n} ${n === 1 ? 'município escolhido' : 'municípios escolhidos'}`;
});

function adicionar(municipio) {
  if (!municipio) return;
  emit('update:modelValue', [...props.modelValue, Number(municipio.id)]);
  busca.value = '';
}

function remover(id) {
  emit('update:modelValue', props.modelValue.filter((x) => Number(x) !== Number(id)));
}

function aoTeclar(e) {
  if (e.key === 'ArrowDown') {
    e.preventDefault();
    listaAberta.value = true;
    indiceAtivo.value = Math.min(indiceAtivo.value + 1, filtrados.value.length - 1);
  } else if (e.key === 'ArrowUp') {
    e.preventDefault();
    indiceAtivo.value = Math.max(indiceAtivo.value - 1, 0);
  } else if (e.key === 'Enter' && listaAberta.value) {
    e.preventDefault();
    adicionar(filtrados.value[indiceAtivo.value]);
  } else if (e.key === 'Escape') {
    listaAberta.value = false;
  }
}

function fecharAoClicarFora(e) {
  if (caixa.value && !caixa.value.contains(e.target)) listaAberta.value = false;
}

onMounted(() => document.addEventListener('mousedown', fecharAoClicarFora));
onBeforeUnmount(() => document.removeEventListener('mousedown', fecharAoClicarFora));
</script>

<template>
  <div ref="caixa" class="min-w-0">
    <label :for="`${idBase}-busca`" class="block text-sm font-medium text-slate-700 dark:text-slate-300">
      {{ label }}
    </label>

    <div class="relative mt-1">
      <TextInput
        :id="`${idBase}-busca`"
        v-model="busca"
        type="search"
        class="block w-full text-sm"
        :placeholder="placeholder"
        :error="!!erro"
        autocomplete="off"
        role="combobox"
        aria-autocomplete="list"
        :aria-expanded="listaAberta"
        :aria-controls="idLista"
        :aria-activedescendant="listaAberta && filtrados.length ? idOpcao(indiceAtivo) : undefined"
        @input="listaAberta = true"
        @click="listaAberta = true"
        @keydown="aoTeclar"
      />
      <ul
        v-show="listaAberta"
        :id="idLista"
        role="listbox"
        :aria-label="label"
        class="absolute z-20 mt-1 max-h-52 w-full overflow-y-auto rounded-md border border-slate-300 bg-white p-1 shadow-lg dark:border-slate-700 dark:bg-slate-900"
      >
        <li
          v-for="(m, i) in filtrados"
          :id="idOpcao(i)"
          :key="m.id"
          role="option"
          :aria-selected="false"
        >
          <button
            type="button"
            tabindex="-1"
            class="w-full rounded px-2 py-1.5 text-left text-sm text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800"
            :class="i === indiceAtivo ? 'bg-slate-100 dark:bg-slate-800' : ''"
            @click="adicionar(m)"
          >
            {{ m.nome }}
          </button>
        </li>
        <li v-if="filtrados.length === 0" class="px-2 py-2 text-sm text-slate-400">
          Nenhum município encontrado.
        </li>
      </ul>
    </div>

    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400" aria-live="polite">{{ totalTexto }}</p>

    <ul v-if="escolhidos.length" class="mt-2 flex min-w-0 flex-wrap gap-1.5" aria-label="Municípios escolhidos">
      <li
        v-for="m in escolhidos"
        :key="m.id"
        class="inline-flex max-w-full items-center gap-1 rounded-full bg-blue-50 py-0.5 pl-2.5 pr-1 text-xs text-blue-800 dark:bg-blue-500/20 dark:text-blue-200"
      >
        <span class="min-w-0 truncate">{{ m.nome }}</span>
        <button
          type="button"
          class="shrink-0 rounded-full px-1.5 text-sm leading-5 hover:bg-blue-100 hover:text-red-600 dark:hover:bg-blue-500/30"
          :aria-label="`Remover ${m.nome}`"
          @click="remover(m.id)"
        >
          &times;
        </button>
      </li>
    </ul>

    <p v-if="erro" class="mt-1 text-xs text-red-500">{{ erro }}</p>
  </div>
</template>
