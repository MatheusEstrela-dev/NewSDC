<script setup>
import { ref, watch } from 'vue';
import axios from 'axios';
import Modal from '@/Components/Modal.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import TextInput from '@/Components/Atoms/Input/TextInput.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import { useToast } from '@/Composables/useToast';

/*
 * Cadastro de pasta (atalho "Nova pasta" do formulario da capacitacao): grava
 * por JSON e devolve a pasta criada em `criado`, sem sair da pagina.
 */
const props = defineProps({
  show: { type: Boolean, default: false },
});
const emit = defineEmits(['fechar', 'criado']);

const { show: toast } = useToast();
const nome = ref('');
const descricao = ref('');
const erros = ref({});
const processando = ref(false);

watch(() => props.show, (aberto) => {
  if (!aberto) return;
  nome.value = '';
  descricao.value = '';
  erros.value = {};
});

const erro = (campo) => erros.value[campo]?.[0];

async function salvar() {
  processando.value = true;
  erros.value = {};
  try {
    const { data } = await axios.post(
      route('treinamentos.pastas.store'),
      { nome: nome.value, descricao: descricao.value },
      { headers: { Accept: 'application/json' } },
    );
    emit('criado', data.data);
    emit('fechar');
  } catch (e) {
    if (e.response?.status === 422) erros.value = e.response.data.errors ?? {};
    else toast('Não foi possível cadastrar a pasta.', 'error');
  } finally {
    processando.value = false;
  }
}
</script>

<template>
  <Modal :show="show" max-width="md" centralizado @close="emit('fechar')">
    <form class="space-y-4 p-6" @submit.prevent="salvar">
      <Heading :level="3" class="text-lg font-semibold">Nova pasta</Heading>

      <div>
        <label for="pasta-nome" class="field-label">Nome <span class="text-red-500">*</span></label>
        <TextInput id="pasta-nome" v-model="nome" :maxlength="120" placeholder="Ex: Gestão de Riscos" />
        <p v-if="erro('nome')" class="field-error">{{ erro('nome') }}</p>
      </div>

      <div>
        <label for="pasta-descricao" class="field-label">Descrição</label>
        <textarea
          id="pasta-descricao"
          v-model="descricao"
          rows="3"
          maxlength="255"
          class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
        ></textarea>
        <p v-if="erro('descricao')" class="field-error">{{ erro('descricao') }}</p>
      </div>

      <div class="flex justify-end gap-2">
        <Button type="button" variant="secondary" @click="emit('fechar')">Cancelar</Button>
        <Button type="submit" variant="success" :loading="processando" :disabled="!nome.trim()">
          Cadastrar
        </Button>
      </div>
    </form>
  </Modal>
</template>

<style scoped>
.field-label { @apply mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300; }
.field-error { @apply mt-1 text-xs text-red-500; }
</style>
