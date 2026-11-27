<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import RadioGroup from '@/Components/Molecules/Form/RadioGroup.vue';
import FormTextarea from '@/Components/Molecules/Form/FormTextarea.vue';
import Checkbox from '@/Components/Checkbox.vue';
import MunicipiosBuscaMultipla from '@/Components/Molecules/Form/MunicipiosBuscaMultipla.vue';

/*
 * Secao "Acesso ao curso" do cadastro/edicao: modo exclusivo (aberto, so algumas
 * REDECs, so algumas COMPDECs ou privativo por lista VIP). Fora do modo REDECS as
 * REDECs somem da tela (idem COMPDECS e a busca de municipios);
 * fora do modo LISTA_VIP a colagem some, mas a lista ja gravada fica guardada.
 */

const props = defineProps({
  // { modo_acesso, redecs, compdecs, cpfs_lista_vip }
  modelValue: { type: Object, required: true },
  modoOptions: { type: Array, default: () => [] },
  redecOptions: { type: Array, default: () => [] },
  // [{ id, nome }] municipios de MG, para o modo COMPDECS
  municipios: { type: Array, default: () => [] },
  errors: { type: Object, default: () => ({}) },
  listaVipUrl: { type: String, default: null },
  listaVipTotal: { type: Number, default: null },
});

const emit = defineEmits(['update:modelValue']);

const AJUDAS = {
  ABERTO: 'Quem vê o curso segue o Público acima.',
  REDECS: 'Só vê o curso quem é do Público escolhido e está nas REDECs marcadas. Servidores da CEDEC central veem todos.',
  COMPDECS: 'Só vê o curso quem é do Público escolhido e está nas COMPDECs dos municípios marcados. Servidores da CEDEC central veem todos.',
  LISTA_VIP: 'Só as pessoas da lista VIP veem o curso e podem se inscrever; o Público deixa de importar.',
};

const modo = computed(() => props.modelValue.modo_acesso);
const ajuda = computed(() => AJUDAS[modo.value] ?? '');

// Erros de cada id ("redecs.0") aparecem junto do erro do grupo.
const erroRedecs = computed(() => {
  if (props.errors.redecs) return props.errors.redecs;
  const chave = Object.keys(props.errors).find((k) => k.startsWith('redecs.'));
  return chave ? props.errors[chave] : '';
});

const erroCompdecs = computed(() => {
  if (props.errors.compdecs) return props.errors.compdecs;
  const chave = Object.keys(props.errors).find((k) => k.startsWith('compdecs.'));
  return chave ? props.errors[chave] : '';
});

const textoTotal =computed(() => {
  const n = props.listaVipTotal ?? 0;
  return `Gerenciar a lista VIP (${n} ${n === 1 ? 'pessoa' : 'pessoas'})`;
});

function atualizar(campo, valor) {
  emit('update:modelValue', { ...props.modelValue, [campo]: valor });
}

function alternarRedec(id, marcado) {
  const atuais = props.modelValue.redecs ?? [];
  const novas = marcado ? [...new Set([...atuais, id])] : atuais.filter((x) => x !== id);
  atualizar('redecs', novas);
}
</script>

<template>
  <section class="rounded-lg border border-slate-200 p-4 dark:border-slate-700/60">
    <h3 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Acesso ao curso</h3>

    <RadioGroup
      :model-value="modo"
      :options="modoOptions"
      name="modo_acesso"
      :inline="false"
      :error="errors.modo_acesso"
      @update:model-value="atualizar('modo_acesso', $event)"
    />
    <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">{{ ajuda }}</p>

    <div v-if="modo === 'REDECS'" class="mt-3">
      <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 md:grid-cols-3">
        <label
          v-for="redec in redecOptions"
          :key="redec.id"
          class="flex min-w-0 items-start gap-2 text-sm text-slate-700 dark:text-slate-300"
        >
          <Checkbox
            class="mt-0.5 shrink-0"
            :checked="(modelValue.redecs ?? []).includes(redec.id)"
            @update:checked="alternarRedec(redec.id, $event)"
          />
          <span class="min-w-0 break-words">{{ redec.label }}</span>
        </label>
      </div>
      <p v-if="erroRedecs" class="mt-1 text-xs text-red-500">{{ erroRedecs }}</p>
    </div>

    <div v-if="modo === 'COMPDECS'" class="mt-3">
      <MunicipiosBuscaMultipla
        :model-value="modelValue.compdecs ?? []"
        :municipios="municipios"
        label="COMPDECs dos municípios"
        :erro="erroCompdecs"
        @update:model-value="atualizar('compdecs', $event)"
      />
    </div>

    <div v-if="modo === 'LISTA_VIP'" class="mt-3 space-y-2">
      <FormTextarea
        :model-value="modelValue.cpfs_lista_vip ?? ''"
        label="Colar CPFs"
        :rows="4"
        :error="errors.cpfs_lista_vip"
        hint="Opcional. Um CPF por linha, ou separados por espaço, vírgula ou ponto e vírgula. Pode copiar direto da planilha."
        @update:model-value="atualizar('cpfs_lista_vip', $event)"
      />
      <Link
        v-if="listaVipUrl"
        :href="listaVipUrl"
        class="inline-block text-sm font-medium text-blue-600 hover:underline dark:text-blue-400"
      >
        {{ textoTotal }}
      </Link>
    </div>
  </section>
</template>
