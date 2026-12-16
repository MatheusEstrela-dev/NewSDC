<template>
  <Head :title="`Informações básicas - ${protocolo.num_protocolo}`" />

  <PaeTelaLayout
    pasta="informacoes"
    titulo="Informações básicas"
    subtitulo="Empreendedor, barragem e contatos do protocolo"
    :icone="BuildingOffice2Icon"
    :protocolo="protocolo"
    :status-label="protocolo.status_label"
  >
    <template v-if="bloqueio" #avisos>
      <PaeAviso tom="aviso">{{ bloqueio }}</PaeAviso>
    </template>

    <PaeInformacoesForm :key="protocolo.id" :protocolo-id="protocolo.id" :informacoes="informacoes" :opcoes="opcoes" :pode-editar="can_edit" />
  </PaeTelaLayout>
</template>

<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PaeAviso from '@/Components/Molecules/Pae/PaeAviso.vue';
import PaeInformacoesForm from '@/Components/Organisms/Pae/Informacoes/PaeInformacoesForm.vue';
import PaeTelaLayout from '@/Templates/Pae/PaeTelaLayout.vue';
import { BuildingOffice2Icon } from '@heroicons/vue/24/outline';
import { Head } from '@inertiajs/vue3';

defineOptions({ layout: AuthenticatedLayout });

defineProps({
  protocolo: { type: Object, required: true },
  informacoes: { type: Object, required: true },
  // Listas dos campos de escolha: municipio, metodo construtivo e nivel de emergencia.
  opcoes: { type: Object, required: true },
  // Motivo de a tela estar so para consulta.
  bloqueio: { type: String, default: null },
  can_edit: { type: Boolean, default: false },
});
</script>
