<script setup>
import { computed, ref, watch } from 'vue';
import { ChevronLeftIcon, ChevronRightIcon } from '@heroicons/vue/24/outline';

/*
 * Calendario mensal pequeno e so de leitura: marca os dias em que algum item da
 * grade tem data. `eventos` = [{ titulo, inicio: 'AAAA-MM-DD', fim: 'AAAA-MM-DD' }].
 * Clicar (ou passar o mouse) num dia marcado lista os itens dele. Comeca no mes
 * da primeira data. Sem biblioteca de calendario.
 */
const props = defineProps({
  eventos: { type: Array, default: () => [] },
});

const NOMES_DOS_MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
const DIAS_DA_SEMANA = ['D', 'S', 'T', 'Q', 'Q', 'S', 'S'];
const LIMITE_DE_DIAS_POR_ITEM = 62;

const chave = (ano, mes, dia) => `${ano}-${String(mes + 1).padStart(2, '0')}-${String(dia).padStart(2, '0')}`;
const paraData = (iso) => { const [a, m, d] = iso.split('-').map(Number); return new Date(a, m - 1, d); };

const mes = ref(new Date());
const diaAberto = ref(null);

// Dia => itens que caem nele (item com intervalo marca cada dia do intervalo).
const porDia = computed(() => {
  const mapa = {};
  for (const evento of props.eventos) {
    const fim = paraData(evento.fim || evento.inicio);
    let dia = paraData(evento.inicio);
    for (let i = 0; i < LIMITE_DE_DIAS_POR_ITEM && dia <= fim; i++) {
      (mapa[chave(dia.getFullYear(), dia.getMonth(), dia.getDate())] ??= []).push(evento.titulo);
      dia = new Date(dia.getFullYear(), dia.getMonth(), dia.getDate() + 1);
    }
  }
  return mapa;
});

watch(() => props.eventos, (eventos) => {
  const primeira = eventos.map((e) => e.inicio).sort()[0];
  const base = primeira ? paraData(primeira) : new Date();
  mes.value = new Date(base.getFullYear(), base.getMonth(), 1);
  diaAberto.value = primeira ?? null;
}, { immediate: true });

const titulo = computed(() => `${NOMES_DOS_MESES[mes.value.getMonth()]} de ${mes.value.getFullYear()}`);

// Celulas do mes: vazios antes do dia 1 e depois os dias.
const celulas = computed(() => {
  const ano = mes.value.getFullYear();
  const m = mes.value.getMonth();
  const vazios = new Array(new Date(ano, m, 1).getDay()).fill(null);
  const total = new Date(ano, m + 1, 0).getDate();
  const dias = Array.from({ length: total }, (_, i) => ({ numero: i + 1, chave: chave(ano, m, i + 1) }));
  return [...vazios, ...dias];
});

const itensDoDia = computed(() => (diaAberto.value ? porDia.value[diaAberto.value] ?? [] : []));
const rotuloDoDia = computed(() => {
  if (!diaAberto.value) return '';
  const [, m, d] = diaAberto.value.split('-');
  return `${d}/${m}`;
});

function trocarMes(passo) {
  mes.value = new Date(mes.value.getFullYear(), mes.value.getMonth() + passo, 1);
}
</script>

<template>
  <div class="w-full">
    <div class="mb-2 flex items-center justify-between">
      <button type="button" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-slate-300 dark:hover:bg-slate-700" aria-label="Mês anterior" @click="trocarMes(-1)">
        <ChevronLeftIcon class="h-4 w-4" aria-hidden="true" />
      </button>
      <p class="text-sm font-semibold text-slate-800 dark:text-slate-100" aria-live="polite">{{ titulo }}</p>
      <button type="button" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-slate-300 dark:hover:bg-slate-700" aria-label="Próximo mês" @click="trocarMes(1)">
        <ChevronRightIcon class="h-4 w-4" aria-hidden="true" />
      </button>
    </div>

    <div class="grid grid-cols-7 gap-0.5 text-center text-[11px] font-medium text-slate-400 dark:text-slate-500">
      <span v-for="(d, i) in DIAS_DA_SEMANA" :key="i">{{ d }}</span>
    </div>
    <div class="mt-0.5 grid grid-cols-7 gap-0.5">
      <template v-for="(celula, i) in celulas" :key="i">
        <span v-if="celula === null" />
        <button
          v-else-if="porDia[celula.chave]"
          type="button"
          :class="['h-8 rounded-md text-xs font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500', diaAberto === celula.chave ? 'bg-blue-600 text-white' : 'bg-blue-100 text-blue-800 hover:bg-blue-200 dark:bg-blue-500/20 dark:text-blue-200 dark:hover:bg-blue-500/30']"
          :aria-label="`Dia ${celula.numero}: ${porDia[celula.chave].length} ${porDia[celula.chave].length === 1 ? 'item' : 'itens'}`"
          :aria-pressed="diaAberto === celula.chave"
          @click="diaAberto = celula.chave"
          @mouseenter="diaAberto = celula.chave"
        >{{ celula.numero }}</button>
        <span v-else class="flex h-8 items-center justify-center text-xs text-slate-500 dark:text-slate-400">{{ celula.numero }}</span>
      </template>
    </div>

    <div class="mt-3 min-h-[3rem] rounded-lg bg-slate-50 p-2 text-xs dark:bg-slate-900/40" aria-live="polite">
      <template v-if="itensDoDia.length">
        <p class="font-semibold text-slate-700 dark:text-slate-200">Dia {{ rotuloDoDia }}</p>
        <ul class="mt-1 space-y-0.5 text-slate-600 dark:text-slate-300">
          <li v-for="(item, i) in itensDoDia" :key="i" class="break-words">{{ item }}</li>
        </ul>
      </template>
      <p v-else class="text-slate-500 dark:text-slate-400">Toque num dia marcado para ver os itens.</p>
    </div>
  </div>
</template>
