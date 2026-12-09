<script setup>
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import SectionCard from '@/Components/Atoms/Card/SectionCard.vue';
import CursoHero from '@/Components/Molecules/Treinamento/CursoHero.vue';
import CursoInfoTile from '@/Components/Molecules/Treinamento/CursoInfoTile.vue';
import CursoResumoTurma from '@/Components/Molecules/Treinamento/CursoResumoTurma.vue';
import {
  AcademicCapIcon,
  BookOpenIcon as CatalogoIcon,
  BuildingOffice2Icon,
  CalendarDaysIcon,
  ClockIcon,
  FolderIcon,
  FolderPlusIcon,
  MapPinIcon,
  UserIcon,
  UserGroupIcon,
  ChevronRightIcon,
} from '@heroicons/vue/24/outline';
import CursoSelos from '@/Components/Molecules/Treinamento/CursoSelos.vue';
import InscritosAba from '@/Components/Organisms/Treinamento/Curso/InscritosAba.vue';
import CertificadosAba from '@/Components/Organisms/Treinamento/Curso/CertificadosAba.vue';
import EscolhaDeTurma from '@/Components/Molecules/Treinamento/EscolhaDeTurma.vue';
import SituacaoTurmaBadge from '@/Components/Molecules/Treinamento/SituacaoTurmaBadge.vue';
import InscricaoSexoModal from '@/Components/Organisms/Treinamento/InscricaoSexoModal.vue';
import ListaDeVersoes from '@/Components/Organisms/Treinamento/Versoes/ListaDeVersoes.vue';
import TextInput from '@/Components/Atoms/Input/TextInput.vue';
import DocumentTextIcon from '@/Components/Icons/DocumentTextIcon.vue';
import BookOpenIcon from '@/Components/Icons/BookOpenIcon.vue';
import DocumentDuplicateIcon from '@/Components/Icons/DocumentDuplicateIcon.vue';
import UsersIcon from '@/Components/Icons/UsersIcon.vue';
import TreinamentoTabs from '@/Components/Treinamento/TreinamentoTabs.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { usePermissions } from '@/Composables/usePermissions';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';
import { useToast } from '@/Composables/useToast';
import { useTabs } from '@/Composables/core/useTabs';
import { router, Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import axios from 'axios';
import { useCursosAoVivo } from '@/Composables/treinamento/useCursosAoVivo';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  treinamento: {
    type: Object,
    required: true,
  },
  minhaInscricao: {
    type: Object,
    default: null,
  },
  professores: {
    type: Array,
    default: () => [],
  },
  // Aba Turmas (EAD com varias turmas): situacao, datas e vagas de cada turma da versao.
  turmas: {
    type: Array,
    default: () => [],
  },
  turmas_inscricao: {
    type: Array,
    default: () => [],
  },
  sexoPadrao: {
    type: String,
    default: null,
  },
  dataNascimentoPadrao: {
    type: String,
    default: null,
  },
  versoes: {
    type: Array,
    default: () => [],
  },
  pode_criar_versao: {
    type: Boolean,
    default: false,
  },
  // Atalhos de montagem no cartao lateral: { conteudo_url, cronograma_url, conteudo_vazio }; null esconde cada botao.
  planejamento: {
    type: Object,
    default: () => ({ conteudo_url: null, cronograma_url: null, conteudo_vazio: false }),
  },
  rascunho_id: {
    type: Number,
    default: null,
  },
  // Regra do servidor: publico, modo de acesso, lista VIP e professor do curso.
  pode_se_inscrever: {
    type: Boolean,
    default: false,
  },
  // Por que nao pode se inscrever (professor do curso, outro publico, fora da lista VIP); null quando pode.
  motivo_sem_inscricao: {
    type: String,
    default: null,
  },
  // Abas Inscritos e Certificados: chegam so quando a aba abre (recarga parcial).
  inscritos: {
    type: Object,
    default: null,
  },
  certificados: {
    type: Object,
    default: null,
  },
  // So para quem baixa certificados: { pode_emitir, nome_sugerido, emitidos[] }.
  certificados_instrutor: {
    type: Object,
    default: null,
  },
});

useCursosAoVivo(['treinamento', 'minhaInscricao', 'turmas', 'turmas_inscricao', 'pode_se_inscrever', 'motivo_sem_inscricao', 'professores', 'versoes', 'pode_criar_versao', 'rascunho_id', 'certificados_instrutor']);

