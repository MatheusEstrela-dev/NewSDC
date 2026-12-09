<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import draggable from '@/lib/vuedraggable-src/vuedraggable.js';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Modal from '@/Components/Modal.vue';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import TextInput from '@/Components/Atoms/Input/TextInput.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import PublicarVersaoModal from '@/Components/Organisms/Treinamento/Versoes/PublicarVersaoModal.vue';
import FaixaDeVersaoTravada from '@/Components/Organisms/Treinamento/Versoes/FaixaDeVersaoTravada.vue';
import PendenciasPublicacao from '@/Components/Molecules/Treinamento/PendenciasPublicacao.vue';
import MenuCurso from '@/Components/Organisms/Treinamento/Professor/MenuCurso.vue';
import UploaderVideo from '@/Components/Organisms/Treinamento/Conteudo/UploaderVideo.vue';
import SeletorVideo from '@/Components/Organisms/Treinamento/Conteudo/SeletorVideo.vue';
import ItemConteudoModal from '@/Components/Organisms/Treinamento/Conteudo/ItemConteudoModal.vue';
import ModalHeader from '@/Components/Molecules/Modal/ModalHeader.vue';
import { CalendarDaysIcon, ClockIcon, ExclamationTriangleIcon, FolderIcon, FolderPlusIcon } from '@heroicons/vue/24/outline';
import { moduleIcon } from '@/Support/moduleIcons';
import { useToast } from '@/Composables/useToast';
import { formatarDuracao } from '@/Composables/treinamento/formatarDuracao';
import { formatarMinutos } from '@/Composables/treinamento/formatarMinutos';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';
import { TEMPO_POR_PAGINA_PDF_ROTULO } from '@/Support/leituraDePdf';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  curso: { type: Object, required: true },
  pastas: { type: Array, default: () => [] },
  // Turmas ativas da versao e a padrao: a data lancada no item vai para o cronograma de uma delas.
  turmas: { type: Array, default: () => [] },
  pendentes: { type: Number, default: 0 },
  lista_vip: { type: Object, default: null },
  // Versao EAD publicada ou substituida (TravaDoConteudo): so leitura, menos as datas.
  trava: { type: Object, default: () => ({ travada: false }) },
  // Rascunho de nova versao sem nenhuma mudanca em relacao a anterior.
  sem_mudanca: { type: Boolean, default: false },
});

const travada = computed(() => Boolean(props.trava?.travada));

const { show: toast } = useToast();

// Copia local (JSON: as props chegam como proxy reativo, que o structuredClone nao aceita): o vuedraggable reordena esta lista; o servidor e a fonte de verdade.
const copiar = (valor) => JSON.parse(JSON.stringify(valor));
const lista = ref(copiar(props.pastas));
watch(() => props.pastas, (novas) => { lista.value = copiar(novas); });

const totalItens = computed(() => lista.value.reduce((soma, p) => soma + p.itens.length, 0));

// Carga horaria (regra 12): o tempo de cada item soma na pasta e no curso.
const minutosDaPasta = (pasta) => pasta.itens.reduce((soma, item) => soma + (Number(item.carga_horaria_minutos) || 0), 0);
const semTempo = (pasta) => pasta.itens.filter((item) => !item.carga_horaria_minutos).length;
const totalMinutos = computed(() => lista.value.reduce((soma, p) => soma + minutosDaPasta(p), 0));
const itensSemTempo = computed(() => lista.value.reduce((soma, p) => soma + semTempo(p), 0));
const minutosDoCurso = computed(() => (Number(props.curso.carga_horaria) || 0) * 60);
// So avisa: a carga do curso vem dos dados do curso e nao barra a publicacao.
const cargaDiverge = computed(() => totalItens.value > 0 && totalMinutos.value !== minutosDoCurso.value);


const errosPublicacao = computed(() => usePage().props.errors ?? {});

function avisarErro(erros) {
  toast(Object.values(erros)[0] || 'Nao foi possivel concluir a acao.', 'error');
  lista.value = copiar(props.pastas);
}

// ---- Pastas -------------------------------------------------------------

