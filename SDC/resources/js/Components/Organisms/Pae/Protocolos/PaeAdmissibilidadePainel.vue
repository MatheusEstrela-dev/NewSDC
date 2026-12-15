<template>
  <div class="space-y-4">
    <template v-if="dados">
      <PaeAviso v-if="dados.legado_sem_triagem && !dados.decisao_vigente" tom="info">
        Protocolo anterior à triagem: dispensa a admissão e pode receber analista direto.
      </PaeAviso>
      <PaeAviso v-if="dados.correcao_vencida" tom="erro">
        Prazo de correção transitória vencido. A CEDEC deve avaliar o caso; não há reprovação automática.
      </PaeAviso>

      <PaeAviso v-if="dados.aviso" tom="info">{{ dados.aviso }}</PaeAviso>
      <PaeAviso v-else-if="dados.impedimentos.length" tom="aviso">
        <p class="font-semibold">Para a CEDEC admitir, falta:</p>
        <ul class="mt-1 list-disc pl-5">
          <li v-for="impedimento in dados.impedimentos" :key="impedimento.mensagem">{{ impedimento.mensagem }}</li>
        </ul>
      </PaeAviso>

      <div v-if="dados.decisao_vigente" class="modal-serie-cartao rounded-xl p-4 text-sm modal-serie-valor">
        Decisão vigente: <strong>{{ rotuloDecisao(dados.decisao_vigente.tipo) }}</strong>
      </div>

      <form class="modal-serie-cartao space-y-4 rounded-xl p-4" @submit.prevent="identificar">
        <h4 class="font-semibold modal-serie-titulo">Identificação do PAE</h4>
        <div class="grid gap-4 sm:grid-cols-2">
          <FormField v-model="identificacao.barragem_nome" label="Barragem" :maxlength="255" :disabled="!podeIdentificar" :error="identificacao.errors.barragem_nome" />
          <FormField v-model="identificacao.empreendedor_nome" label="Empreendedor" :maxlength="255" :disabled="!podeIdentificar" :error="identificacao.errors.empreendedor_nome" />
          <FormSelect v-model="identificacao.municipio_id" label="Município da barragem" :options="opcoesMunicipio" :disabled="!podeIdentificar" :error="identificacao.errors.municipio_id" />
          <FormField v-model="identificacao.coord_pae_nome" label="Coordenador do PAE" :maxlength="255" :disabled="!podeIdentificar" :error="identificacao.errors.coord_pae_nome" />
          <FormField v-model="identificacao.coord_pae_email" class="sm:col-span-2" type="email" label="E-mail do coordenador" hint="As notificações são enviadas para este endereço." :maxlength="255" :disabled="!podeIdentificar" :error="identificacao.errors.coord_pae_email" />
        </div>
        <p v-if="identificacao.errors.protocolo" class="text-sm text-red-700 dark:text-red-300">{{ identificacao.errors.protocolo }}</p>
        <div v-if="podeIdentificar" class="flex justify-end">
          <Button type="submit" size="sm" :loading="identificacao.processing" :disabled="!identificacao.isDirty">Salvar identificação</Button>
        </div>
      </form>

      <section v-if="dados.anexo_j && !dados.legado_sem_triagem" class="modal-serie-cartao flex flex-col gap-3 rounded-xl p-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="min-w-0">
          <h4 class="font-semibold modal-serie-titulo">Documentos exigidos (Anexo J)</h4>
          <p class="mt-1 text-sm modal-serie-apoio">
            {{ dados.anexo_j.respondidos }} de {{ dados.anexo_j.total }} itens respondidos<template v-if="dados.anexo_j.pendencias"> · {{ dados.anexo_j.pendencias }} pendência(s)</template>
          </p>
        </div>
        <Link
          :href="route('pae.protocolo.checklist.show', { paeProtocolo: protocoloId, pasta: dados.anexo_j.slug })"
          class="inline-flex flex-shrink-0 items-center justify-center rounded-lg border border-blue-600 px-3 py-1.5 text-sm font-semibold text-blue-700 hover:bg-blue-50 dark:border-blue-400 dark:text-blue-300 dark:hover:bg-slate-800"
        >Abrir Anexo J</Link>
      </section>

      <form class="space-y-5" @submit.prevent="salvar">
        <section class="modal-serie-cartao rounded-xl p-4">
          <h4 class="font-semibold modal-serie-titulo">Municípios abrangidos pela ZAS e ZSS</h4>
          <p class="mt-1 text-xs modal-serie-apoio">Marque ambas as zonas quando o município integrar as duas áreas.</p>
          <p v-if="podeEditarMunicipiosLegados" class="mt-1 text-xs modal-serie-apoio">Neste protocolo anterior à implantação, esta atualização também cria as pendências oficiais para os eventos já registrados no PAE.</p>

          <div v-if="form.municipios.length" class="mt-3 space-y-2">
            <div v-for="(municipio, indice) in form.municipios" :key="municipio.municipio_id" class="flex flex-wrap items-center gap-3 rounded-lg border border-slate-300 p-2 text-sm modal-serie-valor dark:border-slate-600/40">
              <span class="min-w-0 flex-1">{{ nomeMunicipio(municipio.municipio_id) }}</span>
              <label class="inline-flex items-center gap-1"><input v-model="municipio.na_zas" type="checkbox" :disabled="!podeEditarMunicipios" /> ZAS</label>
              <label class="inline-flex items-center gap-1"><input v-model="municipio.na_zss" type="checkbox" :disabled="!podeEditarMunicipios" /> ZSS</label>
              <button v-if="podeEditarMunicipios" type="button" class="text-red-700 hover:underline dark:text-red-300" @click="form.municipios.splice(indice, 1)">Remover</button>
              <p v-if="form.errors[`municipios.${indice}.na_zas`]" class="w-full text-xs text-red-700 dark:text-red-300">{{ form.errors[`municipios.${indice}.na_zas`] }}</p>
            </div>
          </div>
          <p v-else class="mt-3 text-sm modal-serie-apoio">Nenhum município cadastrado.</p>

          <div v-if="podeEditarMunicipios" class="mt-3 flex flex-wrap gap-2">
            <select v-model="municipioSelecionado" aria-label="Município para adicionar" class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:text-white">
              <option value="">Selecione um município</option>
              <option v-for="municipio in municipiosDisponiveis" :key="municipio.id" :value="municipio.id">{{ municipio.nome }} / {{ municipio.uf }}</option>
            </select>
            <button type="button" class="rounded-lg border border-blue-600 px-3 py-2 text-sm font-medium text-blue-700 disabled:opacity-50 dark:border-blue-400 dark:text-blue-200" :disabled="!municipioSelecionado" @click="adicionarMunicipio">Adicionar</button>
          </div>
          <p v-if="form.errors.municipios" class="mt-2 text-xs text-red-700 dark:text-red-300">{{ form.errors.municipios }}</p>
        </section>

        <p v-if="form.errors.protocolo" class="text-sm text-red-700 dark:text-red-300">{{ form.errors.protocolo }}</p>
        <div v-if="podeEditarMunicipios" class="flex justify-end">
          <Button type="submit" size="sm" :loading="form.processing" :disabled="!form.isDirty">Salvar municípios</Button>
        </div>
      </form>

      <section v-if="dados.pode_decidir" class="modal-serie-cartao rounded-xl p-4">
        <h4 class="font-semibold modal-serie-titulo">Decisão da CEDEC</h4>
        <form class="mt-4 space-y-3" @submit.prevent="decidir">
          <label class="block text-sm modal-serie-valor" for="decisao-tipo">Resultado</label>
          <select id="decisao-tipo" v-model="decisao.tipo" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:text-white">
            <option value="admitido">Admitir</option>
            <option value="correcao_solicitada">Solicitar correção transitória</option>
            <option value="reprovado_sumariamente">Reprovar sumariamente</option>
          </select>

          <div v-if="decisao.tipo === 'reprovado_sumariamente'" class="space-y-2 rounded-lg border border-slate-300 p-3 dark:border-slate-600/40">
            <p class="text-sm modal-serie-valor">Fundamentos legais</p>
            <label v-for="(rotulo, artigo) in dados.fundamentos_disponiveis" :key="artigo" class="flex items-start gap-2 text-sm modal-serie-valor">
              <input v-model="decisao.fundamentos" type="checkbox" :value="Number(artigo)" />
              <span>Art. {{ artigo }} — {{ rotulo }}</span>
            </label>
            <p v-if="decisao.errors.fundamentos" class="text-xs text-red-700 dark:text-red-300">{{ decisao.errors.fundamentos }}</p>
          </div>

          <div v-if="decisao.tipo === 'correcao_solicitada'" class="space-y-3 rounded-lg border border-slate-300 p-3 dark:border-slate-600/40">
            <p class="text-xs modal-serie-apoio">Use esta opção apenas quando a CEDEC confirmar documentalmente que o PAE foi submetido antes da publicação da resolução.</p>
            <label class="flex items-start gap-2 text-sm modal-serie-valor">
              <input v-model="decisao.transitorio_confirmado" type="checkbox" />
              <span>Confirmo a submissão anterior à publicação oficial</span>
            </label>
            <label class="block text-sm modal-serie-valor">Data comprovada da submissão
              <input v-model="decisao.submetido_em" type="date" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:text-white" />
            </label>
            <label class="block text-sm modal-serie-valor">Data da notificação da correção
              <input v-model="decisao.notificado_em" type="date" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:text-white" />
            </label>
            <label class="block text-sm modal-serie-valor">Número SEI da comprovação
              <input v-model="decisao.num_sei" type="text" maxlength="100" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:text-white" />
            </label>
            <p v-for="campo in ['transitorio_confirmado', 'submetido_em', 'notificado_em', 'num_sei']" :key="campo" v-show="decisao.errors[campo]" class="text-xs text-red-700 dark:text-red-300">{{ decisao.errors[campo] }}</p>
          </div>

          <label class="block text-sm modal-serie-valor">Fundamentação da decisão
            <textarea v-model="decisao.fundamentacao" rows="3" class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-600 dark:bg-slate-900 dark:text-white" />
          </label>
          <p v-if="decisao.errors.fundamentacao" class="text-xs text-red-700 dark:text-red-300">{{ decisao.errors.fundamentacao }}</p>
          <p v-if="decisao.errors.triagem || decisao.errors.protocolo" class="text-xs text-red-700 dark:text-red-300">{{ decisao.errors.triagem || decisao.errors.protocolo }}</p>
          <button type="submit" :disabled="decisao.processing" class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">
            {{ decisao.processing ? 'Registrando...' : 'Registrar decisão' }}
          </button>
        </form>
      </section>

      <section v-if="dados.decisoes?.length" class="modal-serie-cartao rounded-xl p-4">
        <h4 class="font-semibold modal-serie-titulo">Histórico de decisões</h4>
        <ol class="mt-3 space-y-3">
          <li v-for="registro in dados.decisoes" :key="registro.id" class="rounded-lg border border-slate-300 p-3 dark:border-slate-600/40 text-sm modal-serie-valor">
            <strong>{{ rotuloDecisao(registro.tipo) }}</strong>
            <p class="mt-1">{{ registro.fundamentacao }}</p>
            <p v-if="registro.fundamentos?.length" class="mt-1 text-xs modal-serie-apoio">Artigos: {{ registro.fundamentos.join(', ') }}</p>
            <p v-if="registro.prazo_correcao_em" class="mt-1 text-xs modal-serie-apoio">Prazo de correção: {{ formatarDia(registro.prazo_correcao_em) }}</p>
            <p class="mt-1 text-xs modal-serie-apoio">{{ registro.decisor?.name || 'CEDEC' }} · {{ formatDateTime(registro.decidido_em) }}</p>
          </li>
        </ol>
      </section>
    </template>
  </div>
