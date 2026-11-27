<script setup>
/**
 * Gestao do curso aberta pelo detalhe do curso, para as modalidades sem area do professor
 * (presencial, semipresencial, online). Mesmo padrao das telas do curso EAD (Professor/Gestao):
 * o menu lateral do curso ao lado do painel, sem a estrutura da turma, que e so do EAD. Lista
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
