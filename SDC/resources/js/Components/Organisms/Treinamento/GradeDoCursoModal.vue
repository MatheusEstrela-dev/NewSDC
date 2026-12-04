<script setup>
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { CalendarDaysIcon, Squares2X2Icon } from '@heroicons/vue/24/outline';
import Modal from '@/Components/Modal.vue';
import ModalHeader from '@/Components/Molecules/Modal/ModalHeader.vue';
import ModuleTabs from '@/Components/Molecules/Navigation/ModuleTabs.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import CalendarioDoCurso from '@/Components/Molecules/Treinamento/CalendarioDoCurso.vue';

/*
 * Grade e cronograma do curso antes da inscricao, em duas sub-abas: a Grade mostra
 * so a estrutura (modulos e itens); o Cronograma, a turma, o calendario e as datas.
 * Busca a grade (so leitura) ao abrir; com varias turmas abertas o seletor troca as
 * datas. O Inscrever-se do rodape emite o mesmo `inscrever` do cartao, com a turma
 * que o aluno estava vendo no Cronograma (null sem turma com datas).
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
const aba = ref('grade');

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

watch(() => props.show, (aberto) => {
  if (!aberto) return;
  aba.value = 'grade';
  carregar();
});

const turma = computed(() => grade.value?.turmas.find((t) => t.id === turmaId.value) ?? null);
const pausado = computed(() => props.curso?.pausado === true);

const titulosDosItens = computed(() => Object.fromEntries(
  (grade.value?.modulos ?? []).flatMap((m) => m.itens.map((i) => [i.id, i.titulo])),
));
// Datas da turma em ordem, com o nome do item: a lista do Cronograma e o calendario.
const datas = computed(() => (turma.value?.datas ?? [])
  .map((d) => ({ ...d, titulo: titulosDosItens.value[d.item_id] ?? 'Item' }))
  .sort((a, b) => a.inicio.localeCompare(b.inicio)));
const eventos = computed(() => datas.value.map((d) => ({ titulo: d.titulo, inicio: d.inicio, fim: d.fim })));

const totalDeItens = computed(() => (grade.value?.modulos ?? []).reduce((soma, m) => soma + m.itens.length, 0));
const abas = computed(() => [
  { id: 'grade', label: 'Grade', icon: Squares2X2Icon, badge: totalDeItens.value || null },
  { id: 'cronograma', label: 'Cronograma', icon: CalendarDaysIcon, badge: datas.value.length || null },
]);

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
        <!-- As abas (ModuleTabs) trazem margem inferior propria; aqui dentro do modal ela encolhe. -->
        <div class="mt-4 [&_.module-tabs-wrapper]:mb-3">
          <ModuleTabs :tabs="abas" :active-tab="aba" @tab-change="(id) => { aba = id; }" />
        </div>

        <!-- Grade: so a estrutura do curso -->
        <section v-if="aba === 'grade'" aria-label="Grade do curso" class="max-h-96 min-w-0 overflow-y-auto pr-1">
          <p v-if="!grade.modulos.length" class="text-sm text-slate-500 dark:text-slate-400">A grade deste curso ainda não foi montada.</p>
          <div v-for="modulo in grade.modulos" :key="modulo.id" class="mb-3">
            <h4 class="flex items-baseline justify-between gap-2 text-sm font-semibold text-slate-800 dark:text-slate-100">
              <span class="min-w-0 break-words">{{ modulo.titulo }}</span>
              <span v-if="modulo.carga_horaria" class="shrink-0 text-xs font-normal text-slate-500 dark:text-slate-400">{{ modulo.carga_horaria }} h</span>
            </h4>
            <ul class="mt-1 divide-y divide-slate-100 dark:divide-slate-700/60">
              <li v-for="item in modulo.itens" :key="item.id" class="py-1.5 text-sm">
                <span class="block break-words text-slate-700 dark:text-slate-200">{{ item.titulo }}</span>
                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ item.tipo_label }}{{ item.obrigatorio ? '' : ' · opcional' }}</span>
              </li>
            </ul>
          </div>
        </section>

        <!-- Cronograma: turma, calendario e datas -->
        <section v-else aria-label="Cronograma do curso" class="min-w-0">
          <p v-if="!grade.tem_calendario" class="rounded-lg bg-slate-50 px-3 py-3 text-sm text-slate-600 dark:bg-slate-900/40 dark:text-slate-300">
            Curso no seu ritmo: não tem turma com datas. Você estuda quando quiser depois de se inscrever.
          </p>
          <p v-else-if="!grade.turmas.length" class="rounded-lg bg-slate-50 px-3 py-3 text-sm text-slate-600 dark:bg-slate-900/40 dark:text-slate-300">
            Nenhuma turma com inscrições abertas agora.
          </p>

          <template v-else>
            <div class="space-y-1">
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

            <p v-if="!datas.length" class="mt-4 rounded-lg bg-slate-50 px-3 py-3 text-sm text-slate-600 dark:bg-slate-900/40 dark:text-slate-300">
              O gestor ainda não lançou datas para esta turma.
            </p>
            <div v-else class="mt-4 grid gap-5 md:grid-cols-[16rem_minmax(0,1fr)]">
              <CalendarioDoCurso :eventos="eventos" />
              <ul class="max-h-80 min-w-0 divide-y divide-slate-100 overflow-y-auto pr-1 dark:divide-slate-700/60" aria-label="Datas da turma">
                <li v-for="data in datas" :key="`${data.item_id}-${data.inicio}`" class="flex items-start gap-3 py-1.5 text-sm">
                  <span class="w-24 shrink-0 rounded bg-blue-50 px-1.5 py-0.5 text-center text-xs font-medium text-blue-700 dark:bg-blue-500/15 dark:text-blue-200">{{ data.rotulo }}</span>
                  <span class="min-w-0 break-words text-slate-700 dark:text-slate-200">{{ data.titulo }}</span>
                </li>
              </ul>
            </div>
          </template>
        </section>
      </template>

      <div class="mt-5 flex items-center justify-end gap-2 border-t border-slate-100 pt-4 dark:border-slate-700/60">
        <Button variant="outline" @click="emit('fechar')">Fechar</Button>
        <span v-if="pausado" class="text-xs text-slate-500 dark:text-slate-400">Inscrições suspensas</span>
        <Button v-else :loading="inscrevendo" @click="emit('inscrever', curso, turma?.id ?? null)">Inscrever-se</Button>
      </div>
    </div>
  </Modal>
</template>
