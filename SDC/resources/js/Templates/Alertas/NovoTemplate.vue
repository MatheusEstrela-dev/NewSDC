<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { ExclamationTriangleIcon } from '@heroicons/vue/24/outline';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import { analisarSms, capacidadeSms, semAcentos } from '@/Composables/useContadorSms';
import { formatarArea, formatarVigencia } from '@/Composables/useFormatoAlerta';
import { useToast } from '@/Composables/useToast';
import { moduleIcon } from '@/Support/moduleIcons';
import AreaDoAlerta from './Partials/AreaDoAlerta.vue';
import ClassificacaoDoAlerta from './Partials/ClassificacaoDoAlerta.vue';
import MensagemDoAlerta from './Partials/MensagemDoAlerta.vue';
import ResumoDoDisparo from './Partials/ResumoDoDisparo.vue';

const props = defineProps({
  canais: { type: Array, required: true },
  dominios: { type: Object, required: true },
  niveisRotulo: { type: Object, default: () => ({}) },
  modelosMensagem: { type: Object, default: () => ({}) },
  limiteMb: { type: Number, default: 20 },
  bbox: { type: Object, default: null },
  disparoHabilitado: { type: Boolean, default: false },
});

const { show: toast } = useToast();

const area = ref(null);
const sugestao = ref('');

// useForm e nao reactive: traz errors e processing do Inertia, e o v-model dos
// Partials funciona igual sobre ele.
const formulario = useForm({
  // File recebido do Partial da area: e ele que sobe no salvamento. O servidor
  // recalcula a area a partir do arquivo, nunca da previa que a tela mostrou.
  arquivo: null,
  dominio: Object.keys(props.dominios)[0] ?? 'geologico',
  nivel: 'moderado',
  // Padrao dos boletins: vale de agora ate as 10h do dia seguinte.
  inicio: paraInputLocal(new Date()),
  fim: paraInputLocal(amanhaAs(10)),
  canais: ['sms'],
  severidade: 'extrema',
  mensagem: '',
});

const corDoDominio = computed(() => props.dominios[formulario.dominio]?.cor ?? '#dc2626');

/* ---------------------------------------------------------------- mensagem */

const textoPadrao = computed(() => (props.modelosMensagem[formulario.dominio] ?? '')
  .replace('{nivel}', props.niveisRotulo[formulario.nivel] ?? formulario.nivel));

formulario.mensagem = textoPadrao.value;

// Troca de tipo ou nivel reescreve a mensagem SO se o operador nao mexeu
// nela. Texto editado a mao nao se perde por causa de um select.
watch(textoPadrao, (novo, anterior) => {
  if (formulario.mensagem === anterior) {
    formulario.mensagem = novo;
  }
});

function restaurarMensagem() {
  formulario.mensagem = textoPadrao.value;
}

/*
 * Limites por canal, numa fonte so: o contador da tela e as pendencias leem
 * daqui. So conta estouro de canal MARCADO, como o SalvarAlertaRequest faz;
 * os defaults (1 SMS, 1000 caracteres) sao os mesmos do servidor.
 */
const limites = computed(() => {
  const canalSms = props.canais.find((c) => c.chave === 'sms');
  const canalDca = props.canais.find((c) => c.chave === 'dca');
  const sms = analisarSms(formulario.mensagem);
  const maximoSms = Number(canalSms?.max_segmentos ?? 1);
  const maximoDca = Number(canalDca?.max_caracteres ?? 1000);
  // Mesma contagem do servidor (unidades UTF-16), que e o que .length devolve.
  const tamanho = formulario.mensagem.length;

  return {
    sms: {
      ...sms,
      maximo: maximoSms,
      capacidade: capacidadeSms(sms.codificacao, maximoSms),
      estourou: formulario.canais.includes('sms') && sms.segmentos > maximoSms,
    },
    dca: {
      tamanho,
      maximo: maximoDca,
      estourou: formulario.canais.includes('dca') && tamanho > maximoDca,
    },
  };
});

/* ------------------------------------------------------------------- area */

