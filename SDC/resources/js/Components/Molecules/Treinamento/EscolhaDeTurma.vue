<script setup>
/*
 * Escolha da turma na inscricao: um card por turma com nome, periodo de
 * inscricao, periodo das aulas e vagas. `turmas` vem de TurmaResource::opcoes.
 * Com somenteLeitura so lista (vitrine do curso); senao e um grupo de radios.
 */
defineProps({
  modelValue: { type: Number, default: null },
  turmas: { type: Array, default: () => [] },
  somenteLeitura: { type: Boolean, default: false },
  nome: { type: String, default: 'turma_id' },
});
defineEmits(['update:modelValue']);
</script>

<template>
  <fieldset class="min-w-0">
    <legend class="mb-2 text-sm font-medium text-slate-700 dark:text-slate-200">
      {{ somenteLeitura ? 'Turmas com inscrições abertas' : 'Escolha a turma' }}
    </legend>

    <ul class="space-y-2">
      <li v-for="turma in turmas" :key="turma.id" class="min-w-0">
        <component
          :is="somenteLeitura ? 'div' : 'label'"
          class="block rounded-lg border p-3 text-sm"
          :class="[
            !somenteLeitura && modelValue === turma.id
              ? 'border-blue-500 bg-blue-50 dark:border-blue-400 dark:bg-blue-900/20'
              : 'border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800',
            somenteLeitura ? '' : 'cursor-pointer hover:border-blue-400',
          ]"
        >
          <span class="flex items-start gap-3">
            <input
              v-if="!somenteLeitura"
              type="radio"
              :name="nome"
              :value="turma.id"
              :checked="modelValue === turma.id"
              class="mt-1 shrink-0"
              @change="$emit('update:modelValue', turma.id)"
            />
            <span class="min-w-0 flex-1">
              <span class="block break-words font-medium text-slate-900 dark:text-slate-100">{{ turma.nome }}</span>
              <span v-if="turma.rotulo_inscricoes" class="block text-slate-600 dark:text-slate-300">{{ turma.rotulo_inscricoes }}</span>
              <span class="block text-slate-600 dark:text-slate-300">{{ turma.rotulo_aulas }}</span>
              <span class="block text-xs text-slate-500 dark:text-slate-400">{{ turma.rotulo_vagas }}</span>
            </span>
          </span>
        </component>
      </li>
    </ul>
  </fieldset>
</template>
