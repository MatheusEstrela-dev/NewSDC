<script setup>
/**
 * "Importar de PDF ou Word": o servidor le o arquivo (LeitorDeQuestoes) e devolve as questoes
 * montadas, com a correta tirada do gabarito; o professor confere cada uma e grava todas de uma
 * vez. O comentario do gabarito aparece so para conferir: nao e gravado.
 */
import { computed, ref, watch } from 'vue';
import { DocumentArrowUpIcon } from '@heroicons/vue/24/outline';
import Modal from '@/Components/Modal.vue';
import ModalHeader from '@/Components/Molecules/Modal/ModalHeader.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import ArquivoArrastaSolta from '@/Components/Molecules/Upload/ArquivoArrastaSolta.vue';
import QuestaoCampos from '@/Components/Organisms/Treinamento/Professor/QuestaoCampos.vue';
import { mensagensDeErro, useProvaApi } from '@/Composables/treinamento/useProvaApi';
import { corpoDo, problemasDo, rascunhoDe } from '@/Composables/treinamento/questaoRascunho';

// Os mesmos tetos do servidor (ImportarQuestoesController e SalvarQuestoesEmLoteRequest).
const TAMANHO_MAXIMO_MB = 20;
const MAX_POR_IMPORTACAO = 100;

const props = defineProps({
  show: { type: Boolean, default: false },
  treinamentoId: { type: Number, required: true },
  provaId: { type: Number, required: true },
});
const emit = defineEmits(['fechar', 'importadas']);

const api = useProvaApi(props.treinamentoId);

const arquivo = ref(null);
const lendo = ref(false);
const salvando = ref(false);
// { rascunho, avisos (da leitura), comentario (do gabarito) }
const questoes = ref([]);
const avisos = ref([]);
const erros = ref([]);
// chave do rascunho -> mensagens do servidor para aquela questao.
const errosDaQuestao = ref({});
// Quantas vieram do arquivo: com todas tiradas, a previa avisa em vez de ficar vazia.
const lidas = ref(0);
// Cada leitura ganha um numero: a resposta de uma leitura antiga (modal fechado e reaberto no meio)
// e descartada, senao preencheria a previa de um arquivo que nao esta mais na tela.
let leitura = 0;

function recomecar() {
  leitura += 1;
  lendo.value = false;
  lidas.value = 0;
  arquivo.value = null;
  questoes.value = [];
  avisos.value = [];
  erros.value = [];
  errosDaQuestao.value = {};
}

watch(() => props.show, (aberto) => { if (aberto) recomecar(); });

// Aviso da leitura (marca que difere do gabarito, questao lida pela metade) vale ate o professor
// mexer na questao; problema (falta a correta, texto vazio) bloqueia o envio.
const avisosDaLeitura = (questao) => (JSON.stringify(corpoDo(questao.rascunho)) === questao.original ? questao.avisos : []);

function situacao(questao) {
  if (problemasDo(questao.rascunho).length || errosDaQuestao.value[questao.rascunho.chave]) return 'ajustar';
  return avisosDaLeitura(questao).length ? 'conferir' : 'pronta';
}

const SELO = {
  ajustar: { variant: 'warning', texto: 'Ajustar' },
  conferir: { variant: 'info', texto: 'Conferir' },
  pronta: { variant: 'success', texto: 'Pronta' },
};

const pendentes = computed(() => questoes.value.filter((questao) => problemasDo(questao.rascunho).length > 0).length);
const paraConferir = computed(() => questoes.value.filter((questao) => situacao(questao) === 'conferir').length);
const excedeu = computed(() => questoes.value.length > MAX_POR_IMPORTACAO);
const podeAdicionar = computed(() => questoes.value.length > 0 && pendentes.value === 0 && !excedeu.value);
// Arquivo lido ou previa em conferencia ainda nao gravados: Esc e clique fora pedem confirmacao (Modal).
const temAlteracoes = computed(() => arquivo.value !== null || questoes.value.length > 0);

