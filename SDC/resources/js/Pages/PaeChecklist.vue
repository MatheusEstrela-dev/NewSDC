<template>
  <Head :title="`${checklist.nome} - ${protocolo.num_protocolo}`" />

  <PaeTelaLayout
    :pasta="`checklist:${checklist.slug}`"
    :titulo="checklist.nome"
    :subtitulo="`Checklist GMG 83 · ${checklist.titulo}`"
    :icone="ClipboardDocumentCheckIcon"
    :protocolo="protocolo"
    :status-label="seloRotulo"
    :status-variant="seloVariante"
  >
    <template v-if="protocolo.arquivado" #avisos>
      <PaeAviso tom="aviso">Este protocolo está arquivado. O checklist permanece disponível para consulta.</PaeAviso>
    </template>

    <PaeChecklistPainel :protocolo-id="protocolo.id" :checklist="checklist" :pode-editar="can_edit" />
  </PaeTelaLayout>
</template>

<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PaeAviso from '@/Components/Molecules/Pae/PaeAviso.vue';
import PaeChecklistPainel from '@/Components/Organisms/Pae/Checklist/PaeChecklistPainel.vue';
import PaeTelaLayout from '@/Templates/Pae/PaeTelaLayout.vue';
import { ClipboardDocumentCheckIcon } from '@heroicons/vue/24/outline';
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  protocolo: { type: Object, required: true },
  checklist: { type: Object, required: true },
  can_edit: { type: Boolean, default: false },
});

const progresso = computed(() => props.protocolo.checklist.find((pasta) => pasta.slug === props.checklist.slug));
const seloRotulo = computed(() => (progresso.value.respondidos === progresso.value.total
  ? 'Completo'
  : `${progresso.value.respondidos} de ${progresso.value.total} respondidos`));
const seloVariante = computed(() => {
  if (progresso.value.nao) return 'danger';
  return progresso.value.respondidos === progresso.value.total ? 'success' : 'default';
});
</script>
