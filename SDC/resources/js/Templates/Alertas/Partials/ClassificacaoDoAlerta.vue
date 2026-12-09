<script setup>
import { computed } from 'vue';
import { InformationCircleIcon } from '@heroicons/vue/24/outline';
import FormField from '@/Components/Molecules/Form/FormField.vue';
import FormSelect from '@/Components/Molecules/Form/FormSelect.vue';
import PassoDoFormulario from './PassoDoFormulario.vue';

const dominio = defineModel('dominio', { type: String, required: true });
const nivel = defineModel('nivel', { type: String, required: true });
const inicio = defineModel('inicio', { type: String, default: '' });
const fim = defineModel('fim', { type: String, default: '' });

const props = defineProps({
  dominios: { type: Object, required: true },
  niveisRotulo: { type: Object, default: () => ({}) },
  // Nome do arquivo de onde tipo e nivel foram tirados; vazio quando nao houve sugestao.
  sugestao: { type: String, default: '' },
  // errors do useForm da pagina.
  erros: { type: Object, default: () => ({}) },
  vigenciaInvalida: { type: Boolean, default: false },
});

const opcoesDeDominio = computed(() => Object.entries(props.dominios)
  .map(([chave, cfg]) => ({ value: chave, label: cfg.rotulo ?? chave })));

const opcoesDeNivel = computed(() => (props.dominios[dominio.value]?.niveis ?? ['moderado', 'alto'])
  .map((n) => ({ value: n, label: props.niveisRotulo[n] ?? n })));

const erroDoFim = computed(() => (props.vigenciaInvalida
  ? 'O fim precisa ser depois do início.'
  : (props.erros.vigencia_fim ?? '')));

const concluido = computed(() => Boolean(dominio.value && nivel.value && inicio.value && fim.value)
  && !props.vigenciaInvalida);
</script>

<template>
  <PassoDoFormulario
    :numero="2"
    titulo="Classificação e vigência"
    descricao="O tipo e o nível definem o texto padrão da mensagem."
    :concluido="concluido"
  >
    <!--
      Aviso fixo: o nivel hoje so existe no NOME do arquivo, e ja houve arquivo
      "ALTO" com documento "Moderado". A sugestao poupa o select, mas o operador
      precisa saber de onde ela veio.
    -->
    <p
      v-if="sugestao"
      class="mb-4 flex items-start gap-2 rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs text-blue-800 dark:border-blue-500/30 dark:bg-blue-500/10 dark:text-blue-200"
    >
      <InformationCircleIcon class="h-4 w-4 shrink-0" />
      <span class="min-w-0 break-words">
        Tipo e nível sugeridos pelo nome do arquivo (<em>{{ sugestao }}</em>). Confira antes de seguir.
      </span>
    </p>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <FormSelect
        id="alerta-dominio"
        v-model="dominio"
        label="Tipo de risco"
        placeholder=""
        required
        :options="opcoesDeDominio"
        :error="erros.dominio ?? ''"
      />

      <FormSelect
        id="alerta-nivel"
        v-model="nivel"
        label="Nível"
        placeholder=""
        required
        :options="opcoesDeNivel"
        :error="erros.nivel ?? ''"
      />

      <FormField
        id="alerta-inicio"
        v-model="inicio"
        type="datetime-local"
        label="Início da vigência"
        required
        :error="erros.vigencia_inicio ?? ''"
      />

      <FormField
        id="alerta-fim"
        v-model="fim"
        type="datetime-local"
        label="Fim da vigência"
        required
        hint="Padrão dos boletins: até amanhã às 10h."
        :error="erroDoFim"
      />
    </div>
  </PassoDoFormulario>
</template>