const { can } = usePermissions();
const { show: toast } = useToast();
const tabs = useTabs('detalhes');
const { confirmacao, pedirConfirmacao, confirmar, cancelar } = useConfirmacao();

const tabConfig = computed(() => [
  { id: 'detalhes', label: 'Detalhes', icon: DocumentTextIcon },
  { id: 'modulos', label: 'Módulos', icon: BookOpenIcon, badge: props.treinamento.modulos?.length || null, hidden: !props.treinamento.modulos?.length },
  { id: 'turmas', label: 'Turmas', icon: CalendarDaysIcon, badge: props.turmas.filter((t) => !t.cancelada).length || null, hidden: !props.turmas.length },
  { id: 'inscricao', label: 'Minha inscrição', icon: UsersIcon },
  { id: 'inscritos', label: 'Inscritos', icon: UserGroupIcon, badge: props.treinamento.total_inscricoes || null, hidden: !can('treinamento.inscricoes.view') },
  { id: 'certificados', label: 'Certificados', icon: AcademicCapIcon, hidden: !can('treinamento.certificados.view') },
]);

// As listas (nome, e-mail e CPF de outras pessoas) so vem quando a aba abre.
const PROP_DA_ABA = { inscritos: 'inscritos', certificados: 'certificados' };
watch(() => tabs.activeTab.value, (aba) => {
  const prop = PROP_DA_ABA[aba];
  if (prop && !props[prop]) router.reload({ only: [prop], preserveScroll: true });
});

// EAD ainda nao publicado nao aceita inscricao.
const podeInscreverServidor = computed(() => props.pode_se_inscrever
  && props.treinamento.pode_receber_inscricao
  && (props.treinamento.modalidade !== 'EAD' || props.treinamento.esta_publicado));

const formatDate = (dateValue) => {
  if (!dateValue) return null;
  const str = String(dateValue).trim();
  if (str.includes('/')) return str;
  const d = new Date(dateValue);
  if (isNaN(d.getTime())) return str;
  return d.toLocaleDateString('pt-BR', { timeZone: 'UTC' });
};

// Sem toast de sucesso: o resultado (sucesso ou recusa) vem no aviso do servidor.
// Uma acao por vez: o segundo clique espera a resposta da primeira.
const acaoEmCurso = ref(null);
const acaoOcupada = (url) => acaoEmCurso.value === url;

function postAction(url, data = {}) {
  if (acaoEmCurso.value !== null) return;

  acaoEmCurso.value = url;
  router.post(route(url, props.treinamento.id), data, {
    preserveScroll: true,
    onError: (errors) => toast(Object.values(errors)[0] || 'Não foi possível concluir a ação.', 'error'),
    onFinish: () => { acaoEmCurso.value = null; },
  });
}

// O servidor so libera presenca de treinamento em andamento: o botao explica em vez de recusar depois.
const podeLiberarPresenca = computed(() => props.treinamento.status === 'EM_ANDAMENTO');

const modalInscricao = ref(false);
const inscreverSe = (perfil) => {
  postAction('treinamentos.inscrever', perfil);
  modalInscricao.value = false;
};

const confirmarPresenca = () => {
  router.post(route('treinamentos.inscricoes.autoconfirmar', props.minhaInscricao.id), {}, {
    preserveScroll: true,
    onError: (errors) => toast(Object.values(errors)[0] || 'Não foi possível confirmar a presença.', 'error'),
  });
};
const criarVersao = () => postAction('treinamentos.versoes.store');
const publicar = () => postAction('treinamentos.publicar');
const liberarPresenca = () => postAction('treinamentos.liberar-presenca');
const bloquearPresenca = () => postAction('treinamentos.bloquear-presenca');
const transicionar = (status) => postAction('treinamentos.status', { status });

const confirmarFinalizar = () => pedirConfirmacao({
  title: 'Concluir treinamento',
  message: `Concluir "${props.treinamento.titulo}"?`,
  description: 'O treinamento passa a Concluído: deixa de receber inscrições e presenças, e os certificados de instrutor podem ser emitidos.',
  variant: 'warning',
  confirmText: 'Concluir',
  cancelText: 'Voltar',
}, () => transicionar('CONCLUIDO'));

const confirmarCancelar = () => pedirConfirmacao({
  title: 'Cancelar treinamento',
  message: `Cancelar "${props.treinamento.titulo}"?`,
  description: 'O cancelamento fica registrado no histórico e não pode ser desfeito por esta tela.',
  variant: 'danger',
  confirmText: 'Cancelar treinamento',
  cancelText: 'Voltar',
}, () => transicionar('CANCELADO'));

