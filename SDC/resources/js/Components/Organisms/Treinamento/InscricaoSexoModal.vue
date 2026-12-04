<script setup>
import { computed, ref, watch } from 'vue';
import Modal from '@/Components/Modal.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import SexoInscricaoField from '@/Components/Molecules/Treinamento/SexoInscricaoField.vue';
import EscolhaDeTurma from '@/Components/Molecules/Treinamento/EscolhaDeTurma.vue';
import DataNascimentoInscricaoField from '@/Components/Molecules/Treinamento/DataNascimentoInscricaoField.vue';

/*
 * Confirmacao da inscricao com as perguntas de sexo e data de nascimento.
 * `padrao` e `dataNascimentoPadrao` vem da ultima inscricao do mesmo inscrito
 * (pre-preenchem). Emite `confirmar` com { sexo, data_nascimento, turma_id }, vazios =
 * nao informado; quem abre faz o POST. `turmas` (opcional) traz as turmas abertas
 * da capacitacao com tutoria: com uma ela ja vem marcada; com varias o envio
 * espera a escolha e o emit leva turma_id. `turmaInicial` (opcional) ja marca a turma
 * escolhida antes, na grade do curso; o aluno ainda pode trocar.
 */
const props = defineProps({
  show: { type: Boolean, default: false },
  titulo: { type: String, default: '' },
  padrao: { type: String, default: null },
  dataNascimentoPadrao: { type: String, default: null },
  turmas: { type: Array, default: () => [] },
  turmaInicial: { type: Number, default: null },
  processando: { type: Boolean, default: false },
});
const emit = defineEmits(['fechar', 'confirmar']);

const sexo = ref('');
const dataNascimento = ref('');
const turmaId = ref(null);

const precisaEscolher = computed(() => props.turmas.length > 1 && turmaId.value === null);

watch(() => props.show, (aberto) => {
  if (!aberto) return;
  sexo.value = props.padrao ?? '';
  dataNascimento.value = props.dataNascimentoPadrao ?? '';
  // A turma vista no cronograma chega marcada; uma que saiu da lista (encheu, fechou) nao.
  const vista = props.turmas.find((turma) => turma.id === props.turmaInicial);
  turmaId.value = props.turmas.length === 1 ? props.turmas[0].id : vista?.id ?? null;
});

function confirmar() {
  if (precisaEscolher.value) return;
  emit('confirmar', { sexo: sexo.value, data_nascimento: dataNascimento.value, turma_id: turmaId.value });
}
</script>

<template>
  <Modal :show="show" max-width="md" @close="emit('fechar')">
    <form class="space-y-4 p-6" @submit.prevent="confirmar">
      <Heading :level="3" class="text-lg font-semibold">Confirmar inscrição</Heading>
      <Text v-if="titulo" color="muted">{{ titulo }}</Text>

      <EscolhaDeTurma v-if="turmas.length > 1" v-model="turmaId" :turmas="turmas" />
      <Text v-else-if="turmas.length === 1" size="sm" color="muted">{{ turmas[0].nome }} · {{ turmas[0].rotulo_aulas }}</Text>

      <SexoInscricaoField v-model="sexo" />
      <DataNascimentoInscricaoField v-model="dataNascimento" />

      <Text v-if="precisaEscolher" size="sm" color="muted" class="text-right">Escolha a turma.</Text>
      <div class="flex justify-end gap-2">
        <Button type="button" variant="outline" @click="emit('fechar')">Voltar</Button>
        <Button type="submit" variant="primary" :loading="processando" :disabled="precisaEscolher">Inscrever-se</Button>
      </div>
    </form>
  </Modal>
</template>