const pastaAberta = ref(false);
const pastaEmEdicao = ref(null);
// Sem carga digitada: a carga da pasta e a soma do tempo dos itens.
const PASTA_VAZIA = { titulo: '', descricao: '' };
const formPasta = useForm({ ...PASTA_VAZIA });

function abrirPasta(pasta = null) {
  pastaEmEdicao.value = pasta;
  // Apos um envio com sucesso o Inertia assume os valores enviados como defaults:
  // fixa os vazios antes de resetar.
  formPasta.defaults({ ...PASTA_VAZIA }).reset();
  formPasta.clearErrors();
  if (pasta) {
    formPasta.titulo = pasta.titulo;
    formPasta.descricao = pasta.descricao ?? '';
  }
  // A pasta como abriu vira a base do isDirty: so o que for mudado pede confirmacao ao fechar.
  formPasta.defaults();
  pastaAberta.value = true;
}

function salvarPasta() {
  const opcoes = {
    preserveScroll: true,
    onSuccess: () => { pastaAberta.value = false; },
  };

  if (pastaEmEdicao.value) {
    formPasta.put(route('treinamentos.professor.pastas.update', [props.curso.id, pastaEmEdicao.value.id]), opcoes);
  } else {
    formPasta.post(route('treinamentos.professor.pastas.store', props.curso.id), opcoes);
  }
}

const { confirmacao, pedirConfirmacao, confirmar, cancelar } = useConfirmacao();

function excluirPasta(pasta) {
  pedirConfirmacao({
    title: 'Excluir pasta',
    message: `Excluir a pasta "${pasta.titulo}"?`,
    description: 'Todos os itens da pasta saem do curso junto com ela.',
    variant: 'danger',
    confirmText: 'Excluir pasta',
  }, () => router.delete(route('treinamentos.professor.pastas.destroy', [props.curso.id, pasta.id]), {
    preserveScroll: true,
    onError: avisarErro,
  }));
}

// A ordem grava sozinha ao soltar: o aviso confirma, ja que nao ha botao Salvar para ela.
// Soltar no mesmo lugar nao muda nada e nao envia.
function reordenarPastas(evento) {
  if (evento?.oldIndex === evento?.newIndex) return;
  router.post(route('treinamentos.professor.pastas.ordem', props.curso.id), {
    ids: lista.value.map((p) => p.id),
  }, { preserveScroll: true, onSuccess: avisarOrdemSalva, onError: avisarErro });
}

const avisarOrdemSalva = () => toast('Ordem salva.');

// ---- Itens --------------------------------------------------------------

// O formulario (tipo, arquivo, regras e a data no cronograma) mora no ItemConteudoModal.
const itemAberto = ref(false);
const pastaDoItem = ref(null);
const itemEmEdicao = ref(null);

// Dia do item no cronograma (Dia N, HH:MM), o mesmo para todas as turmas; sem dia, a data
// ajustada a mao numa turma ainda aparece, para nao sumir da lista.
function dataNaAgenda(item) {
  if (item.agenda_relativa?.rotulo) return item.agenda_relativa.rotulo;
  const entrada = (item.agenda ?? [])[0];
  if (!entrada) return '';
  const [dia, hora] = entrada.inicio.split('T');
  return `${dia.split('-').reverse().join('/')} ${hora} (só numa turma)`;
}

// Dica do selo: a data que o dia virou em cada turma.
function datasDasTurmas(item) {
  const nomes = Object.fromEntries(props.turmas.map((t) => [t.id, t.nome]));
  const linhas = (item.agenda ?? []).map((a) => {
    const [dia, hora] = a.inicio.split('T');
    return `${nomes[a.turma_id] ?? 'Turma'}: ${dia.split('-').reverse().join('/')} ${hora}${a.ajustada ? ' (ajustada)' : ''}`;
  });
  return linhas.length ? linhas.join('\n') : 'Nenhuma turma com início das aulas ainda.';
}

// O arquivo e servido fora do Inertia: abre em aba propria, com o mesmo botao
// contornado do Editar (o Button com href vira link Inertia, que nao abre aba).
function abrirArquivo(item) {
  window.open(route('treinamentos.professor.itens.arquivo', [props.curso.id, item.id]), '_blank', 'noopener');
}

