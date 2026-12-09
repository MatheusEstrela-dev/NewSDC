<script setup>
/**
 * Gestao do curso (issue #86): situacao, resumo das inscricoes, turmas (cada
 * uma com vagas, periodo e cronograma), historico e cancelamento.
 * Compartilhado pela aba Gestao da Area do Gestor (EAD) e pela pagina avulsa
 * das demais modalidades (Gestao/Show), que so mudam a moldura em volta.
 */
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import StatusExibicaoCursoBadge from '@/Components/Molecules/Treinamento/StatusExibicaoCursoBadge.vue';
import TurmasPainel from '@/Components/Organisms/Treinamento/Gestao/TurmasPainel.vue';
import CronogramaPainel from '@/Components/Organisms/Treinamento/Gestao/CronogramaPainel.vue';
import HistoricoCursoList from '@/Components/Organisms/Treinamento/Gestao/HistoricoCursoList.vue';
import CancelarCursoModal from '@/Components/Organisms/Treinamento/Gestao/CancelarCursoModal.vue';
import { usePermissions } from '@/Composables/usePermissions';

const props = defineProps({
  curso: { type: Object, required: true },
  historico: { type: Object, required: true },
  tipoEventoCronogramaOptions: { type: Array, default: () => [] },
  turmas: { type: Array, default: () => [] },
  turmasConfig: { type: Object, default: () => ({ admite_varias: false, pode_criar: false, padrao_id: null }) },
  provasDaVersao: { type: Array, default: () => [] },
  inscricoesUrl: { type: String, default: null },
  // Curso EAD tem Inscritos, Cancelar e detalhes no menu do curso; sem menu (pagina avulsa) ficam no topo.
  acoesNoTopo: { type: Boolean, default: true },
});

const { can } = usePermissions();

const podeConfigurar = computed(() => can('treinamento.cursos.configurar'));
const podeMoverAlunos = computed(() => can('treinamento.inscricoes.manage'));
const podeCancelarTurma = computed(() => can('treinamento.cursos.cancelar'));
const podeCancelar = computed(() => props.acoesNoTopo && can('treinamento.cursos.cancelar') && props.curso.cancelavel);

// StatusExibicaoCurso::getBadgeColor() do backend - GestaoCursoConsulta::resumo()
// so manda o `variant` (semantica do Badge), que repete "info" para Publicado
// e Em andamento. A COR (indigo vs azul) e o que distingue os dois aqui, e
// como enum e curto e estavel (bloco 1), o mapa e repetido no cliente.
const CORES_STATUS = { PLANEJADO: 'gray', PUBLICADO: 'indigo', EM_ANDAMENTO: 'blue', CONCLUIDO: 'green', CANCELADO: 'red' };
const corStatus = computed(() => CORES_STATUS[props.curso.status_exibicao] ?? 'gray');

const resumo = computed(() => [
  { rotulo: 'Inscritos', valor: props.curso.total_inscricoes },
  { rotulo: 'Pendentes', valor: props.curso.inscricoes_pendentes },
  { rotulo: 'Vagas ocupadas', valor: props.curso.vagas_ocupadas },
  { rotulo: 'Vagas restantes', valor: props.curso.vagas_restantes ?? '∞' },
  { rotulo: 'Modalidade', valor: props.curso.modalidade_label },
]);

function recarregar(campos) {
  router.reload({ only: campos, preserveScroll: true });
}

const modalCancelar = ref(false);
</script>

<template>
  <div class="min-w-0 space-y-6">
    <div class="flex flex-wrap items-center gap-2">
      <StatusExibicaoCursoBadge :color="corStatus" :label="curso.status_exibicao_label" />
      <Badge v-if="curso.situacao !== 'ATIVO'" variant="warning" size="sm">{{ curso.situacao_label }}</Badge>
      <Badge v-if="curso.publicado" variant="info" size="sm">Publicado no Portal</Badge>
      <div class="ml-auto flex flex-wrap gap-2">
        <Button v-if="acoesNoTopo && inscricoesUrl" variant="secondary" size="sm" :href="inscricoesUrl">
          Inscritos ({{ curso.total_inscricoes }})
        </Button>
        <Button v-if="podeCancelar" variant="danger" size="sm" @click="modalCancelar = true">Cancelar curso</Button>
      </div>
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
      <CardBase v-for="item in resumo" :key="item.rotulo" padding="md">
        <Text size="xs" color="muted">{{ item.rotulo }}</Text>
        <Text size="lg" class="font-semibold">{{ item.valor }}</Text>
      </CardBase>
    </div>

    <!-- #turmas: o "Gerenciar turmas" da aba Turmas dos detalhes do curso abre a Gestao aqui. -->
    <div id="turmas" class="scroll-mt-24">
      <TurmasPainel
        :curso-id="curso.id"
        :turmas="turmas"
        :config="turmasConfig"
        :pode-configurar="podeConfigurar"
        :pode-cancelar="podeCancelarTurma"
        :pode-mover="podeMoverAlunos"
      />
    </div>

    <!-- #cronograma: o atalho "Cronograma das turmas" dos detalhes do curso abre a Gestao aqui. -->
    <div id="cronograma" class="scroll-mt-24">
      <CronogramaPainel
        :treinamento-id="curso.id"
        :tipo-options="tipoEventoCronogramaOptions"
        :pode-configurar="podeConfigurar"
        :turmas="turmas"
        :padrao-id="turmasConfig.padrao_id"
        :provas-da-versao="provasDaVersao"
        @alterado="recarregar(['historico'])"
      />
    </div>

    <HistoricoCursoList :historico="historico" />

    <CancelarCursoModal
      :show="modalCancelar"
      :treinamento-id="curso.id"
      :titulo-curso="curso.titulo"
      @fechar="modalCancelar = false"
    />
  </div>
</template>