</template>

<script setup>
/**
 * Triagem do protocolo: identificacao do PAE, municipios da ZAS/ZSS e decisao da
 * CEDEC. Os documentos do Anexo J sao respondidos na propria pasta do checklist.
 */
import { computed, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import Button from '@/Components/Atoms/Button/Button.vue';
import FormField from '@/Components/Molecules/Form/FormField.vue';
import FormSelect from '@/Components/Molecules/Form/FormSelect.vue';
import PaeAviso from '@/Components/Molecules/Pae/PaeAviso.vue';
import { formatarDia } from '@/Support/dataLocal';
import { formatDateTime } from '@/utils/dateFormatter';
import { novoUuid } from '@/utils/paeTela';

const props = defineProps({
  protocoloId: { type: Number, default: null },
  canEdit: { type: Boolean, default: false },
  admissibilidade: { type: Object, default: null },
  municipiosDisponiveis: { type: Array, default: () => [] },
});
const emit = defineEmits(['atualizado', 'pendente']);
const CAMPOS_IDENTIFICACAO = ['barragem_nome', 'empreendedor_nome', 'municipio_id', 'coord_pae_nome', 'coord_pae_email'];
const dados = computed(() => props.admissibilidade);
const municipioSelecionado = ref('');
const identificacao = useForm(Object.fromEntries(CAMPOS_IDENTIFICACAO.map((campo) => [campo, ''])));
const form = useForm({ municipios: [] });
const decisao = useForm({
  tipo: 'admitido', fundamentacao: '', fundamentos: [], transitorio_confirmado: false,
  submetido_em: '', notificado_em: '', num_sei: '', chave_idempotencia: novoUuid(),
});

const podeEditar = computed(() => props.canEdit && dados.value?.pode_editar);
const podeEditarMunicipiosLegados = computed(() => props.canEdit && dados.value?.pode_editar_municipios_legados);
const podeEditarMunicipios = computed(() => podeEditar.value || podeEditarMunicipiosLegados.value);
const podeIdentificar = computed(() => props.canEdit && dados.value?.pode_identificar);
const opcoesMunicipio = computed(() => props.municipiosDisponiveis.map((m) => ({ value: m.id, label: `${m.nome} / ${m.uf}` })));

// `defaults` alinha o ponto de partida: isDirty passa a dizer o que falta salvar.
// Cada secao salva sozinha, entao a recarga nao pode apagar o que a outra ainda
// nao salvou; so a troca de protocolo descarta tudo.
function carregar(descartar = false) {
  const valor = props.admissibilidade;
  if (descartar || !identificacao.isDirty) {
    identificacao.defaults(Object.fromEntries(CAMPOS_IDENTIFICACAO.map((campo) => [campo, valor?.identificacao?.[campo] ?? '']))).reset();
  }
  if (descartar || !form.isDirty) {
    form.defaults({ municipios: (valor?.municipios || []).map(({ municipio_id, na_zas, na_zss }) => ({ municipio_id, na_zas, na_zss })) }).reset();
  }
}

carregar(true);
watch(() => props.admissibilidade, () => carregar());
watch(() => identificacao.isDirty || form.isDirty || decisao.fundamentacao.trim() !== '', (pendente) => emit('pendente', pendente));
watch(() => props.protocoloId, () => carregar(true));

function nomeMunicipio(id) {
  const municipio = props.municipiosDisponiveis.find((item) => Number(item.id) === Number(id));
  return municipio ? `${municipio.nome} / ${municipio.uf}` : `Município ${id}`;
}

function adicionarMunicipio() {
  const id = Number(municipioSelecionado.value);
  if (!id || form.municipios.some((item) => Number(item.municipio_id) === id)) return;
  form.municipios.push({ municipio_id: id, na_zas: true, na_zss: false });
  municipioSelecionado.value = '';
}

function rotuloDecisao(tipo) {
  return { admitido: 'Admitido', correcao_solicitada: 'Correção solicitada', reprovado_sumariamente: 'Reprovado sumariamente' }[tipo] || tipo;
}

function enviar(formulario, rota) {
  formulario.put(route(rota, props.protocoloId), {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      formulario.defaults();
      emit('atualizado');
    },
  });
}

const identificar = () => enviar(identificacao, 'pae.protocolo.identificacao');
const salvar = () => enviar(form, podeEditarMunicipiosLegados.value ? 'pae.protocolo.admissibilidade.municipios' : 'pae.protocolo.admissibilidade.salvar');

function decidir() {
  decisao.transform((dadosForm) => ({
    ...dadosForm,
    fundamentos: dadosForm.tipo === 'reprovado_sumariamente' ? dadosForm.fundamentos : [],
    transitorio_confirmado: dadosForm.tipo === 'correcao_solicitada' && dadosForm.transitorio_confirmado,
    submetido_em: dadosForm.tipo === 'correcao_solicitada' ? dadosForm.submetido_em : null,
    notificado_em: dadosForm.tipo === 'correcao_solicitada' ? dadosForm.notificado_em : null,
    num_sei: dadosForm.tipo === 'correcao_solicitada' ? dadosForm.num_sei : null,
  })).post(route('pae.protocolo.admissibilidade.decidir', props.protocoloId), {
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
      decisao.reset();
      decisao.chave_idempotencia = novoUuid();
      emit('atualizado');
    },
  });
}
</script>