function abrirItem(pasta, item = null) {
  pastaDoItem.value = pasta;
  itemEmEdicao.value = item;
  itemAberto.value = true;
}

function excluirItem(item) {
  pedirConfirmacao({
    title: 'Excluir item',
    message: `Excluir o item "${item.titulo}"?`,
    variant: 'danger',
    confirmText: 'Excluir item',
  }, () => router.delete(route('treinamentos.professor.itens.destroy', [props.curso.id, item.id]), {
    preserveScroll: true,
    onError: avisarErro,
  }));
}

function reordenarItens(pasta, evento) {
  if (evento?.oldIndex === evento?.newIndex) return;
  router.post(route('treinamentos.professor.itens.ordem', [props.curso.id, pasta.id]), {
    ids: pasta.itens.map((i) => i.id),
  }, { preserveScroll: true, onSuccess: avisarOrdemSalva, onError: avisarErro });
}

// ---- Video do item -------------------------------------------------------

const seletorAberto = ref(false);
const itemDoSeletor = ref(null);

function abrirSeletor(item) {
  itemDoSeletor.value = item;
  seletorAberto.value = true;
}

// Arquivo escolhido no seletor, a enviar pelo card do video recem-vinculado.
const envioPendente = ref(null);

function aoVincularVideo(_item, envio) {
  envioPendente.value = envio;
  recarregarPastas();
}

function arquivoPendente(video) {
  return envioPendente.value?.videoId === video.id ? envioPendente.value.arquivo : null;
}

// O servidor e a fonte do payload do video vinculado.
function recarregarPastas() {
  router.reload({ only: ['pastas'], preserveScroll: true });
}

// Substitui o video em todos os itens que o usam, sem recarregar a pagina.
function atualizarVideo(atualizado) {
  lista.value.forEach((pasta) => pasta.itens.forEach((item) => {
    if (item.video?.id === atualizado.id) item.video = { ...item.video, ...atualizado };
  }));
}

function desvincularVideo(item) {
  pedirConfirmacao({
    title: 'Desvincular vídeo',
    message: `Desvincular o vídeo do item "${item.titulo}"?`,
    description: 'O vídeo continua na biblioteca e pode ser vinculado de novo.',
    variant: 'warning',
    confirmText: 'Desvincular',
  }, async () => {
    try {
      await window.axios.delete(route('treinamentos.professor.itens.video.desvincular', [props.curso.id, item.id]));
      recarregarPastas();
    } catch (e) {
      toast(e.response?.data?.message || 'Não foi possível desvincular o vídeo.', 'error');
    }
  });
}

function avisoDoVideo(video) {
  if (video.status === 'FALHOU') {
    return video.tem_versao ? 'O processamento da nova versão falhou; a versão atual continua disponível para os alunos.' : '';
  }
  if (video.status === 'PRONTO') return '';
  return video.tem_versao
    ? 'Nova versão em processamento; a versão atual continua disponível para os alunos.'
    : 'Em preparação: os alunos só veem o vídeo depois que o processamento terminar.';
}

// Versao > 1: o "O que mudou" e obrigatorio e pedido num modal antes de publicar.
const exigeNotas = computed(() => (props.curso.versao ?? 1) > 1);
const modalPublicar = ref(false);
const publicando = ref(false);

function publicar() {
  if (exigeNotas.value) {
    modalPublicar.value = true;
    return;
  }
  enviarPublicacao({});
}

// O menu de outras abas leva aqui com ?publicar=1 para pedir o "O que mudou"; o parametro sai da URL.
function abrirPublicacaoPedida() {
  if (new URLSearchParams(window.location.search).get('publicar') !== '1') return;
  window.history.replaceState(window.history.state, '', window.location.pathname);
  if (!props.curso.publicado) publicar();
}

onMounted(abrirPublicacaoPedida);
watch(() => usePage().url, abrirPublicacaoPedida);

