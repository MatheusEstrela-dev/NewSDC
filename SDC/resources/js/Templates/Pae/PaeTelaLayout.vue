<template>
  <div class="w-full min-w-0 pb-6">
    <DetalheHeader
      :title="titulo"
      :icon="icone"
      :subtitle="subtitulo"
      :status-label="statusLabel"
      :status-variant="statusVariant"
      context-label="Protocolo"
      :context-value="protocolo.num_protocolo"
    />

    <PaeProtocoloPastaLayout
      :protocolo="protocolo"
      :atual="pasta"
      :subitens="subitens"
      :subitem-ativo="subitemAtivo"
      @subitem="$emit('subitem', $event)"
    >
      <div v-if="$slots.avisos" class="mb-4 space-y-3">
        <slot name="avisos" />
      </div>

      <slot />
    </PaeProtocoloPastaLayout>
  </div>
</template>

<script setup>
import DetalheHeader from '@/Components/Molecules/DetalheHeader.vue';
import PaeProtocoloPastaLayout from '@/Templates/Pae/PaeProtocoloPastaLayout.vue';

defineProps({
  titulo: { type: String, required: true },
  icone: { type: [Object, Function], default: undefined },
  subtitulo: { type: String, default: '' },
  protocolo: { type: Object, required: true },
  // Item da pasta do protocolo que esta tela representa.
  pasta: { type: String, required: true },
  statusLabel: { type: String, default: '' },
  statusVariant: { type: String, default: 'default' },
  // Subdivisoes do item aberto na pasta (ex.: categorias dos anexos).
  subitens: { type: Array, default: () => [] },
  subitemAtivo: { type: String, default: null },
});

defineEmits(['subitem']);
</script>
