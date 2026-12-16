<template>
  <section class="space-y-4">
    <PaeAviso v-if="comunicacoes?.enderecamento_pendente" tom="aviso">
      Destinatários COMPDEC da ZAS não confirmados. Confira a lista de municípios antes de considerar a comunicação concluída.
    </PaeAviso>
    <p v-if="!lista.length" class="text-sm modal-serie-apoio">Nenhuma comunicação oficial registrada para este protocolo.</p>

    <article v-for="comunicacao in lista" :key="comunicacao.id" class="modal-serie-cartao rounded-xl p-4 text-sm">
      <div class="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h4 class="font-semibold modal-serie-titulo">{{ destinatario(comunicacao) }}</h4>
          <p class="mt-1 modal-serie-apoio">{{ origem(comunicacao.origem_tipo) }}</p>
          <p v-if="comunicacao.origem_referencia" class="mt-1 modal-serie-apoio">{{ comunicacao.origem_referencia }}</p>
        </div>
        <Badge :variant="comunicacao.status === 'registrada' ? 'success' : 'warning'" size="sm">
          {{ comunicacao.status === 'registrada' ? 'Envio registrado' : 'Envio pendente' }}
        </Badge>
      </div>
      <p v-if="comunicacao.motivos" class="mt-3 modal-serie-valor">Motivos: {{ comunicacao.motivos }}</p>

      <div v-if="comunicacao.status === 'registrada'" class="mt-3 space-y-1 modal-serie-valor">
        <p>Enviado em {{ formatarDia(comunicacao.dt_envio) }} · SEI {{ comunicacao.num_sei }}</p>
        <p v-if="comunicacao.registrado_por" class="text-xs modal-serie-apoio">Registrado por {{ comunicacao.registrado_por }}</p>
        <a v-if="comunicacao.comprovante_nome_original" :href="route('pae.comunicacoes.comprovante', comunicacao.id)"
          class="inline-block text-blue-700 underline hover:text-blue-800 dark:text-blue-300 dark:hover:text-blue-200">
          Baixar comprovante: {{ comunicacao.comprovante_nome_original }}
        </a>
      </div>

      <Button v-if="comunicacao.status === 'pendente' && canEdit && ativa !== comunicacao.id" class="mt-3" size="sm" variant="outline" @click="abrirFormulario(comunicacao.id)">
        Registrar envio oficial
      </Button>
      <form v-if="comunicacao.status === 'pendente' && canEdit && ativa === comunicacao.id" class="mt-4 space-y-3" @submit.prevent="registrar(comunicacao.id)">
        <FormDateField v-model="form.dt_envio" label="Data do envio oficial" required :error="form.errors.dt_envio" />
        <FormField v-model="form.num_sei" label="Número SEI" :maxlength="100" required :error="form.errors.num_sei" />
        <label class="block modal-serie-valor">Comprovante do envio (PDF ou imagem)
          <input type="file" accept=".pdf,.png,.jpg,.jpeg" class="mt-1 block w-full text-sm" @change="selecionarArquivo" />
        </label>
        <p v-if="form.errors.comprovante || form.errors.protocolo" class="text-xs text-red-600 dark:text-red-400">{{ form.errors.comprovante || form.errors.protocolo }}</p>
        <div class="flex justify-end gap-2">
          <Button size="sm" variant="outline" :disabled="form.processing" @click="fechar">Cancelar</Button>
          <Button type="submit" size="sm" :loading="form.processing">Registrar envio oficial</Button>
        </div>
      </form>
    </article>
  </section>
</template>

<script setup>
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import FormDateField from '@/Components/Molecules/Form/FormDateField.vue';
import FormField from '@/Components/Molecules/Form/FormField.vue';
import PaeAviso from '@/Components/Molecules/Pae/PaeAviso.vue';
import { formatarDia, hojeISO } from '@/Support/dataLocal';
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
  comunicacoes: { type: Object, default: null },
  canEdit: { type: Boolean, default: false },
});
const emit = defineEmits(['atualizado', 'pendente']);
const lista = computed(() => props.comunicacoes?.comunicacoes || []);
const form = useForm({ dt_envio: hojeISO(), num_sei: '', comprovante: null });
const ativa = ref(null);
watch(() => ativa.value !== null && form.isDirty, (pendente) => emit('pendente', pendente));

function destinatario(comunicacao) {
  return comunicacao.destinatario_tipo === 'feam'
    ? 'FEAM'
    : `COMPDEC de ${comunicacao.municipio || `município ${comunicacao.municipio_id}`}${comunicacao.uf ? ` / ${comunicacao.uf}` : ''}`;
}

function origem(tipo) {
  return {
    ccpae: 'Emissão do CCPAE',
    reprovacao_sumaria: 'Reprovação sumária',
    reprovacao_analise: 'Reprovação após análise',
    notificacao: 'Cópia da notificação',
  }[tipo] || tipo;
}

function selecionarArquivo(evento) {
  form.comprovante = evento.target.files?.[0] || null;
}

function abrirFormulario(id) {
  form.reset();
  form.clearErrors();
  ativa.value = id;
}

function fechar() {
  ativa.value = null;
  form.reset();
  form.clearErrors();
}

function registrar(id) {
  form.post(route('pae.comunicacoes.registrar', id), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      fechar();
      emit('atualizado');
    },
  });
}
</script>