function enviarPublicacao(dados) {
  router.post(route('treinamentos.professor.publicar', props.curso.id), dados, {
    preserveScroll: true,
    onStart: () => { publicando.value = true; },
    onFinish: () => { publicando.value = false; },
    onSuccess: () => { modalPublicar.value = false; },
    // So o "O que mudou" invalido fica no modal; qualquer outro motivo (pendencias)
    // fecha o modal para a tela exibir o erro, como no fluxo sem versao.
    onError: (erros) => {
      if (Object.keys(erros).some((campo) => campo !== 'versao_notas')) modalPublicar.value = false;
    },
  });
}
</script>

<template>
  <div>
    <PageHeader
      :title="curso.titulo"
      :description="curso.ead === false
        ? 'Monte as aulas (pastas) e os materiais do curso. A chamada registra a presença por aula, e a frequência conta sobre o total de aulas.'
        : 'Monte as pastas e os itens do curso. Os alunos veem as pastas na ordem abaixo.'"
      :icon-image="moduleIcon('treinamento')"
      variant="gradient"
    />

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-[14rem_1fr]">
      <MenuCurso :curso="curso" ativo="conteudo" :pendentes="pendentes" :lista-vip="lista_vip" :publicar-na-tela="publicar" />

      <div class="min-w-0 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <Text color="muted">
            {{ lista.length }} pasta(s), {{ totalItens }} item(ns)
            <template v-if="totalItens"> · {{ formatarMinutos(totalMinutos) }} de {{ curso.carga_horaria }}h do curso</template>
          </Text>
          <Button v-if="!travada" size="sm" variant="outline" @click="abrirPasta()">+ Nova pasta</Button>
        </div>

        <FaixaDeVersaoTravada v-if="travada" :curso-id="curso.id" :trava="trava" aba="conteudo" />

        <div
          v-if="cargaDiverge || (itensSemTempo && !travada)"
          role="status"
          class="flex items-start gap-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200"
        >
          <ExclamationTriangleIcon class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true" />
          <div class="space-y-1">
            <p v-if="cargaDiverge">
              A soma do tempo dos itens ({{ formatarMinutos(totalMinutos) }}) é diferente da carga horária do curso ({{ curso.carga_horaria }}h).
              Isso não impede a publicação: ajuste o tempo dos itens ou a carga nos dados do curso.
            </p>
            <p v-if="itensSemTempo && !travada">
              {{ itensSemTempo === 1 ? '1 item está sem tempo' : itensSemTempo + ' itens estão sem tempo' }}: informe em "Editar" antes de publicar.
            </p>
          </div>
        </div>

        <PublicarVersaoModal
          :show="modalPublicar"
          :rotulo="`v${curso.versao}.0`"
          :processando="publicando"
          :erro="errosPublicacao.versao_notas ?? ''"
          :aviso="sem_mudanca ? 'Nada mudou no conteúdo em relação à versão anterior. Sem mudança de conteúdo, o curso pode seguir na versão atual: confira antes de publicar.' : ''"
          @close="modalPublicar = false"
          @confirmar="(notas) => enviarPublicacao({ versao_notas: notas })"
        />

        <PendenciasPublicacao :erros="errosPublicacao" :href-provas="route('treinamentos.professor.provas', curso.id)" />

        <!-- Conteudo vazio: o proximo passo do curso e criar a primeira pasta, com a acao ali mesmo. -->
        <CardBase v-if="lista.length === 0">
          <div class="flex flex-col items-center gap-3 py-6 text-center">
            <FolderPlusIcon class="h-10 w-10 text-slate-400 dark:text-slate-500" aria-hidden="true" />
            <Text color="muted">Nenhuma pasta ainda. Comece criando a primeira pasta do curso; depois, adicione os itens dentro dela.</Text>
            <Button v-if="!travada" size="lg" :icon="FolderPlusIcon" @click="abrirPasta()">Criar primeira pasta</Button>
          </div>
        </CardBase>

        <draggable
          v-model="lista"
          item-key="id"
          handle=".handle-pasta"
          :animation="200"
          class="space-y-4"
          @end="reordenarPastas"
        >
          <template #item="{ element: pasta, index }">
            <CardBase>
              <div class="flex items-start gap-3">
                <span v-if="!travada" class="handle-pasta cursor-grab select-none text-slate-400" title="Arraste para reordenar" role="img" :aria-label="`Arrastar para reordenar a pasta ${pasta.titulo}`">::</span>
                <div class="min-w-0 flex-1">
                  <Heading :level="3" class="text-base font-semibold">{{ index + 1 }}. {{ pasta.titulo }}</Heading>
                  <Text v-if="pasta.descricao" size="xs" color="muted">{{ pasta.descricao }}</Text>
                  <p v-if="pasta.itens.length" class="mt-1 inline-flex items-center gap-1 text-xs text-slate-500 dark:text-slate-400" title="Soma do tempo dos itens da pasta">
                    <ClockIcon class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    Carga da pasta: {{ formatarMinutos(minutosDaPasta(pasta)) }}
                    <span v-if="semTempo(pasta)" class="font-medium text-amber-700 dark:text-amber-300">· {{ semTempo(pasta) }} sem tempo</span>
                  </p>
                </div>
                <div v-if="!travada" class="flex flex-wrap justify-end gap-2">
                  <Button size="sm" variant="outline" @click="abrirPasta(pasta)">Editar</Button>
                  <Button size="sm" variant="danger" @click="excluirPasta(pasta)">Excluir</Button>
                </div>
              </div>

              <draggable
                v-model="pasta.itens"
                item-key="id"
                handle=".handle-item"
                :animation="200"
                class="mt-3 space-y-2"
                @end="reordenarItens(pasta, $event)"
              >
                <template #item="{ element: item }">
                  <div class="rounded-md border border-slate-200 dark:border-slate-700">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2">
                      <span v-if="!travada" class="handle-item cursor-grab select-none text-slate-400" title="Arraste para reordenar" role="img" :aria-label="`Arrastar para reordenar o item ${item.titulo}`">::</span>
                      <div class="min-w-0 flex-1 basis-40">
                        <Text class="block truncate font-medium">{{ item.titulo }}</Text>
                        <Text size="xs" color="muted">
                          {{ item.tipo_label }}
                          <template v-if="item.tipo === 'PDF'"> - {{ item.total_paginas }} {{ item.formato === 'PPTX' ? 'slide(s)' : 'pagina(s)' }}{{ item.exige_tempo_leitura === false ? ' - sem tempo mínimo de leitura' : ` - leitura mínima de ${item.formato === 'PPTX' ? TEMPO_POR_PAGINA_PDF_ROTULO.replace('página', 'slide') : TEMPO_POR_PAGINA_PDF_ROTULO}` }}</template>
                          - {{ item.obrigatorio ? 'Obrigatorio' : 'Opcional' }}
                          -
                          <span v-if="item.carga_horaria_minutos">{{ formatarMinutos(item.carga_horaria_minutos) }}</span>
                          <span v-else class="font-medium text-amber-700 dark:text-amber-300">sem tempo</span>
                        </Text>
                        <span
                          v-if="dataNaAgenda(item)"
                          class="mt-1 inline-flex max-w-full items-center gap-1 rounded-full bg-blue-500/10 px-2 py-0.5 text-xs font-medium text-blue-700 dark:text-blue-300"
                          :title="datasDasTurmas(item)"
                        >
                          <CalendarDaysIcon class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                          <span class="truncate">{{ dataNaAgenda(item) }}</span>
                        </span>
                      </div>
                      <Button v-if="item.tem_arquivo" size="sm" variant="outline" @click="abrirArquivo(item)">Abrir</Button>
                      <Button
                        v-if="item.tipo === 'PROVA'"
                        size="sm"
                        variant="outline"
                        :href="route('treinamentos.professor.provas', { treinamento: curso.id, item: item.id })"
                      >Questões</Button>
                      <Button size="sm" variant="outline" @click="abrirItem(pasta, item)">{{ travada ? 'Ver e agendar' : 'Editar' }}</Button>
                      <Button v-if="!travada" size="sm" variant="danger" @click="excluirItem(item)">Excluir</Button>
                    </div>

                    <div v-if="item.tipo === 'VIDEO'" class="space-y-2 border-t border-slate-200 px-3 py-2 dark:border-slate-700">
                      <template v-if="item.video">
                        <div class="flex flex-wrap items-center gap-2">
                          <Text class="font-medium">{{ item.video.titulo }}</Text>
                          <Badge :variant="item.video.status === 'FALHOU' ? 'danger' : item.video.status === 'PRONTO' ? 'success' : 'warning'">{{ item.video.status_label }}</Badge>
                          <Text v-if="item.video.duracao_segundos != null" size="xs" color="muted">{{ formatarDuracao(item.video.duracao_segundos) }}</Text>
                        </div>
                        <Text v-if="avisoDoVideo(item.video)" size="xs" color="muted">{{ avisoDoVideo(item.video) }}</Text>
                      </template>
                      <Text v-else size="xs" color="muted">Nenhum vídeo vinculado a este item.</Text>

                      <div v-if="!travada" class="flex flex-wrap gap-2">
                        <Button size="sm" variant="outline" @click="abrirSeletor(item)">{{ item.video ? 'Trocar vídeo' : 'Escolher vídeo' }}</Button>
                        <Button v-if="item.video" size="sm" variant="outline" @click="desvincularVideo(item)">Desvincular</Button>
                      </div>

                      <UploaderVideo
                        v-if="item.video && !travada"
                        :key="item.video.id"
                        :video="item.video"
                        :arquivo-inicial="arquivoPendente(item.video)"
                        @atualizado="atualizarVideo"
                        @arquivo-consumido="envioPendente = null"
                      />
                    </div>
                  </div>
                </template>
              </draggable>

              <div v-if="!travada" class="mt-3">
                <Button size="sm" variant="outline" @click="abrirItem(pasta)">+ Adicionar item</Button>
              </div>
            </CardBase>
          </template>
        </draggable>
      </div>
    </div>

    <!-- Modal de pasta -->
    <Modal :show="pastaAberta" max-width="lg" :alteracoes-pendentes="formPasta.isDirty" @close="pastaAberta = false">
      <form class="flex flex-col" @submit.prevent="salvarPasta">
        <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-700 sm:px-6">
          <ModalHeader
            :title="pastaEmEdicao ? 'Editar pasta' : 'Nova pasta'"
            subtitle="As pastas agrupam os itens; o aluno as vê na ordem da lista."
            :icon="FolderIcon"
            @close="pastaAberta = false"
          />
        </div>

        <div class="space-y-4 px-5 py-5 sm:px-6">
          <div>
            <label for="pasta-titulo" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">Título <span class="text-red-500">*</span></label>
            <TextInput id="pasta-titulo" v-model="formPasta.titulo" class="w-full" />
            <p v-if="formPasta.errors.titulo" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ formPasta.errors.titulo }}</p>
          </div>
          <div>
            <label for="pasta-descricao" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">Descrição</label>
            <textarea
              id="pasta-descricao"
              v-model="formPasta.descricao"
              rows="3"
              class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
            />
          </div>
          <p class="flex items-start gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-900/40 dark:text-slate-300">
            <ClockIcon class="h-4 w-4 shrink-0" aria-hidden="true" />
            A carga horária da pasta é a soma do tempo dos itens dela{{ pastaEmEdicao ? ' (hoje, ' + formatarMinutos(minutosDaPasta(pastaEmEdicao)) + ')' : '' }}.
          </p>
        </div>

        <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-700 sm:px-6">
          <Button type="button" variant="outline" @click="pastaAberta = false">Cancelar</Button>
          <Button type="submit" :loading="formPasta.processing">Salvar</Button>
        </div>
      </form>
    </Modal>

    <!-- Modal de item (com a data no cronograma da Gestao) -->
    <ItemConteudoModal
      :show="itemAberto"
      :curso-id="curso.id"
      :pasta="pastaDoItem"
      :item="itemEmEdicao"
      :turmas="turmas"
      :tipos="curso.tipos_de_item ?? null"
      :somente-leitura="travada"
      @fechar="itemAberto = false"
    />

    <SeletorVideo
      :show="seletorAberto"
      :treinamento-id="curso.id"
      :item="itemDoSeletor"
      @vinculado="aoVincularVideo"
      @fechar="seletorAberto = false"
    />
    <ConfirmDialog :is-open="confirmacao.aberto" v-bind="confirmacao.opcoes" @confirm="confirmar" @cancel="cancelar" />
  </div>
</template>
