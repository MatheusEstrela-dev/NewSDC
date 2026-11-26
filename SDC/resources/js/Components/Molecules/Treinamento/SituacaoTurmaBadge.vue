<script setup>
/**
 * Situacao da turma (Agendada, Inscrições abertas, Em andamento...). O rotulo e
 * a variante vem do enum SituacaoTurma do backend; aqui so se desenha o badge.
 */
import Badge from '@/Components/Atoms/Badge/Badge.vue';

defineProps({
  situacao: { type: String, default: '' },
  label: { type: String, required: true },
  variant: { type: String, default: 'default' },
});
</script>

<template>
  <Badge :variant="variant" size="sm" :data-situacao="situacao">{{ label }}</Badge>
</template>
