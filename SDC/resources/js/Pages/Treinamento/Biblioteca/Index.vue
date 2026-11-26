<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { ChartBarIcon, PlusIcon } from '@heroicons/vue/24/outline';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import BibliotecaVitrine from '@/Components/Organisms/Treinamento/Biblioteca/BibliotecaVitrine.vue';
import MaterialFormModal from '@/Components/Organisms/Treinamento/Biblioteca/MaterialFormModal.vue';
import { moduleIcon } from '@/Support/moduleIcons';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';

defineOptions({ layout: AuthenticatedLayout });

defineProps({
  // Montada por MaterialBibliotecaResource::pagina (materiais, tipos, gerenciar e urls de gestao).
  biblioteca: { type: Object, required: true },
});

const { confirmacao, pedirConfirmacao, confirmar, cancelar } = useConfirmacao();

const formAberto = ref(false);
// null = novo material; com objeto, edicao.
const materialEmEdicao = ref(null);

function novo() {
  materialEmEdicao.value = null;
  formAberto.value = true;
}

function editar(material) {
  materialEmEdicao.value = material;
  formAberto.value = true;
}

function retirar(material) {
  pedirConfirmacao({
    title: 'Retirar material',
    message: `Retirar "${material.titulo}" da Biblioteca?`,
    description: 'O material some da vitrine e deixa de poder ser aberto ou baixado. O histórico de acessos continua nos indicadores.',
    variant: 'danger',
    confirmText: 'Retirar',
  }, () => router.delete(material.url_retirar, { preserveScroll: true }));
}
</script>

<template>
  <div class="pb-8">
    <PageHeader
      title="Integração de Saberes / Biblioteca"
      description="Cartilhas, folders, manuais e outros materiais da Defesa Civil para consultar e baixar"
      :icon-image="moduleIcon('treinamento')"
      variant="gradient"
    />

    <BibliotecaVitrine :biblioteca="biblioteca" @editar="editar" @retirar="retirar">
      <template v-if="biblioteca.gerenciar || biblioteca.url_indicadores" #acoes>
        <Button v-if="biblioteca.gerenciar" variant="primary" :icon="PlusIcon" @click="novo">Novo material</Button>
        <Button v-if="biblioteca.url_indicadores" variant="outline" :icon="ChartBarIcon" :href="biblioteca.url_indicadores">Indicadores</Button>
      </template>
    </BibliotecaVitrine>

    <MaterialFormModal
      v-if="biblioteca.gerenciar"
      :show="formAberto"
      :material="materialEmEdicao"
      :tipos="biblioteca.tipos"
      :visibilidades="biblioteca.visibilidades"
      :url-criar="biblioteca.url_criar"
      @fechar="formAberto = false"
    />

    <ConfirmDialog :is-open="confirmacao.aberto" v-bind="confirmacao.opcoes" @confirm="confirmar" @cancel="cancelar" />
  </div>
</template>
