<script setup>
/**
 * Criar/editar/prorrogar turma (Area do Gestor). `turma` null = nova turma, que pode
 * nascer sem as datas das aulas (fica "Sem datas" ate recebe-las).
 * Na turma padrao, datas e vagas sao as do proprio curso: mudar aqui muda o
 * curso. Erro de regra volta como flash e a janela fica aberta; erro de
 * validacao aparece abaixo do campo.
 */
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import TextInput from '@/Components/Atoms/Input/TextInput.vue';
import Button from '@/Components/Atoms/Button/Button.vue';

const props = defineProps({
  show: { type: Boolean, default: false },
  cursoId: { type: [Number, String], required: true },
  turma: { type: Object, default: null },
});
const emit = defineEmits(['fechar']);

const editando = computed(() => props.turma !== null);

const form = useForm({
  nome: '',
  inscricoes_inicio: '',
  inscricoes_fim: '',
  aulas_inicio: '',
  aulas_fim: '',
  vagas: '',
});

watch(() => props.show, (aberto) => {
  if (!aberto) return;

  form.clearErrors();
  form.reset();

  if (props.turma) {
    form.nome = props.turma.nome ?? '';
    form.inscricoes_inicio = props.turma.inscricoes_inicio ?? '';
    form.inscricoes_fim = props.turma.inscricoes_fim ?? '';
    form.aulas_inicio = props.turma.aulas_inicio ?? '';
    form.aulas_fim = props.turma.aulas_fim ?? '';
    form.vagas = props.turma.vagas ?? '';
  }
});

function salvar() {
  const rota = editando.value
    ? route('treinamentos.gestor.turmas.update', [props.cursoId, props.turma.id])
    : route('treinamentos.gestor.turmas.store', props.cursoId);

  const metodo = editando.value ? 'put' : 'post';

  form.transform((dados) => ({ ...dados, vagas: dados.vagas === '' ? null : dados.vagas }));
  form[metodo](rota, {
    preserveScroll: true,
    onSuccess: (page) => {
      if (page?.props?.flash?.error) return;
      emit('fechar');
    },
  });
}
</script>

<template>
  <Modal :show="show" max-width="lg" @close="emit('fechar')">
    <form class="space-y-4 p-6" @submit.prevent="salvar">
      <Heading :level="3" class="text-lg font-semibold">{{ editando ? 'Editar turma' : 'Nova turma' }}</Heading>
      <Text v-if="turma?.padrao" size="sm" color="muted">
        As datas das aulas e as vagas da turma padrão são as do próprio curso: mudar aqui muda o curso.
      </Text>

      <div>
        <label class="field-label">Nome</label>
        <TextInput v-model="form.nome" :maxlength="80" placeholder="Em branco = nome automático (Turma N)" />
        <p v-if="form.errors.nome" class="field-error">{{ form.errors.nome }}</p>
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
          <label class="field-label">Início das aulas</label>
          <TextInput v-model="form.aulas_inicio" type="date" />
          <p v-if="form.errors.aulas_inicio" class="field-error">{{ form.errors.aulas_inicio }}</p>
        </div>
        <div>
          <label class="field-label">Fim das aulas</label>
          <TextInput v-model="form.aulas_fim" type="date" />
          <p v-if="form.errors.aulas_fim" class="field-error">{{ form.errors.aulas_fim }}</p>
        </div>
        <div>
          <label class="field-label">Início das inscrições</label>
          <TextInput v-model="form.inscricoes_inicio" type="date" />
          <p v-if="form.errors.inscricoes_inicio" class="field-error">{{ form.errors.inscricoes_inicio }}</p>
        </div>
        <div>
          <label class="field-label">Fim das inscrições</label>
          <TextInput v-model="form.inscricoes_fim" type="date" />
          <p v-if="form.errors.inscricoes_fim" class="field-error">{{ form.errors.inscricoes_fim }}</p>
        </div>
      </div>
      <Text size="xs" color="muted">
        Sem início, as inscrições abrem logo na publicação; sem fim, ficam abertas até o fim das aulas.
      </Text>
      <Text v-if="!turma?.padrao" size="xs" color="muted">
        Ainda não tem as datas das aulas? Deixe início e fim em branco: a turma fica "Sem datas",
        sem inscrições e com a sala fechada, até você informá-las em Editar.
      </Text>

      <div>
        <label class="field-label">Vagas (em branco = ilimitadas)</label>
        <TextInput v-model="form.vagas" type="number" min="1" />
        <p v-if="form.errors.vagas" class="field-error">{{ form.errors.vagas }}</p>
      </div>

      <div class="flex flex-col-reverse gap-2 border-t border-slate-200 pt-4 sm:flex-row sm:justify-end dark:border-slate-700/50">
        <Button type="button" variant="outline" @click="emit('fechar')">Cancelar</Button>
        <Button type="submit" variant="primary" :loading="form.processing">{{ editando ? 'Salvar' : 'Criar turma' }}</Button>
      </div>
    </form>
  </Modal>
</template>

<style scoped>
.field-label { @apply mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300; }
.field-error { @apply mt-1 text-xs text-red-500; }
</style>
