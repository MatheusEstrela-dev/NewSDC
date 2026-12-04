<script setup>
import { computed, ref, watch } from 'vue';
import Modal from '@/Components/Modal.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import QuestaoCampos from '@/Components/Organisms/Treinamento/Professor/QuestaoCampos.vue';
import { mensagensDeErro } from '@/Composables/treinamento/useProvaApi';
import { corpoDo, problemasDo, rascunhoDe } from '@/Composables/treinamento/questaoRascunho';

/**
 * Criar/editar uma questao: enunciado e 2 a 10 alternativas, exatamente uma correta.
 * `salvar` recebe o corpo pronto e devolve uma promise; erros 422 aparecem aqui.
 */
const props = defineProps({
  show: { type: Boolean, default: false },
  questao: { type: Object, default: null },
  salvar: { type: Function, required: true },
});
const emit = defineEmits(['fechar']);

const rascunho = ref(rascunhoDe());
const erros = ref([]);
const processando = ref(false);
// Rascunho como abriu: com algo diferente, Esc e clique fora pedem confirmacao (Modal).
const inicial = ref('');
const alterada = computed(() => JSON.stringify(rascunho.value) !== inicial.value);

watch(() => props.show, (aberto) => {
  if (!aberto) return;
  erros.value = [];
  rascunho.value = rascunhoDe(props.questao);
  inicial.value = JSON.stringify(rascunho.value);
});

async function enviar() {
  erros.value = problemasDo(rascunho.value);
  if (erros.value.length) return;

  processando.value = true;
  try {
    await props.salvar(corpoDo(rascunho.value));
    emit('fechar');
  } catch (e) {
    erros.value = mensagensDeErro(e);
  } finally {
    processando.value = false;
  }
}
</script>

<template>
  <Modal :show="show" max-width="2xl" :alteracoes-pendentes="alterada" @close="emit('fechar')">
    <form class="space-y-4 p-6" @submit.prevent="enviar">
      <Heading :level="3" class="text-lg font-semibold">{{ questao ? 'Editar questão' : 'Nova questão' }}</Heading>

      <div
        v-if="questao?.tem_respostas"
        class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200"
      >
        Alunos já responderam esta questão: alterar o gabarito não reavalia as tentativas já enviadas.
        Alternativas removidas continuam registradas nas respostas antigas.
      </div>

      <ul v-if="erros.length" role="alert" class="list-disc space-y-1 pl-5 text-sm text-red-600">
        <li v-for="(erro, indice) in erros" :key="indice">{{ erro }}</li>
      </ul>

      <QuestaoCampos v-model="rascunho" prefixo="questao" />

      <div class="flex justify-end gap-2">
        <Button type="button" variant="outline" @click="emit('fechar')">Cancelar</Button>
        <Button type="submit" :loading="processando">Salvar</Button>
      </div>
    </form>
  </Modal>
</template>
