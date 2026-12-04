<script setup>
/**
 * Gestao avulsa do curso, para quem tem a Gestao sem abrir a area do curso (Lista VIP e links
 * antigos tambem chegam aqui). Mesmo painel da aba Gestao da area (Professor/Gestao), com o menu
 * lateral do curso: ele mostra o Conteudo so a quem abre a area (curso.area_do_curso). Lista
 * VIP, inscritos, detalhes e cancelar ficam no menu, nao soltos no cabecalho.
 */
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
  links: { type: Object, default: () => ({}) },
  lista_vip: { type: Object, default: null },
});
</script>

<template>
  <div>
    <PageHeader
      :title="curso.titulo"
      :description="`Gestão do curso · ${curso.modalidade_label}`"
      :icon-image="moduleIcon('treinamento')"
      variant="gradient"
    />

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-[14rem_1fr]">
      <MenuCurso :curso="curso" ativo="gestao" :lista-vip="lista_vip" />

      <GestaoCursoPainel
        :curso="curso"
        :historico="historico"
        :tipo-evento-cronograma-options="tipoEventoCronogramaOptions"
        :turmas="turmas"
        :turmas-config="turmas_config"
        :provas-da-versao="provas_da_versao"
        :inscricoes-url="links.inscricoes"
        :acoes-no-topo="false"
      />
    </div>
  </div>
</template>
