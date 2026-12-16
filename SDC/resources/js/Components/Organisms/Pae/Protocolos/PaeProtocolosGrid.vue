<template>
  <div v-if="loading" class="p-12 text-center">
    <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600 dark:border-blue-400"></div>
    <p class="mt-4 text-slate-600 dark:text-slate-400">Carregando...</p>
  </div>

  <ListEmptyState v-else-if="protocolos.length === 0" :icon="DocumentTextIcon" title="Nenhum protocolo encontrado" :helper="ajudaVazia" />

  <div v-else class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <PaeProtocoloCard
      v-for="p in protocolos"
      :key="p.id"
      :protocolo="p"
      :can-edit="canEdit"
      :can-delete="canDelete"
      :can-atribuir="canAtribuir"
      :can-check="canCheck"
      :can-pdf="canPdf"
      :can-create="canCreate"
      @view="$emit('view', $event)"
      @print="$emit('print', $event)"
      @edit="$emit('edit', $event)"
      @history="$emit('history', $event)"
      @notifications="$emit('history', $event, 'notificacoes')"
      @check="$emit('check', $event)"
      @pdf="$emit('pdf', $event)"
      @archive="$emit('archive', $event)"
      @assign="$emit('assign', $event)"
      @relate="$emit('relate', $event)"
    />
  </div>
</template>

<script setup>
import DocumentTextIcon from '@/Components/Icons/DocumentTextIcon.vue';
import ListEmptyState from '@/Components/Molecules/ListEmptyState.vue';
import PaeProtocoloCard from '@/Components/Molecules/Pae/Protocolos/PaeProtocoloCard.vue';

defineProps({
  protocolos: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  ajudaVazia: { type: String, default: undefined },
  canEdit: { type: Boolean, default: false },
  canDelete: { type: Boolean, default: false },
  canAtribuir: { type: Boolean, default: false },
  canCheck: { type: Boolean, default: false },
  canPdf: { type: Boolean, default: false },
  canCreate: { type: Boolean, default: false },
});

// `history` leva tambem a aba que deve abrir.
defineEmits(['view', 'print', 'edit', 'history', 'check', 'pdf', 'archive', 'assign', 'relate']);
</script>