// O EAD publica pelo conteúdo do curso (item, prova e notas da versão são conferidos lá).
const ehEad = computed(() => props.treinamento.modalidade === 'EAD');
// A rota do professor exige acesso de professor ou cursos.edit: sem isso o botao levaria a 403.
const podeAbrirConteudo = computed(() => can('treinamento.professor.acessar') || can('treinamento.cursos.edit'));
const mostrarPublicarGrade = computed(() => can('treinamento.cursos.configurar')
  && !props.treinamento.esta_publicado
  && (!ehEad.value || podeAbrirConteudo.value));
// ?publicar=1: o Conteudo dispara a publicacao (modal de "O que mudou" na versao > 1; pendencias na propria tela).
const publicarGradeEad = () => router.visit(route('treinamentos.professor.conteudo', props.treinamento.id), { data: { publicar: 1 } });
// Link e selo do Portal do Cidadão só fazem sentido em curso de cidadãos (o de servidores não tem página pública).
const publicoCidadao = computed(() => props.treinamento.publico_alvo === 'CIDADAOS');

// Fluxo do EAD (issue #88): criar o conteudo, publicar e so entao iniciar. O servidor recusa
// iniciar antes de publicar; aqui o botao ja explica em vez de recusar depois.
const iniciarAntesDePublicar = computed(() => ehEad.value && !props.treinamento.esta_publicado);

const podeTransicionarPara = (status) => (props.treinamento.status_transicoes || []).includes(status);
// Mesma regra da rota (transicao.status.curso): cancelar pede cursos.cancelar; as demais, cursos.edit.
const podeMudarStatusPara = (status) => podeTransicionarPara(status)
  && can(status === 'CANCELADO' ? 'treinamento.cursos.cancelar' : 'treinamento.cursos.edit');

// Certificados de instrutor: professor designado (EAD) ou nome do instrutor (presencial).
const nomeInstrutor = ref(props.certificados_instrutor?.nome_sugerido ?? '');
const professoresSemCertificado = computed(() => {
  const comCertificado = new Set((props.certificados_instrutor?.emitidos ?? []).map((c) => c.user_id).filter(Boolean));
  return props.professores.filter((p) => !comCertificado.has(p.id));
});

function emitirCertificadoInstrutor(dados) {
  router.post(route('treinamentos.certificados-instrutor.store', props.treinamento.id), dados, {
    preserveScroll: true,
    onError: (errors) => toast(Object.values(errors)[0] || 'Não foi possível emitir o certificado.', 'error'),
  });
}

// A impressao e uma pagina Blade, fora do Inertia: abre em aba propria.
function abrirCertificado(url) {
  window.open(url, '_blank', 'noopener');
}

const corInscricao = (status) => ({ APROVADA: 'green', REPROVADA: 'red' }[status] ?? 'yellow');

// Professores (somente cursos EAD)
const buscaProfessor = ref('');
const candidatos = ref([]);
let timerBusca = null;

const candidatosDisponiveis = computed(() => {
  const ja = new Set(props.professores.map((p) => p.id));
  return candidatos.value.filter((c) => !ja.has(c.id));
});

watch(buscaProfessor, (valor) => {
  clearTimeout(timerBusca);
  const termo = valor.trim();
  if (!termo) {
    candidatos.value = [];
    return;
  }
  timerBusca = setTimeout(async () => {
    const { data } = await axios.get(route('treinamentos.professores.candidatos'), { params: { busca: termo } });
    candidatos.value = data;
  }, 300);
});

function adicionarProfessor(userId) {
  router.post(route('treinamentos.professores.store', props.treinamento.id), { user_id: userId }, {
    preserveScroll: true,
    onSuccess: () => { buscaProfessor.value = ''; },
    onError: (errors) => toast(Object.values(errors)[0] || 'Nao foi possivel designar o professor.', 'error'),
  });
}

function removerProfessor(professor) {
  pedirConfirmacao({
    title: 'Remover professor',
    message: `Remover ${professor.name} dos professores deste curso?`,
    description: 'Ele perde o acesso à área do professor deste curso.',
    variant: 'danger',
    confirmText: 'Remover',
    cancelText: 'Voltar',
  }, () => removerProfessorConfirmado(professor.id));
}

