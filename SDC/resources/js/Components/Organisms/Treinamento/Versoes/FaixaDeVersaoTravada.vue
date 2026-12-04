<script setup>
/**
 * Faixa do Conteudo e das Provas quando a versao EAD esta travada (TravaDoConteudo):
 * diz por que nada muda e leva para a nova versao pelo mesmo atalho da tela do curso
 * (AtalhoDeNovaVersao). Com rascunho em andamento, abre o rascunho em vez de criar outro.
 */
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { DocumentDuplicateIcon, LockClosedIcon } from '@heroicons/vue/24/outline';
import Button from '@/Components/Atoms/Button/Button.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
  cursoId: { type: Number, required: true },
  // { travada, motivo, situacao (PUBLICADA|SUBSTITUIDA), rascunho_id, pode_criar_versao, pode_continuar_rascunho }
  trava: { type: Object, required: true },
  // Aba do rascunho a abrir: a mesma em que a pessoa esta.
  aba: { type: String, default: 'conteudo' },
});

const { show: toast } = useToast();
const { confirmacao, pedirConfirmacao, confirmar, cancelar } = useConfirmacao();
const enviando = ref(false);

const temAtalho = computed(() => props.trava.pode_criar_versao || props.trava.pode_continuar_rascunho);

const detalhe = computed(() => {
  if (props.trava.pode_continuar_rascunho) return 'Já existe um rascunho da nova versão: faça as mudanças nele.';
  if (props.trava.pode_criar_versao) return 'A nova versão começa como rascunho, com uma cópia deste conteúdo. As turmas e o histórico desta versão continuam como estão.';
  // Sem o atalho na versao publicada: falta a permissao de editar cursos.
  if (props.trava.situacao === 'PUBLICADA') return 'Peça a quem gerencia os cursos para criar a nova versão.';
  return '';
});

function abrirRascunho() {
  router.visit(route(`treinamentos.professor.${props.aba}`, props.trava.rascunho_id));
}

function criarVersao() {
  pedirConfirmacao({
    title: 'Criar nova versão',
    message: 'Criar uma nova versão deste curso?',
    description: 'O conteúdo desta versão é copiado para um rascunho. Inscrições, progresso e datas das turmas não são copiados.',
    confirmText: 'Criar nova versão',
  }, () => router.post(route('treinamentos.versoes.store', props.cursoId), {}, {
    onStart: () => { enviando.value = true; },
    onFinish: () => { enviando.value = false; },
    onError: (erros) => toast(Object.values(erros)[0] || 'Não foi possível criar a nova versão.', 'error'),
  }));
}
</script>

<template>
  <div role="status" class="flex flex-wrap items-center gap-3 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 dark:border-blue-900 dark:bg-blue-950/40">
    <LockClosedIcon class="h-6 w-6 shrink-0 text-blue-600 dark:text-blue-400" aria-hidden="true" />
    <div class="min-w-0 flex-1">
      <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ trava.motivo }}</p>
      <p class="text-xs text-slate-600 dark:text-slate-300">
        {{ detalhe }} As datas do cronograma, as turmas e os dados do curso continuam editáveis.
      </p>
    </div>
    <template v-if="temAtalho">
      <Button v-if="trava.pode_continuar_rascunho" size="sm" :icon="DocumentDuplicateIcon" @click="abrirRascunho">Continuar rascunho</Button>
      <Button v-else size="sm" :icon="DocumentDuplicateIcon" :loading="enviando" @click="criarVersao">Criar nova versão</Button>
    </template>
    <ConfirmDialog :is-open="confirmacao.aberto" v-bind="confirmacao.opcoes" @confirm="confirmar" @cancel="cancelar" />
  </div>
</template>
