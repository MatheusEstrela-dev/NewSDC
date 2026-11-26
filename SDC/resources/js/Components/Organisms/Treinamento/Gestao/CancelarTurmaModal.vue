<script setup>
/**
 * Cancelamento de turma pela Area do Gestor. Motivo opcional. A regra (turma
 * padrao e turma com inscrito pendente ou aprovado nao cancelam) e do TurmaService: o erro
 * volta como flash e a janela fica aberta (mesmo padrao do CronogramaTramitacaoPanel).
 */
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Button from '@/Components/Atoms/Button/Button.vue';

const props = defineProps({
  show: { type: Boolean, default: false },
  cursoId: { type: [Number, String], required: true },
  turma: { type: Object, default: null },
});
const emit = defineEmits(['fechar']);

const form = useForm({ motivo: '' });

function confirmar() {
  if (!props.turma) return;

  form.post(route('treinamentos.gestor.turmas.cancelar', [props.cursoId, props.turma.id]), {
    preserveScroll: true,
    onSuccess: (page) => {
      if (page?.props?.flash?.error) return;
      form.reset();
      emit('fechar');
    },
  });
}
</script>

<template>
  <Modal :show="show" max-width="md" @close="emit('fechar')">
    <form class="space-y-4 p-6" @submit.prevent="confirmar">
      <Heading :level="3" class="text-lg font-semibold">Cancelar turma</Heading>
      <Text size="sm" color="muted">
        A {{ turma?.nome }} será cancelada. Só é possível cancelar turma sem inscritos: mova os alunos para outra turma antes. Essa ação fica registrada no histórico.
      </Text>

      <div>
        <label class="field-label">Motivo (opcional)</label>
        <textarea
          v-model="form.motivo"
          rows="3"
          maxlength="500"
          class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
        ></textarea>
        <p v-if="form.errors.motivo" class="field-error">{{ form.errors.motivo }}</p>
      </div>

      <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end dark:border-slate-700/50">
        <Button type="button" variant="outline" @click="emit('fechar')">Voltar</Button>
        <Button type="submit" variant="danger" :loading="form.processing">Cancelar turma</Button>
      </div>
    </form>
  </Modal>
</template>

<style scoped>
.field-label { @apply mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300; }
.field-error { @apply mt-1 text-xs text-red-500; }
</style>
