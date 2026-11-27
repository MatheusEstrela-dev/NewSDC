<script setup>
/**
 * Turmas da versao do curso (Area do Gestor). Cada turma e um card com situacao,
 * periodos e vagas; a versao sem varias turmas mostra so a turma padrao, com
 * "Editar". Criar, editar/prorrogar, mover alunos e cancelar abrem janelas
 * proprias; o servidor decide o que e permitido (turma padrao nunca cancela,
 * turma com aluno aprovado so cancela depois de mover os alunos).
 */
import { computed, ref } from 'vue';
import SecaoRecolhivel from '@/Components/Molecules/Treinamento/SecaoRecolhivel.vue';
import SituacaoTurmaBadge from '@/Components/Molecules/Treinamento/SituacaoTurmaBadge.vue';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import TurmaFormModal from '@/Components/Organisms/Treinamento/Gestao/TurmaFormModal.vue';
import CancelarTurmaModal from '@/Components/Organisms/Treinamento/Gestao/CancelarTurmaModal.vue';
import MoverInscricoesModal from '@/Components/Organisms/Treinamento/Gestao/MoverInscricoesModal.vue';
import { usePermissions } from '@/Composables/usePermissions';

const props = defineProps({
  cursoId: { type: [Number, String], required: true },
  turmas: { type: Array, default: () => [] },
  config: { type: Object, default: () => ({ admite_varias: false, pode_criar: false, padrao_id: null }) },
  podeConfigurar: { type: Boolean, default: false },
  podeCancelar: { type: Boolean, default: false },
  podeMover: { type: Boolean, default: false },
});

const { can } = usePermissions();
const podeVerInscritos = computed(() => can('treinamento.inscricoes.view'));

const turmasAtivas = computed(() => props.turmas.filter((turma) => !turma.cancelada));

function haOutraTurmaAtiva(turma) {
  return turmasAtivas.value.some((outra) => outra.id !== turma.id);
}

function linkDosInscritos(turma) {
  // `origem`: a Gestao em que o painel esta, para o Voltar das inscricoes devolver a ela.
  return route('treinamentos.inscricoes.index', { treinamento: props.cursoId, turma_id: turma.id, origem: route().current() });
}

function textoDeVagas(turma) {
  return turma.vagas === null || turma.vagas === undefined
    ? `${turma.ocupadas} · ${turma.rotulo_vagas}`
    : `${turma.ocupadas}/${turma.vagas} vagas ocupadas`;
}

const modalForm = ref(false);
const turmaEmEdicao = ref(null);
const turmaEmCancelamento = ref(null);
const turmaEmMovimento = ref(null);

function novaTurma() {
  turmaEmEdicao.value = null;
  modalForm.value = true;
}

function editar(turma) {
  turmaEmEdicao.value = turma;
  modalForm.value = true;
}
</script>

<template>
  <SecaoRecolhivel titulo="Turmas" :total="turmasAtivas.length" namespace="treinamento-gestor" secao-id="turmas">
    <div v-if="podeConfigurar && config.pode_criar" class="mb-3 flex flex-wrap items-center justify-end gap-2">
      <Button variant="primary" size="sm" @click="novaTurma">Nova turma</Button>
    </div>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
      <CardBase v-for="turma in turmas" :key="turma.id" padding="md" :class="{ 'opacity-70': turma.cancelada }">
        <div class="flex min-w-0 flex-wrap items-start justify-between gap-2">
          <Text size="sm" class="min-w-0 break-words font-semibold">{{ turma.nome }}</Text>
          <SituacaoTurmaBadge :situacao="turma.situacao" :label="turma.situacao_label" :variant="turma.situacao_variant" />
        </div>

        <div class="mt-2 space-y-0.5">
          <Text v-if="turma.rotulo_inscricoes" size="xs" color="muted">{{ turma.rotulo_inscricoes }}</Text>
          <Text size="xs" color="muted">{{ turma.rotulo_aulas }}</Text>
          <Text size="xs" color="muted">{{ textoDeVagas(turma) }}</Text>
          <Text v-if="turma.cancelada && turma.cancelamento_motivo" size="xs" color="muted">
            Motivo: {{ turma.cancelamento_motivo }}
          </Text>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2">
          <Button v-if="podeVerInscritos" variant="outline" size="sm" :href="linkDosInscritos(turma)">Ver inscritos</Button>
          <Button v-if="podeConfigurar && !turma.cancelada" variant="secondary" size="sm" @click="editar(turma)">Editar</Button>
          <Button
            v-if="podeMover && !turma.cancelada && turma.ocupadas > 0 && haOutraTurmaAtiva(turma)"
            variant="outline"
            size="sm"
            @click="turmaEmMovimento = turma"
          >
            Mover alunos
          </Button>
          <Button
            v-if="podeCancelar && !turma.padrao && !turma.cancelada"
            variant="danger"
            size="sm"
            :disabled="!turma.pode_cancelar"
            :title="turma.pode_cancelar ? undefined : 'Mova os inscritos antes'"
            @click="turmaEmCancelamento = turma"
          >
            Cancelar turma
          </Button>
        </div>
        <Text v-if="podeCancelar && !turma.padrao && !turma.cancelada && !turma.pode_cancelar" size="xs" color="muted" class="mt-1">
          Mova os inscritos para outra turma antes de cancelar.
        </Text>
      </CardBase>
    </div>

    <TurmaFormModal :show="modalForm" :curso-id="cursoId" :turma="turmaEmEdicao" @fechar="modalForm = false" />
    <CancelarTurmaModal :show="turmaEmCancelamento !== null" :curso-id="cursoId" :turma="turmaEmCancelamento" @fechar="turmaEmCancelamento = null" />
    <MoverInscricoesModal
      :show="turmaEmMovimento !== null"
      :curso-id="cursoId"
      :origem="turmaEmMovimento"
      :destinos="turmasAtivas"
      @fechar="turmaEmMovimento = null"
    />
  </SecaoRecolhivel>
</template>