/*
 * O nivel hoje so existe no NOME do arquivo ("ALERTA-RISCO-GEOLOGICO-MODERADO"):
 * o KML do ArcGIS nao traz atributo de nivel. A sugestao poupa o select, mas
 * fica escrita na tela -- ja houve arquivo "ALTO" com documento "Moderado".
 */
function aoCarregarArea({ area: nova, nomeArquivo, arquivo }) {
  area.value = nova;
  formulario.arquivo = nova ? arquivo : null;
  formulario.clearErrors('arquivo');

  if (!nova) {
    sugestao.value = '';
    return;
  }

  const nome = semAcentos(`${nomeArquivo} ${nova.nome_documento ?? ''}`).toUpperCase();

  const dominio = /GEOLOG/.test(nome) ? 'geologico'
    : /HIDRO/.test(nome) ? 'hidro'
      : /METEOR/.test(nome) ? 'meteorologico' : null;

  const nivel = /MUITO[\s_-]*ALTO/.test(nome) ? 'muito_alto'
    : /\bALTO\b|-ALTO|ALTO-/.test(nome) ? 'alto'
      : /MODERADO/.test(nome) ? 'moderado'
        : /BAIXO/.test(nome) ? 'baixo' : null;

  if (dominio && props.dominios[dominio]) {
    formulario.dominio = dominio;
  }

  if (nivel) {
    formulario.nivel = nivel;
  }

  sugestao.value = (dominio || nivel) ? nomeArquivo : '';
}

/* ----------------------------------------------------------------- resumo */

// "YYYY-MM-DDTHH:mm" no mesmo fuso compara certo como texto.
const vigenciaInvalida = computed(() => Boolean(formulario.inicio && formulario.fim && formulario.fim <= formulario.inicio));

const linhasDoResumo = computed(() => {
  const rotuloDominio = props.dominios[formulario.dominio]?.rotulo ?? formulario.dominio;
  const rotuloNivel = props.niveisRotulo[formulario.nivel] ?? formulario.nivel;
  const canais = props.canais
    .filter((c) => formulario.canais.includes(c.chave))
    .map((c) => c.rotulo)
    .join(' + ');

  return [
    { rotulo: 'Tipo e nível', valor: `${rotuloDominio} · ${rotuloNivel}` },
    {
      rotulo: 'Área',
      valor: area.value
        ? `${area.value.feicoes.length} polígono(s) · ${formatarArea(area.value.area_total_km2)}`
        : '-',
    },
    { rotulo: 'Municípios', valor: area.value?.total_municipios ?? '-' },
    { rotulo: 'Vigência', valor: formatarVigencia(formulario.inicio, formulario.fim) },
    { rotulo: 'Canais', valor: canais || '-' },
  ];
});

const pendencias = computed(() => {
  const lista = [];

  if (!area.value) {
    lista.push('Suba o arquivo da área.');
  } else if (area.value.total_municipios === 0) {
    lista.push('Nenhum município dentro da área: confira o arquivo.');
  }

  if (formulario.canais.length === 0) {
    lista.push('Escolha ao menos um canal.');
  }

  if (!formulario.mensagem.trim()) {
    lista.push('Escreva a mensagem.');
  }

  if (limites.value.sms.estourou) {
    lista.push('A mensagem passa do limite do SMS.');
  }

  if (limites.value.dca.estourou) {
    lista.push('A mensagem passa do limite do DCA.');
  }

  if (vigenciaInvalida.value) {
    lista.push('Vigência inválida.');
  }

  return lista;
});

const podeDisparar = computed(() => props.disparoHabilitado && pendencias.value.length === 0);

// Rascunho pode ficar incompleto no que o servidor aceita; o minimo e ter a
// area. O resto o SalvarAlertaRequest valida e devolve no campo certo.
const podeSalvar = computed(() => Boolean(formulario.arquivo) && !formulario.processing && !vigenciaInvalida.value);

