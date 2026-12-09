<script setup>
import { computed } from 'vue';
import { admiteTutoria } from '@/Support/categoriaOferta';

/*
 * Opcao "Com tutoria" do cadastro/edicao da capacitacao. So aparece para EAD fora
 * de evento (admiteTutoria). Online e semipresencial ja sao "com
 * tutoria" por natureza, e o backend grava false nos demais casos de qualquer forma.
 */

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  modalidade: { type: String, default: null },
  tipo: { type: String, default: null },
  erro: { type: String, default: null },
});

const emit = defineEmits(['update:modelValue']);

const visivel = computed(() => admiteTutoria(props));
</script>

<template>
  <div v-if="visivel">
    <label class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
      <input
        type="checkbox"
        :checked="modelValue"
        class="mt-0.5 rounded border-slate-300 dark:border-slate-600"
        @change="emit('update:modelValue', $event.target.checked)"
      />
      <span>
        Com tutoria
        <span class="block text-xs text-slate-500 dark:text-slate-400">
          Um tutor acompanha a turma. Com ou sem tutoria, o curso pode ter várias turmas, cada uma com as suas datas;
          sem tutoria, a inscrição é aprovada na hora.
        </span>
      </span>
    </label>
    <p v-if="erro" class="mt-1 text-xs text-red-500">{{ erro }}</p>
  </div>
</template>
