<script setup>
/**
 * Turmas da versao do curso (Area do Gestor). Cada turma e um card com situacao,
 * periodos e vagas; a versao sem varias turmas mostra so a turma padrao, com
 * "Editar". Criar, editar/prorrogar, mover alunos e cancelar abrem janelas
 * proprias; o servidor decide o que e permitido (turma padrao nunca cancela,
 * turma com aluno aprovado so cancela depois de mover os alunos, turma nova so
 * com o curso publicado). Pausar e retomar pedem confirmacao e usam a mesma
 * permissao do cancelar; so pausa turma cujas aulas ainda nao comecaram.
 */
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import SecaoRecolhivel from '@/Components/Molecules/Treinamento/SecaoRecolhivel.vue';
import SituacaoTurmaBadge from '@/Components/Molecules/Treinamento/SituacaoTurmaBadge.vue';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import TurmaFormModal from '@/Components/Organisms/Treinamento/Gestao/TurmaFormModal.vue';
import CancelarTurmaModal from '@/Components/Organisms/Treinamento/Gestao/CancelarTurmaModal.vue';
import MoverInscricoesModal from '@/Components/Organisms/Treinamento/Gestao/MoverInscricoesModal.vue';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';
import { usePermissions } from '@/Composables/usePermissions';

const props = defineProps({
  cursoId: { type: [Number, String], required: true },
  turmas: { type: Array, default: () => [] },
  config: { type: Object, default: () => ({ admite_varias: false, pode_criar: false, motivo_nao_cria: null, padrao_id: null }) },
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

// O resultado (sucesso ou regra recusada) volta como aviso do servidor.
const { confirmacao, pedirConfirmacao, confirmar, cancelar } = useConfirmacao();

function enviar(rota, turma) {
  router.post(route(rota, [props.cursoId, turma.id]), {}, { preserveScroll: true });
}

function pausar(turma) {
  pedirConfirmacao({
    title: 'Pausar turma',
    message: `Pausar a ${turma.nome}?`,
    description: 'Enquanto pausada, a turma não recebe inscrições e a sala não abre para os alunos, nem na data de início. Quem já se inscreveu continua inscrito. Essa ação fica registrada no histórico.',
    variant: 'warning',
    confirmText: 'Pausar turma',
  }, () => enviar('treinamentos.gestor.turmas.pausar', turma));
}

function retomar(turma) {
  pedirConfirmacao({
    title: 'Retomar turma',
    message: `Retomar a ${turma.nome}?`,
    description: 'A turma volta a seguir as próprias datas: recebe inscrições no período e a sala abre no início das aulas.',
    variant: 'info',
    confirmText: 'Retomar turma',
  }, () => enviar('treinamentos.gestor.turmas.retomar', turma));
}
</script>

<template>
  <SecaoRecolhivel titulo="Turmas" :total="turmasAtivas.length" namespace="treinamento-gestor" secao-id="turmas">
    <div v-if="podeConfigurar && config.admite_varias" class="mb-3 flex flex-wrap items-center justify-end gap-2">
      <Text v-if="!config.pode_criar && config.motivo_nao_cria" size="xs" color="muted">{{ config.motivo_nao_cria }}</Text>
      <Button
        variant="primary"
        size="sm"
        :disabled="!config.pode_criar"
        :title="config.pode_criar ? undefined : config.motivo_nao_cria"
        @click="novaTurma"
      >
        Nova turma
      </Button>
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
          <Text v-if="turma.situacao === 'SEM_DATAS'" size="xs" class="text-amber-600 dark:text-amber-400">
            Informe as datas das aulas em Editar para abrir as inscrições.
          </Text>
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
          <Button v-if="podeCancelar && turma.pode_pausar" variant="warning" size="sm" @click="pausar(turma)">Pausar turma</Button>
          <Button v-if="podeCancelar && turma.pode_retomar" variant="success" size="sm" @click="retomar(turma)">Retomar turma</Button>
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
    <ConfirmDialog :is-open="confirmacao.aberto" v-bind="confirmacao.opcoes" @confirm="confirmar" @cancel="cancelar" />
  </SecaoRecolhivel>
</template>