// Campos que mostram o proprio erro do servidor; o resto vai para o resumo.
const CAMPOS_COM_ERRO_PROPRIO = [
  'arquivo', 'dominio', 'nivel', 'vigencia_inicio', 'vigencia_fim', 'mensagem', 'canais', 'severidade_dca',
];

const errosSemCampo = computed(() => Object.entries(formulario.errors)
  .filter(([campo]) => !CAMPOS_COM_ERRO_PROPRIO.includes(campo) && !campo.startsWith('canais.'))
  .map(([, mensagem]) => mensagem));

function salvarRascunho() {
  formulario
    .transform((dados) => ({
      arquivo: dados.arquivo,
      dominio: dados.dominio,
      nivel: dados.nivel,
      canais: dados.canais,
      severidade_dca: dados.canais.includes('dca') ? dados.severidade : null,
      mensagem: dados.mensagem,
      vigencia_inicio: dados.inicio,
      vigencia_fim: dados.fim,
    }))
    .post(route('alertas.store'), {
      // Obrigatorio: sem multipart o File vira {} e o servidor responde
      // "Selecione o arquivo da area" sem o operador entender por que.
      forceFormData: true,
      preserveScroll: true,
      // No celular o erro pode estar no passo 1, telas acima do botao.
      onError: () => toast('O rascunho não foi salvo: confira os campos marcados.', 'error'),
    });
}

function amanhaAs(hora) {
  const d = new Date();
  d.setDate(d.getDate() + 1);
  d.setHours(hora, 0, 0, 0);

  return d;
}

// datetime-local quer "YYYY-MM-DDTHH:mm" no fuso LOCAL; toISOString daria UTC.
function paraInputLocal(data) {
  const p = (n) => String(n).padStart(2, '0');

  return `${data.getFullYear()}-${p(data.getMonth() + 1)}-${p(data.getDate())}T${p(data.getHours())}:${p(data.getMinutes())}`;
}
</script>

<template>
  <div class="w-full pb-8">
    <PageHeader
      title="Novo alerta"
      description="Suba a área de risco, confira os municípios atingidos e escreva a mensagem para cada canal."
      :icon="ExclamationTriangleIcon"
      :icon-image="moduleIcon('alertas') ?? ''"
      variant="gradient"
    />

    <!--
      Duas colunas so a partir de xl: em lg a sidebar fixa (280px) deixa ~680px
      de conteudo, e a coluna da direita ficaria estreita demais para a grade
      2x2 de classificacao e vigencia. Abaixo de xl tudo empilha na ordem dos
      passos, e o resumo com as acoes fecha a pagina.
    -->
    <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-2">
      <div class="min-w-0">
        <AreaDoAlerta
          :bbox="bbox"
          :limite-mb="limiteMb"
          :cor="corDoDominio"
          :erro-servidor="formulario.errors.arquivo ?? ''"
          @carregada="aoCarregarArea"
        />
      </div>

      <div class="min-w-0 space-y-6">
        <ClassificacaoDoAlerta
          v-model:dominio="formulario.dominio"
          v-model:nivel="formulario.nivel"
          v-model:inicio="formulario.inicio"
          v-model:fim="formulario.fim"
          :dominios="dominios"
          :niveis-rotulo="niveisRotulo"
          :sugestao="sugestao"
          :erros="formulario.errors"
          :vigencia-invalida="vigenciaInvalida"
        />

        <MensagemDoAlerta
          v-model:selecionados="formulario.canais"
          v-model:mensagem="formulario.mensagem"
          v-model:severidade="formulario.severidade"
          :canais="canais"
          :limites="limites"
          :mensagem-eh-padrao="formulario.mensagem === textoPadrao"
          :erros="formulario.errors"
          @restaurar="restaurarMensagem"
        />

        <ResumoDoDisparo
          :linhas="linhasDoResumo"
          :pendencias="pendencias"
          :erros-sem-campo="errosSemCampo"
          :pode-salvar="podeSalvar"
          :pode-disparar="podeDisparar"
          :processando="formulario.processing"
          :disparo-habilitado="disparoHabilitado"
          @salvar="salvarRascunho"
        />
      </div>
    </div>
  </div>
</template>
