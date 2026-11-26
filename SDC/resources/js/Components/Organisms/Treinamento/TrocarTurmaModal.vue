<script setup>
/**
 * Troca de turma de uma inscricao, feita pelo gestor na lista de inscritos.
 * As vagas e a regra de quem ja concluiu sao do servidor (erro volta como
 * flash e a janela fica aberta).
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
  inscricao: { type: Object, default: null }, // { id, turma_id, inscrito_nome }
  // Turmas da versao (TurmaResource); as canceladas e a atual ficam de fora.
  turmas: { type: Array, default: () => [] },
});
const emit = defineEmits(['fechar']);

const form = useForm({ turma_id: '' });

const opcoes = computed(() => props.turmas
  .filter((turma) => !turma.cancelada && turma.id !== props.inscricao?.turma_id)
  .map((turma) => ({ value: turma.id, label: `${turma.nome} · ${turma.rotulo_aulas}` })));

watch(() => props.show, (aberto) => {
  if (!aberto) return;
  form.reset();
  form.clearErrors();
});

function confirmar() {
  if (!props.inscricao || form.turma_id === '') return;

  form.put(route('treinamentos.gestor.inscricoes.turma', [props.cursoId, props.inscricao.id]), {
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
      <Heading :level="3" class="text-lg font-semibold">Trocar de turma</Heading>
      <Text size="sm" color="muted">
        {{ inscricao?.inscrito_nome || 'O aluno' }} passa a seguir as datas da turma escolhida.
      </Text>

      <div>
        <label class="field-label">Nova turma <span class="text-red-500">*</span></label>
        <SelectInput v-model="form.turma_id" :options="opcoes" placeholder="Escolha a turma" />
        <p v-if="form.errors.turma_id" class="field-error">{{ form.errors.turma_id }}</p>
      </div>

      <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end dark:border-slate-700/50">
        <Button type="button" variant="outline" @click="emit('fechar')">Voltar</Button>
        <Button type="submit" variant="primary" :disabled="form.turma_id === ''" :loading="form.processing">Trocar de turma</Button>
      </div>
    </form>
  </Modal>
</template>

<style scoped>
.field-label { @apply mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300; }
.field-error { @apply mt-1 text-xs text-red-500; }
</style>
