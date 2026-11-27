<script setup>
import { computed } from 'vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import {
  MAX_ALTERNATIVA, MAX_ALTERNATIVAS, MAX_ENUNCIADO, MIN_ALTERNATIVAS, novaAlternativa,
} from '@/Composables/treinamento/questaoRascunho';

/**
 * Enunciado e alternativas de uma questao em edicao, com a correta no radio. O formulario da
 * questao avulsa e a previa do "Importar de PDF ou Word" usam este bloco; o rascunho
 * (questaoRascunho.js) e editado no lugar, pelo v-model.
 */
const rascunho = defineModel({ type: Object, required: true });

const props = defineProps({
  // Separa ids e o grupo do radio quando ha varias questoes na mesma tela.
  prefixo: { type: String, default: 'questao' },
  linhas: { type: Number, default: 3 },
});

const podeAdicionar = computed(() => rascunho.value.alternativas.length < MAX_ALTERNATIVAS);
const podeRemover = computed(() => rascunho.value.alternativas.length > MIN_ALTERNATIVAS);
const letra = (indice) => String.fromCharCode(97 + indice);

function adicionar() {
  if (podeAdicionar.value) rascunho.value.alternativas.push(novaAlternativa());
}

function remover(alternativa) {
  if (!podeRemover.value) return;
  rascunho.value.alternativas = rascunho.value.alternativas.filter((a) => a.chave !== alternativa.chave);
  if (rascunho.value.correta === alternativa.chave) rascunho.value.correta = null;
}

const campo = 'w-full rounded-md border border-slate-300 px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-800';
</script>

<template>
  <div class="space-y-4">
    <div>
      <label :for="`${props.prefixo}-enunciado`" class="mb-1 block text-sm font-medium">Enunciado</label>
      <textarea :id="`${props.prefixo}-enunciado`" v-model="rascunho.enunciado" :rows="linhas" :maxlength="MAX_ENUNCIADO" :class="campo" />
    </div>

    <fieldset class="space-y-2">
      <legend class="mb-1 text-sm font-medium">Alternativas (marque a correta)</legend>
      <div v-for="(alternativa, indice) in rascunho.alternativas" :key="alternativa.chave" class="flex items-center gap-2">
        <input
          v-model="rascunho.correta"
          type="radio"
          :name="`${props.prefixo}-correta`"
          :value="alternativa.chave"
          :aria-label="`Alternativa ${letra(indice)} é a correta`"
          class="h-4 w-4 shrink-0"
        >
        <span class="w-5 shrink-0 text-sm font-medium text-slate-500 dark:text-slate-400" aria-hidden="true">{{ letra(indice) }})</span>
        <input
          v-model="alternativa.texto"
          type="text"
          :maxlength="MAX_ALTERNATIVA"
          :aria-label="`Texto da alternativa ${letra(indice)}`"
          :class="campo"
        >
        <Button type="button" size="sm" variant="outline" :disabled="!podeRemover" :aria-label="`Remover a alternativa ${letra(indice)}`" @click="remover(alternativa)">
          Remover
        </Button>
      </div>
      <Button type="button" size="sm" variant="outline" :disabled="!podeAdicionar" @click="adicionar">+ Alternativa</Button>
      <Text size="xs" color="muted">De {{ MIN_ALTERNATIVAS }} a {{ MAX_ALTERNATIVAS }} alternativas, uma correta.</Text>
    </fieldset>
  </div>
</template>
