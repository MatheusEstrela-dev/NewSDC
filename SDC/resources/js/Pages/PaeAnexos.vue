<template>
  <Head :title="`Anexos - ${protocolo.num_protocolo}`" />

  <PaeTelaLayout
    pasta="anexos"
    titulo="Anexos do protocolo"
    :icone="PaperClipIcon"
    :subtitulo="subtituloDoPae(protocolo)"
    :protocolo="protocolo"
    :status-label="protocolo.status_label"
    :subitens="subitens"
    :subitem-ativo="categoria ?? 'todas'"
    @subitem="categoria = $event === 'todas' ? null : $event"
  >
    <template v-if="bloqueio" #avisos>
      <PaeAviso tom="aviso">{{ bloqueio }}</PaeAviso>
    </template>

    <PaeAnexosPainel
      :protocolo-id="protocolo.id"
      :items="anexos"
      :historico="historico"
      :categorias="categorias"
      :categoria-ativa="categoria"
      :pode-enviar="pode_enviar"
      :pode-remover="pode_remover"
    />
  </PaeTelaLayout>
</template>

<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PaeAviso from '@/Components/Molecules/Pae/PaeAviso.vue';
import PaeAnexosPainel from '@/Components/Organisms/Pae/Anexos/PaeAnexosPainel.vue';
import PaeTelaLayout from '@/Templates/Pae/PaeTelaLayout.vue';
import { subtituloDoPae } from '@/utils/paeTela';
import { PaperClipIcon } from '@heroicons/vue/24/outline';
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  protocolo: { type: Object, required: true },
  anexos: { type: Array, default: () => [] },
  historico: { type: Array, default: () => [] },
  categorias: { type: Array, default: () => [] },
  // Motivo de os anexos estarem so para consulta.
  bloqueio: { type: String, default: null },
  pode_enviar: { type: Boolean, default: false },
  pode_remover: { type: Boolean, default: false },
});

// Categoria aberta na pasta; null mostra todas.
const categoria = ref(null);

// Pasta com filhas (o Anexo B) soma as filhas e so as expande quando ela, ou
// uma filha, esta aberta: a arvore nao vira uma lista de 20 itens.
const subitens = computed(() => {
  const contagem = props.anexos.reduce((acc, anexo) => ({ ...acc, [anexo.categoria]: (acc[anexo.categoria] ?? 0) + 1 }), {});
  const aberta = props.categorias.find((c) => c.value === categoria.value);
  const ramoAberto = aberta?.pai ?? aberta?.value;
  const total = (valor) => props.categorias
    .filter((c) => c.value === valor || c.pai === valor)
    .reduce((soma, c) => soma + (contagem[c.value] ?? 0), 0);

  return [
    { id: 'todas', label: 'Todas', badge: props.anexos.length },
    ...props.categorias
      .filter((c) => !c.pai || c.pai === ramoAberto)
      .map((c) => ({ id: c.value, label: c.label, badge: c.pai ? (contagem[c.value] ?? 0) : total(c.value), filho: !!c.pai })),
  ];
});
</script>
