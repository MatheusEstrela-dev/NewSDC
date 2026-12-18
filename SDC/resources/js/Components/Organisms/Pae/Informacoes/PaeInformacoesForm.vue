<template>
  <!-- novalidate: o * vale para admitir, nao para salvar; sem isto o navegador barraria o envio parcial. -->
  <form novalidate class="space-y-6 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700/50 dark:bg-slate-900/40 sm:p-6" @submit.prevent="salvar">
    <PaeAviso v-if="form.errors.protocolo" tom="erro">{{ form.errors.protocolo }}</PaeAviso>

    <fieldset v-for="bloco in BLOCOS" :key="bloco.titulo" class="min-w-0">
      <legend class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ bloco.titulo }}</legend>
      <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <component
          :is="campo.opcoes ?? FormField"
          v-for="campo in bloco.campos"
          :key="campo.nome"
          v-model="form[campo.nome]"
          v-bind="campo.opcoes ? { options: listaDe(campo.nome), placeholder: 'Não informado' } : { type: campo.tipo ?? 'text', maxlength: campo.tipo === 'number' ? undefined : 255 }"
          :label="campo.rotulo"
          :hint="campo.dica"
          :required="campo.obrigatorio"
          :disabled="!podeEditar"
          :error="form.errors[campo.nome]"
        />
        <!-- Ao lado do coordenador municipal: os municipios da ZAS e da ZSS. -->
        <PaeMunicipiosCampo
          v-if="bloco.municipios"
          v-model="form.municipios"
          :opcoes="opcoes.municipio_id"
          :pode-editar="municipios.pode_editar"
          :regulariza="municipios.regulariza"
          :erros="form.errors"
        />
      </div>
    </fieldset>

    <div v-if="podeEditar || municipios.pode_editar" class="flex flex-col gap-3 border-t border-slate-200 pt-4 dark:border-slate-700 sm:flex-row sm:items-center sm:justify-between">
      <p v-if="!municipios.regulariza" class="text-xs text-slate-500 dark:text-slate-400">Os campos com * são exigidos para a CEDEC admitir o protocolo. Você pode salvar antes de ter todos.</p>
      <Button type="submit" class="w-full flex-shrink-0 sm:ml-auto sm:w-auto" :loading="form.processing" :disabled="!form.isDirty">Salvar informações</Button>
    </div>
    <p v-else class="text-xs text-slate-500 dark:text-slate-400">Informações disponíveis somente para consulta.</p>

    <ConfirmDialog :is-open="confirmacao.aberto" v-bind="confirmacao.opcoes" @confirm="confirmar" @cancel="cancelar" />
  </form>
</template>

<script setup>
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import FormField from '@/Components/Molecules/Form/FormField.vue';
import FormSelect from '@/Components/Molecules/Form/FormSelect.vue';
import FormSelectBusca from '@/Components/Molecules/Form/FormSelectBusca.vue';
import PaeAviso from '@/Components/Molecules/Pae/PaeAviso.vue';
import PaeMunicipiosCampo from '@/Components/Organisms/Pae/Informacoes/PaeMunicipiosCampo.vue';
import { useAlteracoesNaoSalvas } from '@/Composables/core/useAlteracoesNaoSalvas';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const props = defineProps({
  protocoloId: { type: Number, required: true },
  informacoes: { type: Object, required: true },
  opcoes: { type: Object, required: true },
  podeEditar: { type: Boolean, default: false },
  // Da ZAS e da ZSS: {lista, pode_editar, regulariza}. Abrem e fecham a parte das demais informacoes.
  municipios: { type: Object, required: true },
});

// `opcoes`: o campo e de escolha; o municipio, entre 853, se escolhe buscando.
const BLOCOS = [
  {
    titulo: 'Empreendedor e barragem',
    campos: [
      { nome: 'empreendedor_nome', rotulo: 'Empreendedor responsável', obrigatorio: true },
      { nome: 'barragem_nome', rotulo: 'Barragem', obrigatorio: true },
      { nome: 'municipio_id', rotulo: 'Município da barragem', obrigatorio: true, opcoes: FormSelectBusca },
      { nome: 'metodo_construtivo', rotulo: 'Método construtivo', opcoes: FormSelect },
      { nome: 'nivel_emergencia', rotulo: 'Nível de emergência', opcoes: FormSelect },
      { nome: 'num_zas', rotulo: 'Número de ZAS', tipo: 'number' },
    ],
  },
  {
    titulo: 'Contatos',
    municipios: true,
    campos: [
      { nome: 'coord_pae_nome', rotulo: 'Coordenador do PAE' },
      { nome: 'coord_pae_email', rotulo: 'E-mail do coordenador do PAE', tipo: 'email', dica: 'As notificações são enviadas para este endereço.' },
      { nome: 'coord_mun_def_civ', rotulo: 'Coordenador municipal de Defesa Civil' },
    ],
  },
];
const CAMPOS = BLOCOS.flatMap((bloco) => bloco.campos.map((campo) => campo.nome));

const doServidor = () => ({
  ...Object.fromEntries(CAMPOS.map((campo) => [campo, props.informacoes[campo] ?? ''])),
  municipios: props.municipios.lista.map((municipio) => ({ ...municipio })),
});
const form = useForm(doServidor());
watch(() => [props.informacoes, props.municipios], () => { if (!form.isDirty) form.defaults(doServidor()).reset(); });

const { confirmacao, pedirConfirmacao, confirmar, cancelar } = useConfirmacao();
useAlteracoesNaoSalvas(computed(() => form.isDirty), pedirConfirmacao);

// Valor gravado fora da lista (o campo ja foi texto livre) continua aparecendo.
function listaDe(campo) {
  const lista = props.opcoes[campo] ?? [];
  const atual = props.informacoes[campo];
  return atual == null || lista.some(({ value }) => String(value) === String(atual)) ? lista : [...lista, { value: atual, label: String(atual) }];
}

function salvar() {
  form.transform(({ municipios, ...dados }) => ({
    ...(props.podeEditar ? dados : {}),
    ...(props.municipios.pode_editar ? { municipios } : {}),
  })).put(route('pae.protocolo.identificacao', props.protocoloId), {
    preserveScroll: true,
    onSuccess: () => form.defaults(),
  });
}
</script>
