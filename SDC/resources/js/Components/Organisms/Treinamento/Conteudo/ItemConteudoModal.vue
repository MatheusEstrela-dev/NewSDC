<script setup>
/**
 * Adicionar/editar item de uma pasta do Conteudo. Alem do item (tipo, titulo, arquivo, regras),
 * lanca o dia dele no cronograma, relativo ao inicio das aulas: "Dia N, HH:MM" vira uma data em
 * cada turma, contada do inicio dela (AgendaDoItemService). Na prova e a data de prova: so abre
 * para a turma a partir dela. Ajuste de uma turma so fica na Gestao.
 *
 * Na versao EAD travada (TravaDoConteudo) o item abre so leitura e so o dia muda (rota itens.agenda).
 */
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import {
  AcademicCapIcon, CalendarDaysIcon, ClipboardDocumentListIcon, ClockIcon, DocumentTextIcon,
  FlagIcon, PlayCircleIcon, PresentationChartBarIcon,
} from '@heroicons/vue/24/outline';
import Modal from '@/Components/Modal.vue';
import ModalHeader from '@/Components/Molecules/Modal/ModalHeader.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import TextInput from '@/Components/Atoms/Input/TextInput.vue';
import EditorDeTexto from '@/Components/Molecules/Form/EditorDeTexto.vue';
import ToggleField from '@/Components/Molecules/Form/ToggleField.vue';
import ArquivoArrastaSolta from '@/Components/Molecules/Upload/ArquivoArrastaSolta.vue';
import { usePdf } from '@/Composables/treinamento/usePdf';
import { useApresentacao } from '@/Composables/treinamento/useApresentacao';
import { TEMPO_POR_PAGINA_PDF_ROTULO } from '@/Support/leituraDePdf';
import TextoRico from '@/Components/Atoms/Typography/TextoRico.vue';
import { formatarDuracao } from '@/Composables/treinamento/formatarDuracao';
import { formatarMinutos, minutosDoVideo } from '@/Composables/treinamento/formatarMinutos';

const props = defineProps({
  show: { type: Boolean, default: false },
  cursoId: { type: [Number, String], required: true },
  // Pasta do item (a que recebe o novo, ou a do item em edicao).
  pasta: { type: Object, default: null },
  // null = item novo.
  item: { type: Object, default: null },
  turmas: { type: Array, default: () => [] },
  // Tipos que o curso aceita (servidor, TipoItem::disponiveisPara); null = todos. Fora do EAD nao ha prova nem projeto.
  tipos: { type: Array, default: null },
  // Versao travada: o item so e exibido; a data no cronograma continua editavel.
  somenteLeitura: { type: Boolean, default: false },
});

const emit = defineEmits(['fechar']);

const { contarPaginas } = usePdf();
const { contarSlides } = useApresentacao();

// PPTX e o mesmo item de leitura do PDF no servidor (slides contam como paginas); aqui e um
// cartao proprio para quem monta o curso achar a opcao.
const TIPOS = [
  { valor: 'PDF', rotulo: 'Material em PDF', dica: 'Apostila, lida na sala', icone: DocumentTextIcon },
  { valor: 'PPTX', rotulo: 'Apresentação (PPTX)', dica: 'Slides vistos na sala', icone: PresentationChartBarIcon },
  { valor: 'PROJETO', rotulo: 'Projeto', dica: 'Entrega do aluno', icone: ClipboardDocumentListIcon },
  { valor: 'VIDEO', rotulo: 'Vídeo', dica: 'Da biblioteca de vídeos', icone: PlayCircleIcon },
  { valor: 'PROVA', rotulo: 'Prova', dica: 'Questões na aba Provas', icone: AcademicCapIcon },
];

// O cartao PPTX e um item PDF no servidor: segue a permissao do PDF.
const tiposDisponiveis = computed(() => (props.tipos
  ? TIPOS.filter((opcao) => props.tipos.includes(opcao.valor === 'PPTX' ? 'PDF' : opcao.valor))
  : TIPOS));

// Mesmo teto do SalvarItemRequest (50 MB).
const TAMANHO_MAXIMO_MB = 50;

