<script setup>
import { computed, markRaw } from 'vue';
import {
  AcademicCapIcon, ArrowPathIcon, BookOpenIcon, CalendarDaysIcon, BuildingOffice2Icon, ClipboardDocumentListIcon,
  ClockIcon, ExclamationTriangleIcon, UserGroupIcon,
} from '@heroicons/vue/24/outline';
import Button from '@/Components/Atoms/Button/Button.vue';
import { situacaoDoCurso } from '@/Support/situacaoDoCurso';
import { semAcento } from '@/Support/texto';
import SeloAcessoCurso from '@/Components/Molecules/Treinamento/SeloAcessoCurso.vue';

/*
 * Card de curso no estilo catalogo: capa, selo de situacao, tipo,
 * titulo, descricao e carga horaria. Sem `capaUrl`, a capa e gerada (degrade +
 * icone pelo tema do titulo) ate o curso ganhar imagem propria.
 */
const props = defineProps({
  curso: { type: Object, required: true },
  // 'inscrito': mostra progresso e Continuar; 'disponivel': mostra Inscrever-se;
  // 'professor': selo de publicacao e rodape entregue pelo slot `rodape`.
  modo: { type: String, default: 'inscrito', validator: (v) => ['inscrito', 'disponivel', 'professor'].includes(v) },
  // Sobrepoe `curso.capa_url`, que e a capa enviada pelo professor.
  capaUrl: { type: String, default: null },
  loading: { type: Boolean, default: false },
  // Atualizacao para a versao vigente em andamento (botao Atualizar do card de formado).
  atualizando: { type: Boolean, default: false },
});

const emit = defineEmits(['inscrever', 'atualizar', 'cronograma']);

const CAPAS = [
  'from-[#16305c] via-[#1e4079] to-[#0b1a33]',
  'from-[#0f4c5c] via-[#14697d] to-[#082a33]',
  'from-[#7a2e0e] via-[#c2541b] to-[#3d1707]',
  'from-[#312e81] via-[#4338ca] to-[#1e1b4b]',
  'from-[#064e3b] via-[#047857] to-[#022c22]',
];

const TEMAS = [
  { termos: ['risco', 'desastre', 'alerta'], icone: ExclamationTriangleIcon },
  { termos: ['plano', 'contingencia', 'pae', 'emergencia'], icone: ClipboardDocumentListIcon },
  { termos: ['barragem', 'municip', 'prefeitura'], icone: BuildingOffice2Icon },
  { termos: ['agente', 'formacao', 'equipe'], icone: UserGroupIcon },
  { termos: ['plantao', 'turno', 'servico'], icone: ClockIcon },
];

const capaClasse = computed(() => CAPAS[Math.abs(Number(props.curso.id) || 0) % CAPAS.length]);

const icone = computed(() => {
  const titulo = semAcento(props.curso.titulo);
  const tema = TEMAS.find(({ termos }) => termos.some((t) => titulo.includes(t)));
  return markRaw(tema?.icone ?? AcademicCapIcon);
});

const novaVersao = computed(() => (props.modo === 'inscrito' ? props.curso.nova_versao ?? null : null));

const capa = computed(() => props.capaUrl ?? props.curso.capa_url ?? null);

// O selo e o filtro das listas usam a mesma regra (Support/situacaoDoCurso).
const situacao = computed(() => situacaoDoCurso(props.curso, props.modo));
const concluido = computed(() => situacao.value.chave === 'concluido');
const avaliacaoPendente = computed(() => situacao.value.chave === 'avaliacao');

// O card tambem mostra presencial/semipresencial: a modalidade vem do
// backend (eh_ead/modalidade_label) em vez do "EAD" fixo; a natureza e o tipo da capacitacao.
const temSala = computed(() => props.curso.eh_ead !== false);
const modalidade = computed(() => (props.curso.eh_ead === false ? (props.curso.modalidade_label || 'Presencial') : 'EAD'));
const natureza = computed(() => (props.curso.tipo_label || 'Capacitação'));

const selo = computed(() => situacao.value);

// Em Disponiveis, capa e titulo tambem abrem a grade e o cronograma (antes de se inscrever).
const abreCronograma = computed(() => props.modo === 'disponivel');
const rotuloCronograma = computed(() => `Ver grade e cronograma de ${props.curso.titulo}`);
</script>

