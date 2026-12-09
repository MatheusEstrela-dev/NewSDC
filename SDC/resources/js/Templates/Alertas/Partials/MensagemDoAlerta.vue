<script setup>
import { computed } from 'vue';
import {
  ArrowUturnLeftIcon,
  ChatBubbleLeftRightIcon,
  CheckIcon,
  MegaphoneIcon,
  SignalIcon,
} from '@heroicons/vue/24/outline';
import FormSelect from '@/Components/Molecules/Form/FormSelect.vue';
import FormTextarea from '@/Components/Molecules/Form/FormTextarea.vue';
import { semAcentos } from '@/Composables/useContadorSms';
import MedidorDoCanal from './MedidorDoCanal.vue';
import PassoDoFormulario from './PassoDoFormulario.vue';

const selecionados = defineModel('selecionados', { type: Array, required: true });
const mensagem = defineModel('mensagem', { type: String, required: true });
const severidade = defineModel('severidade', { type: String, default: 'extrema' });

const props = defineProps({
  canais: { type: Array, required: true },
  // Contagem por canal calculada no template (a mesma que alimenta as
  // pendencias): { sms: { unidades, segmentos, codificacao, foraDoGsm,
  // maximo, capacidade, estourou }, dca: { tamanho, maximo, estourou } }.
  limites: { type: Object, required: true },
  // true enquanto o texto e o padrao do tipo e nivel: e ele que acompanha a
  // troca dos selects.
  mensagemEhPadrao: { type: Boolean, default: false },
  // errors do useForm da pagina: o servidor valida o limite por canal com a
  // mesma conta deste contador, e o erro dele aparece no campo.
  erros: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['restaurar']);

const ICONES_DOS_CANAIS = {
  sms: ChatBubbleLeftRightIcon,
  dca: SignalIcon,
};

const canalSms = computed(() => props.canais.find((c) => c.chave === 'sms'));
const canalDca = computed(() => props.canais.find((c) => c.chave === 'dca'));

const temSms = computed(() => selecionados.value.includes('sms'));
const temDca = computed(() => selecionados.value.includes('dca'));

const opcoesDeSeveridade = computed(() => Object.entries(canalDca.value?.severidades ?? {})
  .map(([chave, rotulo]) => ({ value: chave, label: rotulo })));

// Laravel devolve erro de item de lista como "canais.0": junta com o da lista.
const erroCanais = computed(() => props.erros.canais
  ?? Object.entries(props.erros).find(([campo]) => campo.startsWith('canais.'))?.[1]
  ?? '');

const concluido = computed(() => selecionados.value.length > 0
  && mensagem.value.trim() !== ''
  && !props.limites.sms.estourou
  && !props.limites.dca.estourou);

const numero = (n) => Number(n).toLocaleString('pt-BR');
const plural = (n, um, varios) => (n === 1 ? um : varios);

const resumoSms = computed(() => {
  const { unidades, segmentos } = props.limites.sms;

  return `${numero(unidades)} ${plural(unidades, 'caractere', 'caracteres')} · ${segmentos} SMS`;
});

function alternar(chave) {
  selecionados.value = selecionados.value.includes(chave)
    ? selecionados.value.filter((c) => c !== chave)
    : [...selecionados.value, chave];
}

function removerAcentos() {
  mensagem.value = semAcentos(mensagem.value);
}
</script>

<template>
  <PassoDoFormulario
    :numero="3"
    titulo="Canais e mensagem"
    descricao="Marque por onde o alerta sai e confira se o texto cabe em cada canal."
    :concluido="concluido"
  >
    <div class="space-y-5">
      <!-- Canais como cartoes selecionaveis -->
      <fieldset>
        <legend class="mb-2 text-sm font-medium text-slate-700 dark:text-slate-300">
          Canais <span class="ml-1 text-red-400">*</span>
        </legend>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <label v-for="canal in canais" :key="canal.chave" class="block min-w-0 cursor-pointer">
            <input
              type="checkbox"
              class="peer sr-only"
              :value="canal.chave"
              :checked="selecionados.includes(canal.chave)"
              @change="alternar(canal.chave)"
            >
            <span
              :class="selecionados.includes(canal.chave)
                ? 'border-blue-500 bg-blue-50/70 ring-1 ring-blue-500 dark:border-blue-400 dark:bg-blue-500/10 dark:ring-blue-400'
                : 'border-slate-200 bg-white hover:border-slate-300 dark:border-slate-700/60 dark:bg-slate-800/40 dark:hover:border-slate-600'"
              class="flex h-full items-start gap-3 rounded-xl border p-3.5 transition-colors peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500 peer-focus-visible:ring-offset-2 dark:peer-focus-visible:ring-offset-slate-900"
            >
              <span
                :class="selecionados.includes(canal.chave)
                  ? 'bg-blue-600 text-white dark:bg-blue-500'
                  : 'bg-slate-100 text-slate-500 dark:bg-slate-700/60 dark:text-slate-300'"
                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg transition-colors"
              >
                <component :is="ICONES_DOS_CANAIS[canal.chave] ?? MegaphoneIcon" class="h-5 w-5" />
              </span>

              <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold text-slate-900 dark:text-slate-100">{{ canal.rotulo }}</span>
                <span class="mt-0.5 block text-xs leading-snug text-slate-500 dark:text-slate-400">{{ canal.descricao }}</span>
              </span>

              <span
                :class="selecionados.includes(canal.chave)
                  ? 'border-blue-600 bg-blue-600 text-white dark:border-blue-500 dark:bg-blue-500'
                  : 'border-slate-300 dark:border-slate-600'"
                class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border"
                aria-hidden="true"
              >
                <CheckIcon v-if="selecionados.includes(canal.chave)" class="h-3.5 w-3.5" />
              </span>
            </span>
          </label>
        </div>

        <p v-if="erroCanais" class="mt-1.5 text-xs text-red-600 dark:text-red-400">{{ erroCanais }}</p>
      </fieldset>

      <FormSelect
        v-if="temDca"
        id="alerta-severidade"
        v-model="severidade"
        label="Severidade do DCA"
        placeholder=""
        required
        hint="Classificação enviada às operadoras junto com o alerta."
        :options="opcoesDeSeveridade"
        :error="erros.severidade_dca ?? ''"
      />

      <!-- Mensagem -->
      <div>
        <FormTextarea
          v-model="mensagem"
          label="Mensagem"
          required
          :rows="4"
          :error="erros.mensagem ?? ''"
        />

        <div class="mt-1.5 flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
          <span class="text-xs text-slate-500 dark:text-slate-400">
            {{ mensagemEhPadrao
              ? 'Texto padrão: acompanha a troca de tipo e nível.'
              : 'Texto editado: trocar tipo ou nível não o altera.' }}
          </span>
          <button
            type="button"
            class="inline-flex items-center gap-1 text-xs font-semibold text-blue-600 hover:text-blue-700 disabled:cursor-default disabled:text-slate-400 dark:text-blue-400 dark:hover:text-blue-300 dark:disabled:text-slate-500"
            :disabled="mensagemEhPadrao"
            @click="emit('restaurar')"
          >
            <ArrowUturnLeftIcon class="h-3.5 w-3.5" />
            Restaurar texto padrão
          </button>
        </div>
      </div>

      <!-- Tamanho em cada canal marcado -->
      <div v-if="temSms || temDca" class="space-y-2">
        <MedidorDoCanal
          v-if="temSms"
          :rotulo="canalSms?.rotulo ?? 'SMS'"
          :resumo="resumoSms"
          :limite="`Limite: ${limites.sms.maximo} SMS`"
          :ocupado="limites.sms.unidades"
          :capacidade="limites.sms.capacidade"
          :estourou="limites.sms.estourou"
        >
          <!--
            Um caractere fora do GSM 03.38 troca a mensagem INTEIRA para UCS-2:
            e o que transforma 120 caracteres em 2 SMS sem o operador notar.
          -->
          <p v-if="limites.sms.codificacao === 'UCS-2'">
            Com acento ou cedilha
            (<span class="font-semibold text-slate-700 dark:text-slate-200">{{ limites.sms.foraDoGsm.join(' ') }}</span>)
            a mensagem vai em UCS-2: cada SMS leva até 70 caracteres (67 quando dividida), e não 160.
            <button
              type="button"
              class="ml-1 font-semibold text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300"
              @click="removerAcentos"
            >
              Remover acentos
            </button>
          </p>
          <p v-else>Sem acento (GSM-7): cada SMS leva até 160 caracteres (153 quando dividida).</p>
          <p v-if="limites.sms.estourou" class="mt-1 font-semibold text-red-600 dark:text-red-400">
            Passa do limite de {{ limites.sms.maximo }} SMS configurado para o canal.
          </p>
        </MedidorDoCanal>

        <MedidorDoCanal
          v-if="temDca"
          :rotulo="canalDca?.rotulo ?? 'DCA'"
          :resumo="`${numero(limites.dca.tamanho)} ${plural(limites.dca.tamanho, 'caractere', 'caracteres')}`"
          :limite="`Limite: ${numero(limites.dca.maximo)} caracteres`"
          :ocupado="limites.dca.tamanho"
          :capacidade="limites.dca.maximo"
          :estourou="limites.dca.estourou"
        >
          <p v-if="limites.dca.estourou" class="font-semibold text-red-600 dark:text-red-400">
            Passa do limite de caracteres do canal.
          </p>
        </MedidorDoCanal>
      </div>

      <p v-else class="text-xs text-slate-500 dark:text-slate-400">
        Marque um canal para ver o tamanho da mensagem nele.
      </p>
    </div>
  </PassoDoFormulario>
</template>
