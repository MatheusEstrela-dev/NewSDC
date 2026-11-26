<script setup>
/**
 * Move os alunos de uma turma para outra da mesma versao (necessario antes de
 * cancelar a turma). Quem ja concluiu o curso nao muda; as vagas do destino
 * sao conferidas no servidor (erro volta como flash e a janela fica aberta).
 */
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import SelectInput from '@/Components/Atoms/Input/SelectInput.vue';
import Button from '@/Components/Atoms/Button/Button.vue';

const props = defineProps({
  show: { type: Boolean, default: false },
  cursoId: { type: [Number, String], required: true },
  origem: { type: Object, default: null },
  // Turmas ativas que podem receber os alunos (TurmaResource).
  destinos: { type: Array, default: () => [] },
});
const emit = defineEmits(['fechar']);

const form = useForm({ destino_id: '' });

const opcoes = computed(() => props.destinos
  .filter((turma) => turma.id !== props.origem?.id)
  .map((turma) => ({ value: turma.id, label: `${turma.nome} · ${turma.rotulo_vagas}` })));

watch(() => props.show, (aberto) => {
  if (!aberto) return;
  form.reset();
  form.clearErrors();
});

function confirmar() {
  if (!props.origem || form.destino_id === '') return;

  form.post(route('treinamentos.gestor.turmas.mover', [props.cursoId, props.origem.id]), {
    preserveScroll: true,
    onSuccess: (page) => {
      if (page?.props?.flash?.error) return;
      emit('fechar');
    },
  });
}
</script>

<template>
  <Modal :show="show" max-width="md" @close="emit('fechar')">
    <form class="space-y-4 p-6" @submit.prevent="confirmar">
      <Heading :level="3" class="text-lg font-semibold">Mover alunos</Heading>
      <Text size="sm" color="muted">
        Os alunos da {{ origem?.nome }} (inscrições pendentes e aprovadas) vão para a turma escolhida.
        Quem já concluiu o curso continua onde está.
      </Text>

      <div>
        <label class="field-label">Turma de destino <span class="text-red-500">*</span></label>
        <SelectInput v-model="form.destino_id" :options="opcoes" placeholder="Escolha a turma" />
        <p v-if="form.errors.destino_id" class="field-error">{{ form.errors.destino_id }}</p>
      </div>

      <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end dark:border-slate-700/50">
        <Button type="button" variant="outline" @click="emit('fechar')">Voltar</Button>
        <Button type="submit" variant="primary" :disabled="form.destino_id === ''" :loading="form.processing">Mover alunos</Button>
      </div>
    </form>
  </Modal>
</template>

<style scoped>
.field-label { @apply mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300; }
.field-error { @apply mt-1 text-xs text-red-500; }
</style>
