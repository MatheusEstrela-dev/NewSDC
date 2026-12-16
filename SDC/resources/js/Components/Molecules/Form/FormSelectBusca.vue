<template>
  <div ref="raiz" class="form-field">
    <Label v-if="label" :for-id="campoId" :required="required" :size="labelSize">{{ label }}</Label>
    <div class="relative">
      <TextInput
        :id="campoId"
        ref="campo"
        class="!pr-10"
        role="combobox"
        autocomplete="off"
        aria-autocomplete="list"
        :aria-expanded="aberta"
        :aria-controls="`${campoId}-lista`"
        :aria-activedescendant="aberta && visiveis.length ? idDa(ativa) : undefined"
        :model-value="aberta ? termo : rotuloAtual"
        :placeholder="aberta ? 'Digite para buscar' : placeholder"
        :disabled="disabled"
        :error="!!error"
        @click="abrir"
        @focus="$event.target.select()"
        @keydown="aoTeclar"
        @update:model-value="buscar"
      />
      <ChevronUpDownIcon class="pointer-events-none absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400 dark:text-slate-500" aria-hidden="true" />
    </div>

    <!-- `popover` poe a lista acima de tudo: dentro de modal com rolagem ela seria cortada.
         O mousedown.prevent mantem o foco no campo enquanto se escolhe ou rola. -->
    <ul
      v-if="aberta"
      :id="`${campoId}-lista`"
      ref="lista"
      popover="manual"
      role="listbox"
      :aria-label="label || placeholder"
      :style="posicao"
      class="fixed inset-auto m-0 overflow-y-auto overscroll-contain rounded-xl border border-slate-200 bg-white p-1 text-sm text-slate-700 shadow-2xl dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200"
      @mousedown.prevent
    >
      <li
        v-for="(opcao, i) in visiveis"
        :id="idDa(i)"
        :key="opcao.value"
        role="option"
        :aria-selected="ehAtual(opcao)"
        class="cursor-pointer break-words rounded-lg px-3 py-2"
        :class="[i === ativa && 'bg-blue-50 text-blue-900 dark:bg-blue-500/20 dark:text-blue-100', ehAtual(opcao) && 'font-semibold']"
        @mousemove="ativa = i"
        @click="escolher(opcao)"
      >{{ opcao.label }}</li>
      <li v-if="!visiveis.length" class="px-3 py-2 text-slate-500 dark:text-slate-400">Nada encontrado.</li>
    </ul>

    <p v-if="error" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ error }}</p>
    <p v-else-if="hint" class="mt-1 text-xs text-slate-500">{{ hint }}</p>
  </div>
</template>

<script setup>
/**
 * FormSelect com busca, para lista longa (municipios, analistas). Mesmo contrato: recebe
 * [{ value, label }] e o v-model guarda o value, ou '' quando nada foi escolhido.
 */
import TextInput from '@/Components/Atoms/Input/TextInput.vue';
import Label from '@/Components/Atoms/Typography/Label.vue';
import { semAcento } from '@/Support/texto';
import { ChevronUpDownIcon } from '@heroicons/vue/24/outline';
import { onClickOutside, useElementBounding, useWindowSize } from '@vueuse/core';
import { computed, nextTick, ref, useId } from 'vue';

const props = defineProps({
  modelValue: { type: [String, Number], default: '' },
  options: { type: Array, required: true },
  label: { type: String, default: '' },
  // Aparece com o campo vazio e, na lista, e a opcao que limpa a escolha.
  placeholder: { type: String, default: 'Selecione...' },
  disabled: { type: Boolean, default: false },
  required: { type: Boolean, default: false },
  error: { type: String, default: '' },
  hint: { type: String, default: '' },
  labelSize: { type: String, default: 'md' },
  id: { type: String, default: '' },
});
const emit = defineEmits(['update:modelValue']);

const ALTURA_MAXIMA = 264;
const FOLGA = 4;

const idGerado = useId();
const campoId = computed(() => props.id || idGerado);
const idDa = (indice) => `${campoId.value}-opcao-${indice}`;

const raiz = ref(null);
const campo = ref(null);
const lista = ref(null);
const aberta = ref(false);
const termo = ref('');
const ativa = ref(0);

const ehAtual = ({ value }) => String(value) === String(props.modelValue ?? '');
const rotuloAtual = computed(() => props.options.find(ehAtual)?.label ?? '');

const comBusca = computed(() => props.options.map((opcao) => ({ ...opcao, busca: semAcento(opcao.label) })));
const visiveis = computed(() => {
  const procurado = semAcento(termo.value).trim();
  if (!procurado) return rotuloAtual.value ? [{ value: '', label: props.placeholder }, ...comBusca.value] : comBusca.value;
  // Primeiro os que comecam com o texto: "ouro" traz Ouro Preto antes de Corrego do Ouro.
  return comBusca.value
    .filter(({ busca }) => busca.includes(procurado))
    .sort((a, b) => b.busca.startsWith(procurado) - a.busca.startsWith(procurado));
});

const { top, bottom, left, width } = useElementBounding(campo);
const { height: alturaDaTela } = useWindowSize({ type: 'visual' });
const posicao = computed(() => {
  const abaixo = alturaDaTela.value - bottom.value;
  const paraCima = abaixo < ALTURA_MAXIMA && top.value > abaixo;
  return {
    left: `${left.value}px`,
    width: `${width.value}px`,
    maxHeight: `${Math.max(0, Math.min(ALTURA_MAXIMA, (paraCima ? top.value : abaixo) - 3 * FOLGA))}px`,
    ...(paraCima ? { bottom: `calc(100% - ${top.value - FOLGA}px)` } : { top: `${bottom.value + FOLGA}px` }),
  };
});

async function abrir() {
  if (props.disabled || aberta.value) return;
  termo.value = '';
  ativa.value = Math.max(0, visiveis.value.findIndex(ehAtual));
  aberta.value = true;
  await nextTick();
  lista.value?.showPopover();
  mostrarAtiva('center');
}

function fechar() {
  aberta.value = false;
}
onClickOutside(raiz, fechar);

function buscar(texto) {
  abrir();
  termo.value = texto;
  ativa.value = 0;
}

function escolher(opcao) {
  fechar();
  emit('update:modelValue', opcao.value);
}

function mostrarAtiva(block = 'nearest') {
  lista.value?.children[ativa.value]?.scrollIntoView({ block });
}

async function mover(passo) {
  if (!aberta.value) return abrir();
  ativa.value = Math.min(Math.max(ativa.value + passo, 0), visiveis.value.length - 1);
  await nextTick();
  mostrarAtiva();
}

function aoTeclar(evento) {
  if (evento.key === 'ArrowDown' || evento.key === 'ArrowUp') {
    evento.preventDefault();
    mover(evento.key === 'ArrowDown' ? 1 : -1);
  } else if (aberta.value && evento.key === 'Enter') {
    // Com a lista aberta o Enter escolhe, nao envia o formulario.
    evento.preventDefault();
    if (visiveis.value[ativa.value]) escolher(visiveis.value[ativa.value]);
  } else if (aberta.value && evento.key === 'Escape') {
    // Fecha so a lista: propagado, o Escape fecharia o modal.
    evento.stopPropagation();
    fechar();
  } else if (evento.key === 'Tab') {
    fechar();
  }
}
</script>

<style scoped>
.form-field {
  @apply w-full;
}
</style>
