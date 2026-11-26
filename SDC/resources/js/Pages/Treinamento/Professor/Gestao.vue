<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import MenuCurso from '@/Components/Organisms/Treinamento/Professor/MenuCurso.vue';
import GestaoCursoPainel from '@/Components/Organisms/Treinamento/Gestao/GestaoCursoPainel.vue';
import { moduleIcon } from '@/Support/moduleIcons';

defineOptions({ layout: AuthenticatedLayout });

defineProps({
  curso: { type: Object, required: true },
  historico: { type: Object, required: true },
  tipoEventoCronogramaOptions: { type: Array, default: () => [] },
  turmas: { type: Array, default: () => [] },
  turmas_config: { type: Object, default: () => ({ admite_varias: false, pode_criar: false, padrao_id: null }) },
  provas_da_versao: { type: Array, default: () => [] },
  inscricoes_url: { type: String, default: null },
  pendentes: { type: Number, default: 0 },
  lista_vip: { type: Object, default: null },
});
</script>

<template>
  <div>
    <PageHeader
      :title="curso.titulo"
      description="Turmas, cronograma e histórico do curso."
      :icon-image="moduleIcon('treinamento')"
      variant="gradient"
    />

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-[14rem_1fr]">
      <MenuCurso :curso="curso" ativo="gestao" :pendentes="pendentes" :lista-vip="lista_vip" />

      <GestaoCursoPainel
        :curso="curso"
        :historico="historico"
        :tipo-evento-cronograma-options="tipoEventoCronogramaOptions"
        :turmas="turmas"
        :turmas-config="turmas_config"
        :provas-da-versao="provas_da_versao"
        :inscricoes-url="inscricoes_url"
        :acoes-no-topo="false"
      />
    </div>
  </div>
</template>
