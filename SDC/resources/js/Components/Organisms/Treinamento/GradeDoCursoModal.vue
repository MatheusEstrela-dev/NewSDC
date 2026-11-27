<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { CalendarDaysIcon } from '@heroicons/vue/24/outline';
import Modal from '@/Components/Modal.vue';
import ModalHeader from '@/Components/Molecules/Modal/ModalHeader.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import CalendarioDoCurso from '@/Components/Molecules/Treinamento/CalendarioDoCurso.vue';

/*
 * Grade e calendario do curso antes da inscricao. Busca a grade (so leitura) ao
 * abrir; com varias turmas abertas o seletor troca as datas. O Inscrever-se do
 * rodape emite o mesmo `inscrever` do cartao.
 */
const props = defineProps({
  show: { type: Boolean, default: false },
  curso: { type: Object, default: null },
  inscrevendo: { type: Boolean, default: false },
});
const emit = defineEmits(['fechar', 'inscrever']);

const grade = ref(null);
const carregando = ref(false);
const erro = ref('');
const turmaId = ref(null);

async function carregar() {
  grade.value = null;
  erro.value = '';
  turmaId.value = null;
  if (!props.curso) return;
  carregando.value = true;
  try {
    const { data } = await axios.get(route('treinamentos.aluno.grade', props.curso.id));
    grade.value = data;
    turmaId.value = data.turmas[0]?.id ?? null;
  } catch {
    erro.value = 'Não foi possível carregar o cronograma. Tente novamente.';
  } finally {
    carregando.value = false;
  }
}

watch(() => props.show, (aberto) => { if (aberto) carregar(); });

const turma = computed(() => grade.value?.turmas.find((t) => t.id === turmaId.value) ?? null);
const datasPorItem = computed(() => Object.fromEntries((turma.value?.datas ?? []).map((d) => [d.item_id, d])));
const temDatas = computed(() => (turma.value?.datas.length ?? 0) > 0);
const pausado = computed(() => props.curso?.pausado === true);

const titulosDosItens = computed(() => Object.fromEntries(
  (grade.value?.modulos ?? []).flatMap((m) => m.itens.map((i) => [i.id, i.titulo])),
));
const eventos = computed(() => (turma.value?.datas ?? []).map((d) => ({
  titulo: titulosDosItens.value[d.item_id] ?? 'Item',
  inicio: d.inicio,
  fim: d.fim,
})));

const info = computed(() => [
  props.curso?.carga_horaria ? `${props.curso.carga_horaria} horas` : null,
  grade.value?.curso.modalidade_label,
].filter(Boolean).join(' · '));
</script>

<template>
  <Modal :show="show" max-width="4xl" @close="emit('fechar')">
    <div class="p-5 sm:p-6">
      <ModalHeader :title="curso?.titulo ?? 'Cronograma'" :subtitle="info" :icon="CalendarDaysIcon" @close="emit('fechar')" />
      <p v-if="grade?.curso.descricao" class="mt-3 line-clamp-3 text-sm text-slate-600 dark:text-slate-400">{{ grade.curso.descricao }}</p>

      <p v-if="carregando" class="py-10 text-center text-sm text-slate-500 dark:text-slate-400" role="status">Carregando cronograma...</p>

      <div v-else-if="erro" class="py-8 text-center" role="alert">
        <p class="text-sm text-red-600 dark:text-red-400">{{ erro }}</p>
        <Button class="mt-3" size="sm" variant="outline" @click="carregar">Tentar de novo</Button>
      </div>

      <template v-else-if="grade">
        <div v-if="grade.turmas.length" class="mt-4 space-y-1">
          <template v-if="grade.turmas.length > 1">
            <label for="grade-turma" class="block text-xs font-medium text-slate-600 dark:text-slate-300">Turma</label>
            <select
              id="grade-turma"
              v-model="turmaId"
              class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/40 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100"
            >
              <option v-for="t in grade.turmas" :key="t.id" :value="t.id">{{ t.nome }}</option>
            </select>
          </template>
          <p v-else class="text-sm font-medium text-slate-800 dark:text-slate-100">{{ turma?.nome }}</p>
          <p v-if="turma" class="text-xs text-slate-500 dark:text-slate-400">
            <span v-if="turma.rotulo_inscricoes">{{ turma.rotulo_inscricoes }} · </span>{{ turma.rotulo_aulas }}
          </p>
        </div>

        <div class="mt-4 grid gap-5 md:grid-cols-[minmax(0,1fr)_16rem]">
          <section aria-label="Grade do curso" class="max-h-80 min-w-0 overflow-y-auto pr-1">
            <p v-if="!grade.modulos.length" class="text-sm text-slate-500 dark:text-slate-400">A grade deste curso ainda não foi montada.</p>
            <div v-for="modulo in grade.modulos" :key="modulo.id" class="mb-3">
              <h4 class="flex items-baseline justify-between gap-2 text-sm font-semibold text-slate-800 dark:text-slate-100">
                <span class="min-w-0 break-words">{{ modulo.titulo }}</span>
                <span v-if="modulo.carga_horaria" class="shrink-0 text-xs font-normal text-slate-500 dark:text-slate-400">{{ modulo.carga_horaria }} h</span>
              </h4>
              <ul class="mt-1 divide-y divide-slate-100 dark:divide-slate-700/60">
                <li v-for="item in modulo.itens" :key="item.id" class="flex items-start justify-between gap-2 py-1.5 text-sm">
                  <span class="min-w-0">
                    <span class="break-words text-slate-700 dark:text-slate-200">{{ item.titulo }}</span>
                    <span class="block text-xs text-slate-500 dark:text-slate-400">{{ item.tipo_label }}{{ item.obrigatorio ? '' : ' · opcional' }}</span>
                  </span>
                  <span v-if="datasPorItem[item.id]" class="shrink-0 rounded bg-blue-50 px-1.5 py-0.5 text-xs font-medium text-blue-700 dark:bg-blue-500/15 dark:text-blue-200">{{ datasPorItem[item.id].rotulo }}</span>
                </li>
              </ul>
            </div>
          </section>

          <section v-if="grade.tem_calendario && temDatas" aria-label="Calendário do curso">
            <CalendarioDoCurso :eventos="eventos" />
          </section>
        </div>
      </template>

      <div class="mt-5 flex items-center justify-end gap-2 border-t border-slate-100 pt-4 dark:border-slate-700/60">
        <Button variant="outline" @click="emit('fechar')">Fechar</Button>
        <span v-if="pausado" class="text-xs text-slate-500 dark:text-slate-400">Inscrições suspensas</span>
        <Button v-else :loading="inscrevendo" @click="emit('inscrever', curso)">Inscrever-se</Button>
      </div>
    </div>
  </Modal>
</template>