const ITEM_VAZIO = {
  tipo: 'PDF',
  titulo: '',
  descricao: '',
  obrigatorio: true,
  carga_horaria_minutos: '',
  total_paginas: '',
  exige_tempo_leitura: true,
  arquivo: null,
  nota_minima: 70,
  max_tentativas: 3,
  agenda_dia: '',
  agenda_hora: '08:00',
  agenda_dia_fim: '',
  agenda_hora_fim: '',
};

const form = useForm({ ...ITEM_VAZIO });
const lendoPdf = ref(false);

const editando = computed(() => props.item !== null);
// Tipo como a tela mostra: na edicao o material em PPTX vem como PDF + formato PPTX.
const tipo = computed(() => {
  if (!props.item) return form.tipo;
  return props.item.formato === 'PPTX' ? 'PPTX' : props.item.tipo;
});
const ehMaterial = computed(() => tipo.value === 'PDF' || tipo.value === 'PPTX');
const ehApresentacao = computed(() => tipo.value === 'PPTX');
const ehVideo = computed(() => tipo.value === 'VIDEO');
const ehProva = computed(() => tipo.value === 'PROVA');
const iconeDoTipo = computed(() => TIPOS.find((opcao) => opcao.valor === tipo.value)?.icone ?? DocumentTextIcon);

// Na edicao do material da para trocar o formato (PDF por PPTX e vice-versa).
const extensoes = computed(() => {
  if (!ehMaterial.value) return [];
  if (editando.value) return ['pdf', 'pptx'];
  return ehApresentacao.value ? ['pptx'] : ['pdf'];
});
const unidade = computed(() => (ehApresentacao.value ? 'slide' : 'página'));
const rotuloDoTempo = computed(() => TEMPO_POR_PAGINA_PDF_ROTULO.replace('página', unidade.value));

const dicaDoArquivo = computed(() => {
  if (!ehMaterial.value) return `Qualquer formato, até ${TAMANHO_MAXIMO_MB} MB`;
  if (editando.value) return `PDF ou PPTX até ${TAMANHO_MAXIMO_MB} MB · páginas e slides são contados sozinhos`;
  return ehApresentacao.value
    ? `PPTX até ${TAMANHO_MAXIMO_MB} MB · os slides são contados sozinhos e o aluno vê na sala, sem baixar`
    : `PDF até ${TAMANHO_MAXIMO_MB} MB · as páginas são contadas sozinhas`;
});

// Tempo do item (regra 12): no video, a duracao do video vinculado e a sugestao.
const segundosDoVideo = computed(() => (ehVideo.value ? props.item?.video?.duracao_segundos ?? null : null));
const minutosSugeridos = computed(() => minutosDoVideo(segundosDoVideo.value));
const dicaDoTempo = computed(() => {
  if (minutosSugeridos.value) return `O vídeo tem ${formatarDuracao(segundosDoVideo.value)}: a sugestão é ${minutosSugeridos.value} min, arredondado para cima.`;
  if (ehVideo.value) return 'Quando o vídeo estiver vinculado, a duração dele vira a sugestão de tempo.';
  return 'Somado ao dos outros itens, vira a carga horária da pasta.';
});

// Data que o dia vira em cada turma (o cronograma ja gravado), para conferir antes de salvar.
function formatarDataHora(valor) {
  if (!valor) return '';
  const [data, hora = ''] = valor.split('T');
  const [ano, mes, dia] = data.split('-');
  return `${dia}/${mes}/${ano}${hora ? ` ${hora.slice(0, 5)}` : ''}`;
}
const datasPorTurma = computed(() => props.turmas.map((turma) => {
  const entrada = props.item?.agenda?.find((agenda) => agenda.turma_id === turma.id) ?? null;
  let texto;
  if (entrada) {
    texto = formatarDataHora(entrada.inicio) + (entrada.fim ? ` a ${formatarDataHora(entrada.fim)}` : '');
  } else if (!turma.aulas_inicio) {
    texto = 'sem data: a turma ainda não tem início das aulas';
  } else {
    texto = 'sem data';
  }
  return { id: turma.id, nome: turma.nome, texto, ajustada: Boolean(entrada?.ajustada) };
}));

const dicaDaAgenda = computed(() => ({
  PROVA: 'É a data da prova: ela só abre para os alunos da turma a partir daqui.',
  PROJETO: 'Entra no cronograma da Gestão como entrega.',
}[tipo.value] ?? 'Entra no cronograma da Gestão como aula.'));

