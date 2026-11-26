<script setup>
/**
 * Gestao do curso aberta pelo detalhe do curso, para as modalidades sem Area
 * do Gestor (presencial, semipresencial, online). O curso EAD usa a aba
 * Gestao da Area do Gestor (Professor/Gestao), com o mesmo painel.
 */
import { computed } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import GestaoCursoPainel from '@/Components/Organisms/Treinamento/Gestao/GestaoCursoPainel.vue';
import { moduleIcon } from '@/Support/moduleIcons';
import { usePermissions } from '@/Composables/usePermissions';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  curso: { type: Object, required: true },
  historico: { type: Object, required: true },
  tipoEventoCronogramaOptions: { type: Array, default: () => [] },
  turmas: { type: Array, default: () => [] },
  turmas_config: { type: Object, default: () => ({ admite_varias: false, pode_criar: false, padrao_id: null }) },
  provas_da_versao: { type: Array, default: () => [] },
  links: { type: Object, default: () => ({}) },
  lista_vip: { type: Object, default: null },
});

const { can } = usePermissions();

const rotuloListaVip = computed(() => (props.lista_vip?.modo === 'LISTA_VIP' ? `Lista VIP (${props.lista_vip.total})` : 'Lista VIP'));
</script>

<template>
  <div class="w-full space-y-6 pb-8">
    <PageHeader
      :title="curso.titulo"
      :description="`Gestão do curso · ${curso.modalidade_label}`"
      :icon-image="moduleIcon('treinamento')"
      variant="gradient"
    >
      <template #actions>
        <Button v-if="can('treinamento.gestor.acessar')" variant="outline" size="sm" :href="links.lista_vip">{{ rotuloListaVip }}</Button>
        <Button variant="outline" size="sm" :href="links.detalhes">Ver detalhes do curso</Button>
      </template>
    </PageHeader>

    <GestaoCursoPainel
      :curso="curso"
      :historico="historico"
      :tipo-evento-cronograma-options="tipoEventoCronogramaOptions"
      :turmas="turmas"
      :turmas-config="turmas_config"
      :provas-da-versao="provas_da_versao"
      :inscricoes-url="links.inscricoes"
    />
  </div>
</template>