<template>
  <article class="group flex h-full flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg dark:border-slate-700/50 dark:bg-slate-800/80">
    <!-- Capa -->
    <div class="relative h-36 overflow-hidden">
      <img v-if="capa" :src="capa" :alt="curso.titulo" class="h-full w-full object-cover" loading="lazy" />
      <div v-else :class="['h-full w-full bg-gradient-to-br', capaClasse]">
        <div class="absolute inset-0 opacity-25 [background-image:radial-gradient(circle_at_1px_1px,rgba(255,255,255,.55)_1px,transparent_0)] [background-size:14px_14px]" />
        <div class="absolute -right-6 -bottom-8 h-36 w-36 rounded-full bg-white/10 blur-xl" />
        <component :is="icone" class="absolute right-5 top-1/2 h-20 w-20 -translate-y-1/2 text-white/80 drop-shadow-lg transition-transform duration-300 group-hover:scale-110" />
        <div class="absolute bottom-3 left-4 flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-white/80">
          <span class="rounded bg-white/15 px-1.5 py-0.5">{{ modalidade }}</span>
          <span>SDC MG · CEDEC</span>
        </div>
      </div>
      <button
        v-if="abreCronograma"
        type="button"
        class="absolute inset-0 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-white"
        :aria-label="rotuloCronograma"
        @click="emit('cronograma', curso)"
      />
      <div :class="['absolute left-3 top-3 flex max-w-[calc(100%-1.5rem)] flex-wrap items-center gap-1.5', abreCronograma ? 'pointer-events-none' : '']">
        <span :class="['rounded px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide shadow', selo.classe]">
          {{ selo.texto }}
        </span>
        <SeloAcessoCurso :modo="curso.modo_acesso" />
        <span v-if="curso.versao_rotulo" class="rounded bg-slate-900/70 px-1.5 py-0.5 text-[11px] font-semibold text-white shadow">
          {{ curso.versao_rotulo }}
        </span>
      </div>
      <div v-if="$slots['capa-acoes']" class="absolute right-3 top-3">
        <slot name="capa-acoes" />
      </div>
    </div>

    <!-- Corpo -->
    <div class="flex flex-1 flex-col p-4">
      <p class="flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
        <BookOpenIcon class="h-4 w-4" />
        <span>{{ natureza }}</span>
        <span class="text-slate-300 dark:text-slate-600">|</span>
        <span class="truncate">{{ modalidade }}{{ curso.instrutor ? `, conduzido por ${curso.instrutor}` : '' }}</span>
      </p>

      <h3 class="mt-2 text-base font-bold leading-snug text-slate-900 dark:text-white">
        <button
          v-if="abreCronograma"
          type="button"
          class="cursor-pointer rounded text-left hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
          :aria-label="rotuloCronograma"
          @click="emit('cronograma', curso)"
        >{{ curso.titulo }}</button>
        <template v-else>{{ curso.titulo }}</template>
      </h3>
      <slot name="sob-titulo" />

      <p v-if="curso.descricao" class="mt-2 line-clamp-3 text-sm text-slate-600 dark:text-slate-400">
        {{ curso.descricao }}
      </p>

      <slot name="corpo" />

      <div v-if="$slots.rodape" class="mt-auto pt-4">
        <div class="border-t border-slate-100 pt-3 dark:border-slate-700/60">
          <slot name="rodape" />
        </div>
      </div>

      <div v-else class="mt-auto pt-4">
        <div v-if="modo === 'inscrito' && curso.aprovada && temSala" class="mb-3">
          <div class="h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
            <div :class="['h-full rounded-full transition-all', concluido ? 'bg-emerald-500' : 'bg-amber-500']" :style="{ width: `${Math.min(100, curso.percentual)}%` }" />
          </div>
          <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            {{ Math.round(curso.percentual) }}% concluído<template v-if="avaliacaoPendente"> · falta avaliar o curso</template>
          </p>
        </div>

        <p v-if="novaVersao" class="mb-3 flex items-start gap-1.5 text-sm font-medium text-sky-700 dark:text-sky-300">
          <ArrowPathIcon class="mt-0.5 h-4 w-4 shrink-0" />
          <span>Versão {{ novaVersao.rotulo.replace(/^v/, '') }} disponível<template v-if="novaVersao.itens_novos > 0">: +{{ novaVersao.itens_novos }} {{ novaVersao.itens_novos === 1 ? 'módulo' : 'módulos' }}</template></span>
        </p>

        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 border-t border-slate-100 pt-3 dark:border-slate-700/60">
          <span v-if="curso.carga_horaria" class="flex items-center gap-1.5 text-sm text-slate-600 dark:text-slate-300">
            <ClockIcon class="h-4 w-4" />
            {{ curso.carga_horaria }} horas
          </span>
          <span v-else />

          <span v-if="modo === 'disponivel' && curso.pausado" class="text-xs text-slate-500 dark:text-slate-400">Inscrições suspensas</span>
          <div v-else-if="modo === 'disponivel'" class="flex flex-wrap items-center gap-2">
            <Button size="sm" variant="outline" @click="emit('cronograma', curso)">
              <CalendarDaysIcon class="mr-1 h-4 w-4" aria-hidden="true" />Cronograma
            </Button>
            <Button size="sm" :loading="loading" @click="emit('inscrever', curso)">Inscrever-se</Button>
          </div>
          <div v-else-if="!temSala" class="flex flex-wrap items-center gap-2">
            <Button size="sm" variant="outline" :href="curso.detalhe_url">Ver curso</Button>
          </div>
          <div v-else-if="curso.aprovada" class="flex flex-wrap items-center gap-2">
            <Button v-if="curso.sala_url" size="sm" :variant="novaVersao ? 'outline' : 'primary'" :href="curso.sala_url">{{ concluido ? 'Revisar' : avaliacaoPendente ? 'Avaliar curso' : 'Continuar' }}</Button>
            <span v-else class="text-xs text-slate-500 dark:text-slate-400">{{ curso.encerrado || curso.situacao === 'DESATIVADO' ? 'Curso encerrado' : 'Curso pausado pelo professor' }}</span>
            <Button v-if="novaVersao" size="sm" :loading="atualizando" @click="emit('atualizar', curso)">Atualizar</Button>
          </div>
          <span v-else class="text-xs text-slate-500 dark:text-slate-400">Aguardando aprovação</span>
        </div>
      </div>
    </div>
  </article>
</template>