const detalheDoArquivo = computed(() => {
  if (lendoPdf.value) return 'lendo o arquivo...';
  if (!ehMaterial.value || !form.total_paginas) return '';
  const emSlides = form.arquivo ? form.arquivo.name.toLowerCase().endsWith('.pptx') : ehApresentacao.value;
  return `${form.total_paginas} ${emSlides ? 'slide(s)' : 'página(s)'}`;
});

// Dia relativo que o item ja tem (o mesmo para todas as turmas).
function preencherAgenda() {
  const relativa = props.item?.agenda_relativa ?? null;
  form.agenda_dia = relativa?.dia ?? '';
  form.agenda_hora = relativa?.hora ?? '08:00';
  form.agenda_dia_fim = relativa?.dia_fim ?? '';
  form.agenda_hora_fim = relativa?.hora_fim ?? '';
}

function limparAgenda() {
  form.agenda_dia = '';
  form.agenda_hora = '08:00';
  form.agenda_dia_fim = '';
  form.agenda_hora_fim = '';
  form.clearErrors('agenda_dia', 'agenda_hora', 'agenda_dia_fim', 'agenda_hora_fim');
}

watch(() => props.show, (aberto) => {
  if (!aberto) return;

  // Apos um envio com sucesso o Inertia assume os valores enviados como defaults:
  // fixa os vazios antes de resetar.
  form.defaults({ ...ITEM_VAZIO }).reset();
  form.clearErrors();

  if (props.item) {
    form.tipo = props.item.tipo;
    form.titulo = props.item.titulo;
    form.descricao = props.item.descricao ?? '';
    form.obrigatorio = props.item.obrigatorio;
    // Item antigo sem tempo: no video, ja vem a duracao como sugestao (editavel).
    form.carga_horaria_minutos = props.item.carga_horaria_minutos ?? minutosSugeridos.value ?? '';
    form.total_paginas = props.item.total_paginas ?? '';
    form.exige_tempo_leitura = props.item.exige_tempo_leitura ?? true;
    if (props.item.tipo === 'PROVA') {
      form.nota_minima = props.item.nota_minima ?? ITEM_VAZIO.nota_minima;
      form.max_tentativas = props.item.max_tentativas ?? ITEM_VAZIO.max_tentativas;
    }
    preencherAgenda();
  }
  // O item como abriu vira a base do isDirty: so o que o usuario mudar pede confirmacao ao fechar.
  form.defaults();
});

// Trocar o tipo (so na criacao) descarta o arquivo escolhido: cada tipo aceita arquivos diferentes.
watch(() => form.tipo, () => {
  if (editando.value) return;
  form.arquivo = null;
  form.total_paginas = '';
  form.clearErrors('arquivo', 'total_paginas');
});

// Paginas do PDF ou slides do PPTX: viram o total de paginas do item (tempo minimo de leitura).
async function escolherArquivo(arquivo) {
  form.arquivo = arquivo;
  form.clearErrors('arquivo', 'total_paginas');
  if (!ehMaterial.value) return;

  if (!arquivo) {
    form.total_paginas = props.item?.total_paginas ?? '';
    return;
  }

  const emSlides = arquivo.name.toLowerCase().endsWith('.pptx');
  lendoPdf.value = true;
  try {
    form.total_paginas = emSlides ? await contarSlides(arquivo) : await contarPaginas(arquivo);
  } catch {
    form.total_paginas = '';
    form.setError('arquivo', emSlides ? 'Não foi possível ler a apresentação.' : 'Não foi possível ler o PDF.');
  } finally {
    lendoPdf.value = false;
  }
}

// Prova e sempre obrigatoria e envia nota minima e tentativas; nos demais tipos elas nao seguem.
// O dia vai sempre: dia vazio na edicao tira o item do cronograma (menos das turmas ajustadas na Gestao).
// Sem dia, o horario nao segue (senao viraria um horario solto).
// O cartao PPTX e material de leitura no servidor (tipo PDF).
form.transform((dados) => {
  // Versao travada: so a agenda segue (rota itens.agenda).
  const semDia = dados.agenda_dia === '' || dados.agenda_dia === null;
  const semFim = semDia || dados.agenda_dia_fim === '' || dados.agenda_dia_fim === null;
  const agenda = {
    agenda_dia: semDia ? '' : dados.agenda_dia,
    agenda_hora: semDia ? '' : dados.agenda_hora,
    agenda_dia_fim: semFim ? '' : dados.agenda_dia_fim,
    agenda_hora_fim: semFim ? '' : dados.agenda_hora_fim,
  };
  if (props.somenteLeitura) return agenda;
  const { nota_minima: notaMinima, max_tentativas: maxTentativas, ...resto } = dados;
  const base = { ...resto, ...agenda, tipo: resto.tipo === 'PPTX' ? 'PDF' : resto.tipo };
  if (!ehProva.value) return base;
  return { ...base, obrigatorio: true, nota_minima: notaMinima, max_tentativas: maxTentativas };
});