const detalheDoArquivo = computed(() => {
  if (lendo.value) return 'Lendo o arquivo...';
  if (!questoes.value.length) return '';
  return questoes.value.length === 1 ? '1 questão lida' : `${questoes.value.length} questões lidas`;
});

const rotuloDoBotao = computed(() => {
  const total = questoes.value.length;
  return total === 1 ? 'Adicionar 1 questão' : `Adicionar ${total} questões`;
});

async function ler(escolhido) {
  recomecar();
  const minha = leitura;
  arquivo.value = escolhido;
  lendo.value = true;
  try {
    const lido = await api.importar(props.provaId, escolhido);
    if (minha !== leitura) return;
    avisos.value = lido.avisos ?? [];
    questoes.value = (lido.questoes ?? []).map((questao) => {
      const rascunho = rascunhoDe(questao);
      return {
        rascunho,
        avisos: questao.avisos ?? [],
        comentario: questao.comentario ?? '',
        original: JSON.stringify(corpoDo(rascunho)),
      };
    });
    lidas.value = questoes.value.length;
  } catch (e) {
    if (minha === leitura) erros.value = mensagensDeErro(e, 'Não foi possível ler o arquivo.');
  } finally {
    if (minha === leitura) lendo.value = false;
  }
}

function trocarArquivo(escolhido) {
  if (escolhido) ler(escolhido);
  else recomecar();
}

function tirar(questao) {
  questoes.value = questoes.value.filter((outra) => outra !== questao);
}

// 422 do lote: `questoes.N.campo` volta para o cartao da questao N (na ordem enviada).
function distribuirErros(e) {
  const porCampo = e?.response?.data?.errors ?? {};
  const daQuestao = {};
  const gerais = [];

  Object.entries(porCampo).forEach(([campo, mensagens]) => {
    const indice = /^questoes\.(\d+)\./.exec(campo)?.[1];
    const questao = indice === undefined ? null : questoes.value[Number(indice)];
    if (questao) (daQuestao[questao.rascunho.chave] ??= []).push(...mensagens);
    else gerais.push(...mensagens);
  });

  errosDaQuestao.value = daQuestao;
  erros.value = Object.keys(porCampo).length ? gerais : mensagensDeErro(e);
}

async function adicionar() {
  if (!podeAdicionar.value || salvando.value) return;

  salvando.value = true;
  erros.value = [];
  errosDaQuestao.value = {};
  try {
    const { criadas } = await api.criarQuestoesEmLote(props.provaId, questoes.value.map((questao) => corpoDo(questao.rascunho)));
    emit('importadas', criadas);
    emit('fechar');
  } catch (e) {
    distribuirErros(e);
  } finally {
    salvando.value = false;
  }
}
</script>

