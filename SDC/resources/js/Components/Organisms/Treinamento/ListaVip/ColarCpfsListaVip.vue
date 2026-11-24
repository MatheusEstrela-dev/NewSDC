<script setup>
import { ref, computed } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import FormTextarea from '@/Components/Molecules/Form/FormTextarea.vue';

const props = defineProps({
  cursoId: { type: Number, required: true },
});

const texto = ref('');
const enviando = ref(false);
const resultado = ref(null);
const falhou = ref(false);

// Planilha costuma comer o zero a esquerda; o sistema NAO completa sozinho (acertaria o CPF de um terceiro).
const dicaDeZero = (cpf) => String(cpf).replace(/\D/g, '').length === 10;

const resumo = computed(() => (resultado.value
  ? `${resultado.value.adicionados} adicionado(s) · ${resultado.value.ja_estavam} já estava(m) na lista`
  : ''));

async function enviar() {
  if (texto.value.trim() === '' || enviando.value) return;

  enviando.value = true;
  falhou.value = false;
  try {
    const { data } = await axios.post(route('treinamentos.gestor.lista-vip.colar', props.cursoId), { cpfs: texto.value });
    resultado.value = data;
    if ((data.invalidos ?? []).length === 0) texto.value = '';
    router.reload({ only: ['pessoas', 'lista_vip'], preserveScroll: true });
  } catch {
    resultado.value = null;
    falhou.value = true;
  } finally {
    enviando.value = false;
  }
}
</script>

<template>
  <CardBase>
    <FormTextarea
      v-model="texto"
      label="Colar CPFs"
      placeholder="Um por linha, ou separados por vírgula, ponto e vírgula ou espaço. Pode colar com máscara."
      :rows="5"
    />

    <div class="mt-3 flex flex-wrap items-center gap-3">
      <Button size="sm" variant="primary" :disabled="enviando || texto.trim() === ''" @click="enviar">Adicionar CPFs</Button>
    </div>

    <p v-if="falhou" role="alert" class="mt-3 text-sm text-red-600 dark:text-red-400">Não foi possível adicionar os CPFs agora.</p>

    <div v-if="resultado" role="status" class="mt-3 space-y-1 text-sm text-slate-700 dark:text-slate-300">
      <p>{{ resumo }}</p>
      <template v-if="(resultado.invalidos ?? []).length > 0">
        <p class="min-w-0 break-words text-amber-700 dark:text-amber-300">CPFs inválidos: {{ resultado.invalidos.join(', ') }}</p>
        <p v-if="resultado.invalidos.some(dicaDeZero)" class="text-xs text-slate-500 dark:text-slate-400">
          Há CPF com 10 dígitos: confira o zero à esquerda.
        </p>
      </template>
    </div>
  </CardBase>
</template>