function salvar() {
  if (props.somenteLeitura) {
    form.put(route('treinamentos.professor.itens.agenda', [props.cursoId, props.item.id]), {
      preserveScroll: true,
      onSuccess: () => emit('fechar'),
    });
    return;
  }

  const rota = editando.value
    ? route('treinamentos.professor.itens.update', [props.cursoId, props.item.id])
    : route('treinamentos.professor.itens.store', [props.cursoId, props.pasta.id]);

  form.post(rota, {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => emit('fechar'),
  });
}
</script>

<template>
  <Modal :show="show" max-width="3xl" :alteracoes-pendentes="form.isDirty" @close="emit('fechar')">
    <form class="flex flex-col" @submit.prevent="salvar">
      <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-700 sm:px-6">
        <ModalHeader
          :title="somenteLeitura ? 'Ver item' : editando ? 'Editar item' : 'Adicionar item'"
          :subtitle="pasta ? `Pasta: ${pasta.titulo}${somenteLeitura ? ' · nesta versão, só o dia no cronograma pode mudar' : ''}` : ''"
          :icon="iconeDoTipo"
          @close="emit('fechar')"
        />
      </div>

      <div class="space-y-6 px-5 py-5 sm:px-6">
        <p v-if="form.errors.item || form.errors.conteudo" class="rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-300">
          {{ form.errors.item || form.errors.conteudo }}
        </p>

        <!-- Versao travada: o item so e exibido (mudar exige nova versao). -->
        <section v-if="somenteLeitura && item" class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
          <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-3">
            <div class="sm:col-span-3">
              <dt class="text-xs text-slate-500 dark:text-slate-400">Título</dt>
              <dd class="font-medium text-slate-900 dark:text-white">{{ item.titulo }}</dd>
            </div>
            <div>
              <dt class="text-xs text-slate-500 dark:text-slate-400">Tipo</dt>
              <dd class="text-slate-800 dark:text-slate-100">{{ item.tipo_label }}</dd>
            </div>
            <div>
              <dt class="text-xs text-slate-500 dark:text-slate-400">Tempo</dt>
              <dd class="text-slate-800 dark:text-slate-100">{{ item.carga_horaria_minutos ? formatarMinutos(item.carga_horaria_minutos) : 'Sem tempo' }}</dd>
            </div>
            <div>
              <dt class="text-xs text-slate-500 dark:text-slate-400">Regra</dt>
              <dd class="text-slate-800 dark:text-slate-100">{{ item.obrigatorio ? 'Obrigatório' : 'Opcional' }}</dd>
            </div>
          </dl>
          <TextoRico v-if="item.descricao" :html="item.descricao" class="text-sm" />
        </section>

        <!-- Tipo: so na criacao (o tipo do item nao muda depois). -->
        <section v-if="!editando">
          <p class="mb-2 text-sm font-medium text-slate-700 dark:text-slate-200">Tipo</p>
          <div class="grid grid-cols-2 gap-2 sm:grid-cols-5" role="radiogroup" aria-label="Tipo do item">
            <button
              v-for="opcao in tiposDisponiveis"
              :key="opcao.valor"
              type="button"
              role="radio"
              :aria-checked="form.tipo === opcao.valor"
              class="flex min-w-0 flex-col items-start gap-1 rounded-xl border p-3 text-left transition-colors"
              :class="form.tipo === opcao.valor
                ? 'border-blue-500 bg-blue-500/10 ring-1 ring-blue-500'
                : 'border-slate-200 hover:border-blue-400 dark:border-slate-700 dark:hover:border-blue-500/60'"
              @click="form.tipo = opcao.valor"
            >
              <component
                :is="opcao.icone"
                class="h-5 w-5"
                :class="form.tipo === opcao.valor ? 'text-blue-600 dark:text-blue-400' : 'text-slate-400'"
                aria-hidden="true"
              />
              <span class="text-sm font-semibold text-slate-900 dark:text-white">{{ opcao.rotulo }}</span>
              <span class="text-xs text-slate-500 dark:text-slate-400">{{ opcao.dica }}</span>
            </button>
          </div>
          <p v-if="form.errors.tipo" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.tipo }}</p>
        </section>

        <section v-if="!somenteLeitura" class="space-y-4">
          <div>
            <label for="item-titulo" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
              Título <span class="text-red-500">*</span>
            </label>
            <TextInput id="item-titulo" v-model="form.titulo" class="w-full" :maxlength="255" />
            <p v-if="form.errors.titulo" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.titulo }}</p>
          </div>
          <div>
            <p class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">Descrição</p>
            <EditorDeTexto v-model="form.descricao" rotulo="Descrição do item" />
            <p v-if="form.errors.descricao" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.descricao }}</p>
          </div>
          <div>
            <label for="item-minutos" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">
              Tempo do item (minutos) <span class="text-red-500">*</span>
            </label>
            <div class="flex flex-wrap items-center gap-2">
              <TextInput id="item-minutos" v-model="form.carga_horaria_minutos" type="number" min="1" class="w-32" />
              <Button
                v-if="minutosSugeridos && Number(form.carga_horaria_minutos) !== minutosSugeridos"
                type="button"
                size="sm"
                variant="outline"
                @click="form.carga_horaria_minutos = minutosSugeridos"
              >
                Usar {{ minutosSugeridos }} min
              </Button>
            </div>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ dicaDoTempo }}</p>
            <p v-if="form.errors.carga_horaria_minutos" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.carga_horaria_minutos }}</p>
          </div>
        </section>

        <!-- Arquivo: material (PDF ou PPTX, obrigatorio) e projeto (apoio opcional). Video e prova nao levam. -->
        <section v-if="!ehVideo && !ehProva && !somenteLeitura">
          <p class="mb-2 text-sm font-medium text-slate-700 dark:text-slate-200">
            {{ ehApresentacao ? 'Apresentação PPTX' : ehMaterial ? 'Arquivo PDF' : 'Arquivo de apoio (opcional)' }}
            <span v-if="ehMaterial && !editando" class="text-red-500">*</span>
          </p>
          <ArquivoArrastaSolta
            :arquivo="form.arquivo"
            :extensoes="extensoes"
            :tamanho-maximo-mb="TAMANHO_MAXIMO_MB"
            :titulo="ehApresentacao ? 'Arraste a apresentação para cá' : ehMaterial ? 'Arraste o PDF para cá' : 'Arraste o arquivo para cá'"
            :dica="dicaDoArquivo"
            :arquivo-atual="item?.arquivo_nome ?? ''"
            :detalhe="detalheDoArquivo"
            :desabilitada="form.processing"
            @update:arquivo="escolherArquivo"
            @erro="(mensagem) => form.setError('arquivo', mensagem)"
          />
          <p v-if="form.errors.arquivo" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.arquivo }}</p>
          <p v-if="form.errors.total_paginas" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.total_paginas }}</p>
        </section>

        <p v-if="ehVideo && !editando" class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600 dark:bg-slate-900/40 dark:text-slate-300">
          O vídeo é escolhido na biblioteca depois que o item for criado.
        </p>

        <section v-if="ehProva && !somenteLeitura" class="space-y-3">
          <div v-if="!editando" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label for="item-nota-minima" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">Nota mínima (0 a 100)</label>
              <TextInput id="item-nota-minima" v-model="form.nota_minima" type="number" min="0" max="100" class="w-full" />
              <p v-if="form.errors.nota_minima" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.nota_minima }}</p>
            </div>
            <div>
              <label for="item-max-tentativas" class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">Máximo de tentativas</label>
              <TextInput id="item-max-tentativas" v-model="form.max_tentativas" type="number" min="1" max="20" class="w-full" />
              <p v-if="form.errors.max_tentativas" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.max_tentativas }}</p>
            </div>
          </div>
          <p class="text-xs text-slate-500 dark:text-slate-400">
            A prova é sempre obrigatória. As questões e a configuração ficam na aba Provas{{ editando ? '' : ', depois que o item for criado' }}.
          </p>
        </section>

        <!-- Regras do item (a prova e sempre obrigatoria e nao tem tempo de leitura). -->
        <section v-if="!ehProva && !somenteLeitura" class="space-y-2">
          <p class="text-sm font-medium text-slate-700 dark:text-slate-200">Regras</p>
          <ToggleField
            v-if="ehMaterial"
            v-model="form.exige_tempo_leitura"
            :icon="ClockIcon"
            :label="`Exigir tempo mínimo de leitura (${rotuloDoTempo})`"
            description="Vale só para este material. Use em aulas; desligue em material complementar."
          />
          <ToggleField
            v-model="form.obrigatorio"
            :icon="FlagIcon"
            label="Obrigatório para concluir a pasta"
            description="Desligado, o item fica como material opcional da pasta."
          />
          <p v-if="form.errors.exige_tempo_leitura" class="text-sm text-red-600 dark:text-red-400">{{ form.errors.exige_tempo_leitura }}</p>
        </section>

        <!-- Agenda: o dia do item, contado do inicio das aulas de cada turma. -->
        <section class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
          <div class="mb-3 flex items-start gap-3">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-blue-500/15 text-blue-600 dark:text-blue-400">
              <CalendarDaysIcon class="h-5 w-5" aria-hidden="true" />
            </span>
            <div class="min-w-0 flex-1">
              <p class="text-sm font-semibold text-slate-900 dark:text-white">Dia no cronograma <span class="font-normal text-slate-500 dark:text-slate-400">(opcional)</span></p>
              <p class="text-xs text-slate-500 dark:text-slate-400">
                {{ dicaDaAgenda }} O Dia 1 é o primeiro dia de aula de cada turma: cada uma ganha a data a partir do próprio início.
              </p>
            </div>
            <button
              v-if="form.agenda_dia !== '' || form.agenda_dia_fim !== ''"
              type="button"
              class="shrink-0 rounded-md px-2 py-1 text-xs font-medium text-slate-500 hover:bg-slate-100 hover:text-red-600 dark:text-slate-400 dark:hover:bg-slate-700 dark:hover:text-red-400"
              @click="limparAgenda"
            >
              Limpar dia
            </button>
          </div>

          <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div>
              <label class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">Dia</label>
              <TextInput v-model="form.agenda_dia" type="number" min="1" max="3650" placeholder="Ex.: 1" />
            </div>
            <div>
              <label class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">Horário</label>
              <TextInput v-model="form.agenda_hora" type="time" />
            </div>
            <div>
              <label class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">Até o dia <span class="font-normal text-slate-500 dark:text-slate-400">(opcional)</span></label>
              <TextInput v-model="form.agenda_dia_fim" type="number" min="1" max="3650" />
            </div>
            <div>
              <label class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-200">Horário</label>
              <TextInput v-model="form.agenda_hora_fim" type="time" />
            </div>
          </div>
          <p v-for="campo in ['agenda_dia', 'agenda_hora', 'agenda_dia_fim', 'agenda_hora_fim']" v-show="form.errors[campo]" :key="campo" class="mt-1 text-sm text-red-600 dark:text-red-400">
            {{ form.errors[campo] }}
          </p>

          <!-- Conferencia: a data que o dia virou em cada turma (gravada no cronograma). -->
          <div v-if="item && turmas.length" class="mt-4 rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-900/40">
            <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Nas turmas</p>
            <ul class="space-y-0.5 text-sm text-slate-700 dark:text-slate-300">
              <li v-for="turma in datasPorTurma" :key="turma.id" class="flex flex-wrap items-baseline gap-x-2">
                <span class="font-medium">{{ turma.nome }}:</span>
                <span>{{ turma.texto }}</span>
                <span v-if="turma.ajustada" class="text-xs text-amber-600 dark:text-amber-400">ajustada só nesta turma, na Gestão</span>
              </li>
            </ul>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Ao salvar, as turmas que seguem o conteúdo recebem a data nova.</p>
          </div>
        </section>
      </div>

      <div class="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white px-5 py-3 dark:border-slate-700 dark:bg-gray-800 sm:px-6">
        <Button type="button" variant="outline" @click="emit('fechar')">Cancelar</Button>
        <Button type="submit" :loading="form.processing" :disabled="lendoPdf">Salvar</Button>
      </div>
    </form>
  </Modal>
</template>
