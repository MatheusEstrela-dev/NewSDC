<template>
  <div v-if="dados" class="space-y-4">
    <PaeAviso v-if="dados.legado_sem_triagem && !dados.decisao_vigente" tom="info">
      Protocolo anterior à triagem: dispensa a admissão e pode receber analista direto.
    </PaeAviso>
    <PaeAviso v-if="dados.admissao_herdada_de" tom="info">
      Esta versão continua o processo aberto na versão {{ dados.admissao_herdada_de }}: não volta à triagem, e vale o que foi decidido lá sobre a admissão.
    </PaeAviso>
    <PaeAviso v-if="dados.correcao_vencida" tom="erro">
      Prazo de correção transitória vencido. A CEDEC deve avaliar o caso; não há reprovação automática.
    </PaeAviso>

    <PaeAviso v-if="dados.impedimentos.length" tom="aviso">
      <p class="font-semibold">Para admitir, falta:</p>
      <PaeImpedimentos class="mt-2" :impedimentos="dados.impedimentos" :protocolo-id="protocoloId" />
    </PaeAviso>
    <PaeAviso v-else-if="dados.aviso && !dados.pode_decidir" tom="info">{{ dados.aviso }}</PaeAviso>

    <dl class="modal-serie-cartao divide-y divide-slate-200 rounded-xl px-4 dark:divide-slate-700/60">
      <div v-for="linha in triagem" :key="linha.rotulo" class="flex items-center justify-between gap-4 py-3">
        <div class="min-w-0">
          <dt class="text-xs modal-serie-apoio">{{ linha.rotulo }}</dt>
          <dd class="mt-0.5 break-words text-sm modal-serie-valor">{{ linha.valor }}</dd>
        </div>
        <Link :href="linha.href" :aria-label="`Abrir ${linha.rotulo}`" class="flex-shrink-0 text-sm font-semibold text-blue-700 hover:underline dark:text-blue-300">Abrir</Link>
      </div>
    </dl>

    <form v-if="dados.pode_decidir" novalidate class="modal-serie-cartao space-y-4 rounded-xl p-4" @submit.prevent="decidir">
      <fieldset>
        <legend class="font-semibold modal-serie-titulo">Decisão da CEDEC</legend>
        <div class="mt-3 flex flex-col overflow-hidden rounded-lg border border-slate-300 dark:border-slate-600 sm:flex-row">
          <label
            v-for="(opcao, tipo) in RESULTADOS"
            :key="tipo"
            class="flex-1 cursor-pointer px-3 py-2 text-center text-sm font-medium focus-within:ring-2 focus-within:ring-inset focus-within:ring-blue-400"
            :class="decisao.tipo === tipo ? opcao.cor : 'bg-white text-slate-600 hover:bg-slate-50 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800'"
          >
            <input v-model="decisao.tipo" type="radio" name="decisao" :value="tipo" class="sr-only">{{ opcao.rotulo }}
          </label>
        </div>
      </fieldset>

      <FormSelectBusca v-if="admitindo && aptos.length" v-model="decisao.analista_id" label="Analista responsável" :options="aptos" placeholder="Definir depois" :error="decisao.errors.analista_id" />

      <fieldset v-if="decisao.tipo === 'reprovado_sumariamente'" class="space-y-2">
        <legend class="text-sm font-medium modal-serie-valor">Fundamentos legais</legend>
        <label v-for="(rotulo, artigo) in dados.fundamentos_disponiveis" :key="artigo" class="flex items-start gap-2 text-sm modal-serie-valor">
          <input v-model="decisao.fundamentos" type="checkbox" :value="Number(artigo)" class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500 dark:border-slate-600 dark:bg-slate-900">
          <span>Art. {{ artigo }} — {{ rotulo }}</span>
        </label>
        <p v-if="decisao.errors.fundamentos" class="text-xs text-red-700 dark:text-red-300">{{ decisao.errors.fundamentos }}</p>
      </fieldset>

      <div v-if="decisao.tipo === 'correcao_solicitada'" class="space-y-3">
        <label class="flex items-start gap-2 text-sm modal-serie-valor">
          <input v-model="decisao.transitorio_confirmado" type="checkbox" class="mt-0.5 rounded border-slate-300 text-blue-600 focus:ring-blue-500 dark:border-slate-600 dark:bg-slate-900">
          <span>Confirmo, com documento, que o PAE foi submetido antes da publicação da resolução</span>
        </label>
        <p v-if="decisao.errors.transitorio_confirmado" class="text-xs text-red-700 dark:text-red-300">{{ decisao.errors.transitorio_confirmado }}</p>
        <div class="grid gap-3 sm:grid-cols-3">
          <FormField v-model="decisao.submetido_em" type="date" label="Submetido em" required :error="decisao.errors.submetido_em" />
          <FormField v-model="decisao.notificado_em" type="date" label="Notificado em" required :error="decisao.errors.notificado_em" />
          <FormField v-model="decisao.num_sei" label="Número SEI" required :maxlength="100" :error="decisao.errors.num_sei" />
        </div>
      </div>

      <FormTextarea v-model="decisao.fundamentacao" :label="admitindo ? 'Observação (opcional)' : 'Fundamentação'" :required="!admitindo" :rows="admitindo ? 2 : 3" :maxlength="10000" :error="decisao.errors.fundamentacao" />

      <p v-if="erroGeral" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ erroGeral }}</p>
      <div class="flex justify-end">
        <Button type="submit" class="w-full sm:w-auto" :variant="RESULTADOS[decisao.tipo].variante" :loading="decisao.processing" :disabled="admitindo && dados.impedimentos.length > 0">
          {{ admitindo && decisao.analista_id ? 'Admitir e atribuir' : RESULTADOS[decisao.tipo].rotulo }}
        </Button>
      </div>
    </form>

    <section v-if="dados.decisoes?.length" class="modal-serie-cartao rounded-xl p-4">
      <h4 class="font-semibold modal-serie-titulo">Histórico de decisões</h4>
      <ol class="mt-3 space-y-3">
        <li v-for="registro in dados.decisoes" :key="registro.id" class="rounded-lg border border-slate-300 p-3 text-sm modal-serie-valor dark:border-slate-600/40">
          <strong>{{ ROTULO_DA_DECISAO[registro.tipo] ?? registro.tipo }}</strong>
          <p v-if="registro.fundamentacao" class="mt-1">{{ registro.fundamentacao }}</p>
          <p v-if="registro.fundamentos?.length" class="mt-1 text-xs modal-serie-apoio">Artigos: {{ registro.fundamentos.join(', ') }}</p>
          <p v-if="registro.prazo_correcao_em" class="mt-1 text-xs modal-serie-apoio">Prazo de correção: {{ formatarDia(registro.prazo_correcao_em) }}</p>
          <p class="mt-1 text-xs modal-serie-apoio">{{ registro.decisor?.name || 'CEDEC' }} · {{ formatDateTime(registro.decidido_em) }}</p>
        </li>
      </ol>
    </section>
  </div>