<template>
  <Modal :show="show" max-width="4xl" :alteracoes-pendentes="temAlteracoes" @close="emit('fechar')">
    <form class="flex flex-col" @submit.prevent="adicionar">
      <div class="border-b border-slate-200 px-5 py-4 dark:border-slate-700 sm:px-6">
        <ModalHeader
          title="Importar questões"
          subtitle="Do PDF ou do Word (.docx) da prova"
          :icon="DocumentArrowUpIcon"
          @close="emit('fechar')"
        />
      </div>

      <div class="space-y-5 px-5 py-5 sm:px-6">
        <ArquivoArrastaSolta
          :arquivo="arquivo"
          :extensoes="['pdf', 'docx']"
          :tamanho-maximo-mb="TAMANHO_MAXIMO_MB"
          titulo="Arraste o PDF ou o Word da prova"
          dica="Questões numeradas (Questão 1 ou 1.) e alternativas com letra (a). A correta vem do gabarito, de “Resposta: B” ou de um (X) na alternativa."
          :detalhe="detalheDoArquivo"
          :desabilitada="lendo || salvando"
          @update:arquivo="trocarArquivo"
          @erro="(mensagem) => { erros = [mensagem]; }"
        />

        <ul v-if="erros.length" role="alert" class="space-y-1 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-700 dark:text-red-300">
          <li v-for="(erro, indice) in erros" :key="indice">{{ erro }}</li>
        </ul>

        <ul v-if="avisos.length" class="space-y-1 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
          <li v-for="(aviso, indice) in avisos" :key="indice">{{ aviso }}</li>
        </ul>

        <template v-if="questoes.length">
          <p class="text-sm text-slate-600 dark:text-slate-300">
            Confira cada questão antes de adicionar: o texto e a correta podem ser ajustados aqui.
            O comentário do gabarito aparece só para conferência e não é gravado.
          </p>

          <section
            v-for="(questao, indice) in questoes"
            :key="questao.rascunho.chave"
            class="space-y-3 rounded-xl border p-4"
            :class="situacao(questao) === 'pronta'
              ? 'border-slate-200 dark:border-slate-700'
              : 'border-amber-300 dark:border-amber-500/40'"
            :aria-label="`Questão ${indice + 1}`"
          >
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <p class="text-sm font-semibold text-slate-900 dark:text-white">Questão {{ indice + 1 }}</p>
                <Badge :variant="SELO[situacao(questao)].variant" size="sm">{{ SELO[situacao(questao)].texto }}</Badge>
              </div>
              <Button type="button" size="sm" variant="outline" :disabled="salvando" @click="tirar(questao)">Não importar</Button>
            </div>

            <ul
              v-if="situacao(questao) !== 'pronta'"
              class="space-y-1 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200"
            >
              <li v-for="aviso in avisosDaLeitura(questao)" :key="`l-${aviso}`">Na leitura: {{ aviso }}</li>
              <li v-for="problema in problemasDo(questao.rascunho)" :key="`p-${problema}`">{{ problema }}</li>
              <li v-for="erro in errosDaQuestao[questao.rascunho.chave] ?? []" :key="`e-${erro}`">{{ erro }}</li>
            </ul>

            <QuestaoCampos v-model="questao.rascunho" :prefixo="`importada-${questao.rascunho.chave}`" :linhas="4" />

            <details v-if="questao.comentario" class="rounded-lg bg-slate-50 px-3 py-2 text-sm dark:bg-slate-900/40">
              <summary class="cursor-pointer font-medium text-slate-600 dark:text-slate-300">Comentário do gabarito (não é gravado)</summary>
              <p class="mt-2 whitespace-pre-line text-slate-600 dark:text-slate-400">{{ questao.comentario }}</p>
            </details>
          </section>
        </template>

        <p v-else-if="lidas && !lendo" class="rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600 dark:bg-slate-900/40 dark:text-slate-300">
          Todas as questões lidas foram tiradas da importação. Troque o arquivo ou feche.
        </p>
      </div>

      <div class="sticky bottom-0 flex flex-col gap-2 border-t border-slate-200 bg-white px-5 py-3 dark:border-slate-700 dark:bg-gray-800 sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <p class="text-sm text-slate-500 dark:text-slate-400">
          <template v-if="excedeu">Até {{ MAX_POR_IMPORTACAO }} questões por importação: tire {{ questoes.length - MAX_POR_IMPORTACAO }}.</template>
          <template v-else-if="pendentes">{{ pendentes === 1 ? '1 questão precisa' : `${pendentes} questões precisam` }} de ajuste.</template>
          <template v-else-if="paraConferir">{{ paraConferir === 1 ? '1 questão tem' : `${paraConferir} questões têm` }} aviso da leitura: confira antes de adicionar.</template>
        </p>
        <div class="flex justify-end gap-2">
          <Button type="button" variant="outline" @click="emit('fechar')">Cancelar</Button>
          <Button type="submit" :loading="salvando" :disabled="!podeAdicionar || lendo">{{ questoes.length ? rotuloDoBotao : 'Adicionar questões' }}</Button>
        </div>
      </div>
    </form>
  </Modal>
</template>
