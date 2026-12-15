<template>
  <Head :title="`${checklist.nome} - ${protocolo.num_protocolo}`" />

  <PaeTelaLayout
    :pasta="`checklist:${checklist.slug}`"
    :titulo="checklist.nome"
    :subtitulo="`${checklist.titulo} · ${subtituloDoPae(protocolo)}`"
    :icone="ClipboardDocumentCheckIcon"
    :protocolo="protocolo"
    :status-label="seloRotulo"
    :status-variant="seloVariante"
  >
    <template v-if="checklist.bloqueio || acompanhamento" #avisos>
      <PaeAviso v-if="checklist.bloqueio" tom="aviso">{{ checklist.bloqueio }}</PaeAviso>
      <PaeProximaEtapa v-if="acompanhamento" :acompanhamento="acompanhamento" :protocolo-id="protocolo.id" @abrir="abrirAcompanhamento" />
    </template>

    <PaeChecklistPainel :key="chaveDoPainel" :protocolo-id="protocolo.id" :checklist="checklist" :pode-editar="can_edit" :itens-indicados="itensIndicados" />
  </PaeTelaLayout>
</template>

<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PaeAviso from '@/Components/Molecules/Pae/PaeAviso.vue';
import PaeChecklistPainel from '@/Components/Organisms/Pae/Checklist/PaeChecklistPainel.vue';
import PaeProximaEtapa from '@/Components/Organisms/Pae/Protocolos/PaeProximaEtapa.vue';
import PaeTelaLayout from '@/Templates/Pae/PaeTelaLayout.vue';
import { subtituloDoPae } from '@/utils/paeTela';
import { ClipboardDocumentCheckIcon } from '@heroicons/vue/24/outline';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  protocolo: { type: Object, required: true },
  checklist: { type: Object, required: true },
  can_edit: { type: Boolean, default: false },
  // So na pasta que conclui a analise: etapa do fluxo e o que falta para avancar.
  acompanhamento: { type: Object, default: null },
});

// ?itens=A.1,B.2: itens apontados pela "Proxima etapa" como impedimento.
const page = usePage();
const itensIndicados = computed(() => (new URL(page.url, window.location.origin).searchParams.get('itens') ?? '').split(',').filter(Boolean));
const chaveDoPainel = computed(() => `${props.checklist.slug}:${itensIndicados.value.join(',')}`);

// Notificar, atribuir e emitir o CCPAE ficam no acompanhamento do protocolo, na listagem.
function abrirAcompanhamento({ tipo, alvo }) {
  router.visit(route('pae.protocolos.index', { acompanhar: props.protocolo.id, ...(tipo === 'aba' ? { aba: alvo } : {}) }));
}

const progresso = computed(() => props.protocolo.checklist.find((pasta) => pasta.slug === props.checklist.slug));
const seloRotulo = computed(() => {
  if (progresso.value.pendencias) return `${progresso.value.pendencias} pendência(s)`;
  return progresso.value.respondidos === progresso.value.total
    ? 'Completo'
    : `${progresso.value.respondidos} de ${progresso.value.total} respondidos`;
});
const seloVariante = computed(() => {
  if (progresso.value.pendencias) return 'danger';
  return progresso.value.respondidos === progresso.value.total ? 'success' : 'default';
});
</script>