</template>

<script setup>
/**
 * Decisao da CEDEC sobre a triagem. Admitir e so confirmar, ja com o analista se ele
 * estiver definido; pedir correcao ou reprovar exige o motivo. O que se preenche fica na
 * pasta do protocolo: aqui aparece em resumo, com o atalho.
 */
import { computed, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import Button from '@/Components/Atoms/Button/Button.vue';
import FormField from '@/Components/Molecules/Form/FormField.vue';
import FormSelectBusca from '@/Components/Molecules/Form/FormSelectBusca.vue';
import FormTextarea from '@/Components/Molecules/Form/FormTextarea.vue';
import PaeAviso from '@/Components/Molecules/Pae/PaeAviso.vue';
import PaeImpedimentos from '@/Components/Molecules/Pae/PaeImpedimentos.vue';
import { formatarDia } from '@/Support/dataLocal';
import { formatDateTime } from '@/utils/dateFormatter';
import { novoUuid } from '@/utils/paeTela';

const props = defineProps({
  protocoloId: { type: Number, default: null },
  admissibilidade: { type: Object, default: null },
  // [{ value, label, apto }]; vazio para quem nao atribui.
  analistas: { type: Array, default: () => [] },
});
const emit = defineEmits(['atualizado', 'pendente']);

// Classes literais: o Tailwind so enxerga o que esta escrito por extenso.
const RESULTADOS = {
  admitido: { rotulo: 'Admitir', variante: 'primary', cor: 'bg-blue-600 text-white' },
  correcao_solicitada: { rotulo: 'Pedir correção', variante: 'warning', cor: 'bg-amber-700 text-white' },
  reprovado_sumariamente: { rotulo: 'Reprovar', variante: 'danger', cor: 'bg-red-600 text-white' },
};
const CAMPOS_DO_RESULTADO = {
  admitido: ['analista_id'],
  correcao_solicitada: ['transitorio_confirmado', 'submetido_em', 'notificado_em', 'num_sei'],
  reprovado_sumariamente: ['fundamentos'],
};
const ROTULO_DA_DECISAO = { admitido: 'Admitido', correcao_solicitada: 'Correção solicitada', reprovado_sumariamente: 'Reprovado sumariamente' };

const dados = computed(() => props.admissibilidade);
const aptos = computed(() => props.analistas.filter((analista) => analista.apto));
const decisao = useForm({
  tipo: 'admitido', analista_id: '', fundamentacao: '', fundamentos: [], transitorio_confirmado: false,
  submetido_em: '', notificado_em: '', num_sei: '', chave_idempotencia: novoUuid(),
});
const admitindo = computed(() => decisao.tipo === 'admitido');
const erroGeral = computed(() => decisao.errors.triagem || decisao.errors.protocolo || decisao.errors.status);

const triagem = computed(() => {
  const { identificacao, municipios, anexo_j: anexoJ, legado_sem_triagem: dispensado } = dados.value;
  const informacoes = route('pae.protocolo.informacoes', props.protocoloId);
  const zonas = ({ na_zas: zas, na_zss: zss }) => [zas && 'ZAS', zss && 'ZSS'].filter(Boolean).join(' e ');
  return [
    { rotulo: 'Informações básicas', href: informacoes, valor: [identificacao.empreendedor_nome, identificacao.barragem_nome, identificacao.municipio_nome].filter(Boolean).join(' · ') || 'Não preenchidas' },
    { rotulo: 'Municípios da ZAS e da ZSS', href: informacoes, valor: municipios.map((municipio) => `${municipio.nome} (${zonas(municipio)})`).join(', ') || 'Nenhum informado' },
    ...(anexoJ && !dispensado ? [{
      rotulo: 'Documentos exigidos (Anexo J)',
      href: route('pae.protocolo.checklist.show', { paeProtocolo: props.protocoloId, pasta: anexoJ.slug }),
      valor: `${anexoJ.respondidos} de ${anexoJ.total} respondidos${anexoJ.pendencias ? ` · ${anexoJ.pendencias} pendência(s)` : ''}`,
    }] : []),
  ];
});

watch(() => decisao.fundamentacao.trim() !== '' || !!decisao.analista_id, (pendente) => emit('pendente', pendente));

function decidir() {
  // So segue o que pertence ao resultado escolhido: trocar de ideia nao arrasta campo escondido.
  decisao.transform(({ tipo, fundamentacao, chave_idempotencia, ...form }) => ({
    tipo,
    fundamentacao,
    chave_idempotencia,
    ...Object.fromEntries(CAMPOS_DO_RESULTADO[tipo].map((campo) => [campo, form[campo]])),
  })).post(route('pae.protocolo.admissibilidade.decidir', props.protocoloId), {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      decisao.defaults('chave_idempotencia', novoUuid()).reset();
      emit('atualizado');
    },
  });
}
</script>