function removerProfessorConfirmado(userId) {
  router.delete(route('treinamentos.professores.destroy', [props.treinamento.id, userId]), {
    preserveScroll: true,
  });
}

onBeforeUnmount(() => clearTimeout(timerBusca));

function copiarLinkPublico() {
  const url = `${window.location.origin}/portal-treinamento/eventos/${props.treinamento.link_publico_slug}`;
  navigator.clipboard?.writeText(url);
  toast('Link publico copiado!', 'success');
}
</script>

<template>

    <div class="treinamento-show-container">
      <CursoHero :treinamento="treinamento" :pode-trocar-capa="can('treinamento.cursos.configurar')">
        <template v-if="treinamento.modalidade === 'EAD' && can('treinamento.cursos.configurar')" #selos>
          <CursoSelos :publicado="treinamento.esta_publicado" :situacao="treinamento.situacao" :situacao-label="treinamento.situacao_label" />
        </template>
        <template #tabs>
          <TreinamentoTabs :active-tab="tabs.activeTab.value" :tabs="tabConfig" @tab-change="tabs.setActiveTab" />
        </template>
      </CursoHero>

      <!-- Nova versao (RN07): destaque no topo, antes das demais acoes. -->
      <div v-if="pode_criar_versao || (rascunho_id && can('treinamento.cursos.edit'))" class="mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 dark:border-blue-900 dark:bg-blue-950/40">
        <DocumentDuplicateIcon class="h-6 w-6 shrink-0 text-blue-600 dark:text-blue-400" aria-hidden="true" />
        <div class="min-w-0 flex-1">
          <Text size="sm" class="font-semibold">Nova versão do curso</Text>
          <Text size="xs" color="muted">
            {{ pode_criar_versao ? 'Crie uma nova versão para atualizar o conteúdo sem alterar a versão em andamento.' : 'Há um rascunho de nova versão em edição.' }}
          </Text>
        </div>
        <Button v-if="pode_criar_versao" variant="primary" size="sm" @click="criarVersao">
          <DocumentDuplicateIcon class="mr-1.5 h-4 w-4" aria-hidden="true" />
          Nova versão
        </Button>
        <Link v-else :href="route('treinamentos.professor.conteudo', rascunho_id)">
          <Button variant="primary" size="sm">
            <DocumentDuplicateIcon class="mr-1.5 h-4 w-4" aria-hidden="true" />
            Continuar rascunho da nova versão
          </Button>
        </Link>
      </div>

      <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
        <!-- Coluna principal: conteudo da aba ativa -->
        <div class="min-w-0 space-y-6">
          <!-- Aba: Detalhes -->
          <template v-if="tabs.activeTab.value === 'detalhes'">
            <SectionCard v-if="treinamento.descricao">
              <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Sobre o curso</p>
              <Heading :level="3" class="mt-1 text-lg font-semibold">Descrição</Heading>
              <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-slate-700 dark:text-slate-300">{{ treinamento.descricao }}</p>
            </SectionCard>

            <SectionCard>
              <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Informações essenciais</p>
              <Heading :level="3" class="mt-1 text-lg font-semibold">Detalhes da capacitação</Heading>
              <div :class="treinamento.curso_nome ? 'xl:[&>*:last-child:nth-child(even)]:col-span-2' : 'xl:[&>*:last-child:nth-child(odd)]:col-span-2'" class="mt-4 grid grid-cols-1 gap-px overflow-hidden rounded-lg border border-slate-200 bg-slate-200 dark:border-slate-700/50 dark:bg-slate-700/50 xl:grid-cols-2 [&>*]:bg-white dark:[&>*]:bg-slate-900">
                <CursoInfoTile v-if="treinamento.curso_nome" :icon="CatalogoIcon" rotulo="Curso do catálogo" :valor="treinamento.curso_nome" class="xl:col-span-2" />
                <CursoInfoTile v-if="treinamento.instrutor" :icon="UserIcon" rotulo="Instrutor" :valor="treinamento.instrutor" />
                <CursoInfoTile v-if="treinamento.local" :icon="MapPinIcon" rotulo="Local" :valor="treinamento.local" />
                <CursoInfoTile v-if="treinamento.municipio_nome" :icon="BuildingOffice2Icon" rotulo="Município de realização" :valor="treinamento.municipio_nome" />
                <CursoInfoTile v-if="treinamento.data_inicio" :icon="CalendarDaysIcon" rotulo="Data de início" :valor="formatDate(treinamento.data_inicio)" />
                <CursoInfoTile v-if="treinamento.data_fim" :icon="CalendarDaysIcon" rotulo="Data de término" :valor="formatDate(treinamento.data_fim)" />
                <CursoInfoTile v-if="treinamento.hora_inicio" :icon="ClockIcon" rotulo="Horário de início" :valor="treinamento.hora_inicio" />
                <CursoInfoTile :icon="UsersIcon" rotulo="Público-alvo" :valor="treinamento.publico_alvo_label" />
              </div>
            </SectionCard>

            <SectionCard v-if="treinamento.esta_publicado">
              <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                  <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Divulgação</p>
                  <Heading :level="3" class="mt-1 text-lg font-semibold">
                    {{ publicoCidadao ? 'Publicado no Portal do Cidadão' : 'Publicado' }}
                  </Heading>
                </div>
                <Button v-if="publicoCidadao" variant="secondary" size="sm" @click="copiarLinkPublico">Copiar link público</Button>
              </div>
              <img
                :src="route('treinamentos.divulgacao', treinamento.id)"
                :alt="`Imagem de divulgação: ${treinamento.titulo}`"
                class="w-full max-w-xl rounded-lg border border-slate-200 dark:border-slate-700"
              />
            </SectionCard>

            <ListaDeVersoes v-if="versoes.length > 1" :versoes="versoes" />
          </template>

          <!-- Aba: Módulos -->
          <SectionCard v-else-if="tabs.activeTab.value === 'modulos'">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Estrutura</p>
            <Heading :level="3" class="mt-1 text-lg font-semibold">Módulos do curso</Heading>
            <ol class="mt-4 space-y-2">
              <li
                v-for="(modulo, indice) in treinamento.modulos"
                :key="modulo.id"
                class="flex items-center gap-3 rounded-lg border border-slate-200 px-4 py-3 dark:border-slate-700/50"
              >
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-sm font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                  {{ modulo.ordem || indice + 1 }}
                </span>
                <div class="min-w-0 flex-1">
                  <Text size="sm" class="font-medium">{{ modulo.titulo }}</Text>
                  <Text size="xs" color="muted">{{ modulo.carga_horaria }}h</Text>
                </div>
                <Text size="xs" color="muted" class="shrink-0">{{ formatDate(modulo.data_prevista) || '—' }}</Text>
              </li>
            </ol>
          </SectionCard>

          <!-- Aba: Turmas (issue #88): o aluno ve as turmas antes de se inscrever; o gestor vai para a Gestao. -->
          <SectionCard v-else-if="tabs.activeTab.value === 'turmas'">
            <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
              <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Oferta</p>
                <Heading :level="3" class="mt-1 text-lg font-semibold">Turmas do curso</Heading>
                <Text size="xs" color="muted">O conteúdo é o mesmo em todas; as datas são de cada turma.</Text>
              </div>
              <Button v-if="planejamento.turmas_url" variant="outline" size="sm" :href="planejamento.turmas_url" :icon="CalendarDaysIcon">
                Gerenciar turmas
              </Button>
            </div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <div
                v-for="turma in turmas"
                :key="turma.id"
                class="rounded-lg border px-4 py-3"
                :class="[
                  minhaInscricao?.turma?.id === turma.id ? 'border-emerald-400 dark:border-emerald-500/60' : 'border-slate-200 dark:border-slate-700/50',
                  turma.cancelada ? 'opacity-70' : '',
                ]"
              >
                <div class="flex min-w-0 flex-wrap items-start justify-between gap-2">
                  <Text size="sm" class="min-w-0 break-words font-semibold">{{ turma.nome }}</Text>
                  <SituacaoTurmaBadge :situacao="turma.situacao" :label="turma.situacao_label" :variant="turma.situacao_variant" />
                </div>
                <div class="mt-2 space-y-0.5">
                  <Text v-if="turma.rotulo_inscricoes" size="xs" color="muted">{{ turma.rotulo_inscricoes }}</Text>
                  <Text size="xs" color="muted">{{ turma.rotulo_aulas }}</Text>
                  <Text size="xs" color="muted">{{ turma.rotulo_vagas }}</Text>
                  <Text v-if="minhaInscricao?.turma?.id === turma.id" size="xs" class="font-medium text-emerald-600 dark:text-emerald-400">Sua turma</Text>
                </div>
              </div>
            </div>
          </SectionCard>

          <!-- Aba: Inscrição -->
          <SectionCard v-else-if="tabs.activeTab.value === 'inscricao'">
            <p class="text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Participação</p>
            <Heading :level="3" class="mb-4 mt-1 text-lg font-semibold">Inscrições</Heading>
            <EscolhaDeTurma v-if="!minhaInscricao && turmas_inscricao.length" class="mb-4" :turmas="turmas_inscricao" somente-leitura />
            <div v-if="minhaInscricao" class="flex flex-wrap items-center gap-3">
              <Text size="sm">Sua inscrição:</Text>
              <Badge :cor="corInscricao(minhaInscricao.status)">
                {{ minhaInscricao.status_label }}
              </Badge>
              <Button
                v-if="treinamento.usa_controle_presenca && minhaInscricao.status === 'APROVADA' && (treinamento.modalidade === 'ONLINE' || treinamento.presenca_autoconfirmavel) && treinamento.presenca_liberada"
                variant="success"
                size="sm"
                @click="confirmarPresenca"
              >
                Confirmar minha presença
              </Button>
              <Link
                v-if="treinamento.modalidade === 'EAD' && minhaInscricao.status === 'APROVADA'"
                :href="route('treinamentos.aluno.sala', treinamento.id)"
                class="text-sm font-medium text-blue-600 hover:underline dark:text-blue-400"
              >
                Abrir sala
              </Link>
              <a
                v-if="minhaInscricao.certificado_disponivel"
                :href="route('treinamentos.certificados.imprimir', minhaInscricao.certificado_id)"
                target="_blank"
                class="text-sm font-medium text-blue-600 hover:underline dark:text-blue-400"
              >
                Ver / imprimir certificado
              </a>
              <Text v-if="minhaInscricao.turma?.varias" size="sm" color="muted" class="w-full">
                Sua turma: {{ minhaInscricao.turma.nome }} · {{ minhaInscricao.turma.rotulo_aulas }}
              </Text>
            </div>
            <Button v-else-if="podeInscreverServidor" variant="primary" @click="modalInscricao = true">
              Inscrever-se
            </Button>
            <Text v-else-if="motivo_sem_inscricao" size="sm" color="muted">{{ motivo_sem_inscricao }}</Text>
            <Text v-else size="sm" color="muted">Este treinamento não está recebendo inscrições no momento.</Text>
          </SectionCard>

          <!-- Aba: Inscritos (lista com dados das pessoas, so com permissao) -->
          <InscritosAba v-else-if="tabs.activeTab.value === 'inscritos'" :treinamento="treinamento" :inscritos="inscritos" />

          <!-- Aba: Certificados -->
          <CertificadosAba v-else-if="tabs.activeTab.value === 'certificados'" :certificados="certificados" />

          <!-- Professores (EAD) -->
          <SectionCard v-if="treinamento.modalidade === 'EAD'">
            <div class="space-y-3">
              <Heading :level="3" class="text-lg font-semibold">Professores</Heading>
              <Text size="xs" color="muted">
                O campo Instrutor é apenas o nome exibido no curso. Designar um professor aqui é o que dá a ele acesso à área do professor.
              </Text>
              <Text v-if="!professores.length" size="sm" color="muted">Nenhum professor designado.</Text>
              <ul v-else class="space-y-2">
                <li
                  v-for="professor in professores"
                  :key="professor.id"
                  class="flex items-center justify-between rounded-lg border border-slate-200 px-4 py-2 dark:border-slate-700/50"
                >
                  <Text size="sm" class="font-medium">{{ professor.name }}</Text>
                  <Button v-if="can('treinamento.cursos.configurar')" variant="danger" size="sm" @click="removerProfessor(professor)">
                    Remover
                  </Button>
                </li>
              </ul>

              <div v-if="can('treinamento.cursos.configurar')" class="space-y-2">
                <TextInput v-model="buscaProfessor" placeholder="Buscar professor por nome ou e-mail" />
                <ul v-if="candidatosDisponiveis.length" class="space-y-2">
                  <li
                    v-for="candidato in candidatosDisponiveis"
                    :key="candidato.id"
                    class="flex items-center justify-between rounded-lg border border-slate-200 px-4 py-2 dark:border-slate-700/50"
                  >
                    <div>
                      <Text size="sm" class="font-medium">{{ candidato.name }}</Text>
                      <Text size="xs" color="muted">{{ candidato.email }}</Text>
                    </div>
                    <Button variant="primary" size="sm" @click="adicionarProfessor(candidato.id)">Adicionar</Button>
                  </li>
                </ul>
              </div>
            </div>
          </SectionCard>

          <!-- Certificados de instrutor -->
          <SectionCard v-if="certificados_instrutor">
            <div class="space-y-3">
              <Heading :level="3" class="text-lg font-semibold">Certificados de instrutor</Heading>
              <Text v-if="!certificados_instrutor.pode_emitir" size="xs" color="muted">
                O certificado de instrutor sai quando o curso termina (concluído ou com a data de término já passada).
              </Text>

              <ul v-if="certificados_instrutor.emitidos.length" class="space-y-2">
                <li
                  v-for="certificado in certificados_instrutor.emitidos"
                  :key="certificado.id"
                  class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-4 py-2 dark:border-slate-700/50"
                >
                  <div class="min-w-0">
                    <Text size="sm" class="font-medium">{{ certificado.nome }}</Text>
                    <Text size="xs" color="muted">{{ certificado.codigo }} · emitido em {{ certificado.emitido_em }}</Text>
                  </div>
                  <Button variant="secondary" size="sm" @click="abrirCertificado(certificado.imprimir_url)">Imprimir</Button>
                </li>
              </ul>

              <template v-if="certificados_instrutor.pode_emitir">
                <ul v-if="professoresSemCertificado.length" class="space-y-2">
                  <li
                    v-for="professor in professoresSemCertificado"
                    :key="professor.id"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 px-4 py-2 dark:border-slate-700/50"
                  >
                    <Text size="sm" class="font-medium">{{ professor.name }}</Text>
                    <Button variant="primary" size="sm" @click="emitirCertificadoInstrutor({ user_id: professor.id })">Emitir certificado</Button>
                  </li>
                </ul>

                <div class="space-y-1">
                  <Text size="xs" color="muted">Instrutor sem cadastro no sistema (presencial): emita pelo nome, como deve sair no certificado.</Text>
                  <div class="flex flex-col gap-2 sm:flex-row">
                    <TextInput v-model="nomeInstrutor" class="min-w-0 flex-1" placeholder="Nome do instrutor" />
                    <Button variant="primary" size="sm" :disabled="!nomeInstrutor.trim()" @click="emitirCertificadoInstrutor({ nome: nomeInstrutor })">
                      Emitir por nome
                    </Button>
                  </div>
                </div>
              </template>
            </div>
          </SectionCard>
        </div>

        <!-- Lateral: resumo da turma. No celular sobe para cima na aba Detalhes, com as acoes a mao. -->
        <aside class="min-w-0" :class="tabs.activeTab.value === 'detalhes' ? 'order-first lg:order-none' : ''">
          <div class="lg:sticky lg:top-4">
            <CursoResumoTurma :treinamento="treinamento">
              <template #acao>
                <div class="space-y-3">
                  <!-- Proximo passo do EAD sem nenhum item: montar o conteudo, em destaque no topo. -->
                  <Button
                    v-if="planejamento.conteudo_url && planejamento.conteudo_vazio"
                    variant="primary"
                    size="lg"
                    full-width
                    :href="planejamento.conteudo_url"
                    :icon="FolderPlusIcon"
                  >
                    Criar conteúdo
                  </Button>
                  <template v-if="podeMudarStatusPara('EM_ANDAMENTO')">
                    <Button
                      variant="success"
                      full-width
                      class="min-h-[44px] lg:min-h-0"
                      :disabled="iniciarAntesDePublicar"
                      :title="iniciarAntesDePublicar ? 'Publique o curso para iniciar o treinamento.' : undefined"
                      aria-describedby="dica-iniciar-treinamento"
                      :loading="acaoOcupada('treinamentos.status')"
                      @click="transicionar('EM_ANDAMENTO')"
                    >
                      Iniciar Treinamento
                    </Button>
                    <Text v-if="iniciarAntesDePublicar" id="dica-iniciar-treinamento" size="xs" color="muted">
                      Publique o curso para iniciar o treinamento: no EAD, o curso só começa com o conteúdo publicado.
                    </Text>
                  </template>
                  <!-- Concluir libera os certificados de instrutor (curso concluido). -->
                  <Button
                    v-if="podeMudarStatusPara('CONCLUIDO')"
                    variant="success"
                    full-width
                    class="min-h-[44px] lg:min-h-0"
                    :loading="acaoOcupada('treinamentos.status')"
                    @click="confirmarFinalizar"
                  >
                    Concluir treinamento
                  </Button>
                  <Button
                    v-if="can('treinamento.inscricoes.view')"
                    variant="primary"
                    full-width
                    class="min-h-[44px] lg:min-h-0"
                    :href="route('treinamentos.inscricoes.index', treinamento.id)"
                    :icon="ChevronRightIcon"
                    icon-position="right"
                  >
                    Gerenciar inscrições
                  </Button>
                  <div v-else-if="minhaInscricao" class="flex flex-wrap items-center gap-2">
                    <Text size="sm">Sua inscrição:</Text>
                    <Badge :cor="corInscricao(minhaInscricao.status)">{{ minhaInscricao.status_label }}</Badge>
                  </div>
                  <Button v-else-if="podeInscreverServidor" variant="primary" full-width @click="modalInscricao = true">
                    Inscrever-se
                  </Button>
                  <Text v-else size="sm" color="muted">
                    {{ motivo_sem_inscricao ?? 'Este treinamento não está recebendo inscrições no momento.' }}
                  </Text>

                  <!-- Montagem do curso direto dos detalhes: pastas e itens (EAD) e as datas por turma na Gestao. -->
                  <Button
                    v-if="planejamento.conteudo_url && !planejamento.conteudo_vazio"
                    variant="outline"
                    full-width
                    class="min-h-[44px] lg:min-h-0"
                    :href="planejamento.conteudo_url"
                    :icon="FolderIcon"
                  >
                    Estrutura do conteúdo
                  </Button>
                  <Button
                    v-if="planejamento.cronograma_url"
                    variant="outline"
                    full-width
                    class="min-h-[44px] lg:min-h-0"
                    :href="planejamento.cronograma_url"
                    :icon="CalendarDaysIcon"
                  >
                    Cronograma das turmas
                  </Button>

                  <!-- Publicar grade: EAD abre o Conteudo ja pedindo a publicacao (pendencias e "O que mudou" la); os demais publicam direto -->
                  <template v-if="mostrarPublicarGrade">
                    <Button
                      v-if="ehEad"
                      variant="outline"
                      full-width
                      class="min-h-[44px] lg:min-h-0"
                      @click="publicarGradeEad"
                    >
                      Publicar grade
                    </Button>
                    <Button
                      v-else
                      variant="outline"
                      full-width
                      class="min-h-[44px] lg:min-h-0"
                      :loading="acaoOcupada('treinamentos.publicar')"
                      @click="publicar"
                    >
                      Publicar no Portal
                    </Button>
                  </template>

                  <!-- Check-in (presencial e evento): so com o treinamento em andamento -->
                  <template v-if="treinamento.usa_controle_presenca && can('treinamento.presencas.registrar')">
                    <Button
                      v-if="treinamento.presenca_liberada"
                      variant="secondary"
                      full-width
                      class="min-h-[44px] lg:min-h-0"
                      :loading="acaoOcupada('treinamentos.bloquear-presenca')"
                      @click="bloquearPresenca"
                    >
                      Bloquear presença
                    </Button>
                    <template v-else>
                      <Button
                        variant="secondary"
                        full-width
                        class="min-h-[44px] lg:min-h-0"
                        :disabled="!podeLiberarPresenca"
                        :loading="acaoOcupada('treinamentos.liberar-presenca')"
                        @click="liberarPresenca"
                      >
                        Liberar presença (check-in)
                      </Button>
                      <Text v-if="!podeLiberarPresenca" size="xs" color="muted">
                        Disponível depois de iniciar o treinamento.
                      </Text>
                    </template>
                  </template>
                </div>
              </template>
            </CursoResumoTurma>
          </div>
        </aside>
      </div>

      <ConfirmDialog
        :is-open="confirmacao.aberto"
        v-bind="confirmacao.opcoes"
        @confirm="confirmar"
        @cancel="cancelar"
      />

      <InscricaoSexoModal
        :show="modalInscricao"
        :titulo="treinamento.titulo"
        :padrao="sexoPadrao"
        :data-nascimento-padrao="dataNascimentoPadrao"
        :turmas="turmas_inscricao"
        @fechar="modalInscricao = false"
        @confirmar="inscreverSe"
      />
    </div>

</template>

<style scoped>
.treinamento-show-container {
  @apply w-full pb-8 bg-slate-50 dark:bg-slate-950;
}
</style>
