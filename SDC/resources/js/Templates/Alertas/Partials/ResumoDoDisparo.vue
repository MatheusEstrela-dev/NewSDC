<script setup>
import {
  CheckCircleIcon,
  DocumentCheckIcon,
  ExclamationTriangleIcon,
  LockClosedIcon,
  PaperAirplaneIcon,
} from '@heroicons/vue/24/outline';
import Button from '@/Components/Atoms/Button/Button.vue';
import PassoDoFormulario from './PassoDoFormulario.vue';

defineProps({
  // [{ rotulo, valor }] na ordem em que aparecem.
  linhas: { type: Array, required: true },
  // O que impede o disparo (o rascunho salva mesmo com pendencias).
  pendencias: { type: Array, default: () => [] },
  // Erros do servidor que nao tem campo proprio na tela.
  errosSemCampo: { type: Array, default: () => [] },
  podeSalvar: { type: Boolean, default: false },
  podeDisparar: { type: Boolean, default: false },
  processando: { type: Boolean, default: false },
  disparoHabilitado: { type: Boolean, default: false },
});

const emit = defineEmits(['salvar']);
</script>

<template>
  <PassoDoFormulario
    titulo="Resumo do disparo"
    descricao="Salvar guarda um rascunho. Nada é enviado à população."
  >
    <dl class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
      <div v-for="linha in linhas" :key="linha.rotulo" class="flex items-baseline justify-between gap-4 py-2 first:pt-0">
        <dt class="shrink-0 text-slate-500 dark:text-slate-400">{{ linha.rotulo }}</dt>
        <dd class="min-w-0 break-words text-right font-medium text-slate-900 dark:text-slate-100">{{ linha.valor }}</dd>
      </div>
    </dl>

    <div
      v-if="pendencias.length"
      class="mt-4 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2.5 text-xs text-amber-800 dark:border-amber-700/60 dark:bg-amber-900/20 dark:text-amber-300"
    >
      <p class="mb-1 flex items-center gap-1.5 font-semibold">
        <ExclamationTriangleIcon class="h-4 w-4 shrink-0" />
        Antes de disparar
      </p>
      <ul class="list-disc space-y-0.5 pl-5">
        <li v-for="p in pendencias" :key="p">{{ p }}</li>
      </ul>
    </div>
    <p
      v-else
      class="mt-4 flex items-center gap-1.5 rounded-lg border border-emerald-300 bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-700 dark:border-emerald-700/60 dark:bg-emerald-900/20 dark:text-emerald-300"
    >
      <CheckCircleIcon class="h-4 w-4 shrink-0" />
      Área, vigência, canais e mensagem conferidos.
    </p>

    <!--
      Erros do servidor sem campo nesta tela: os que tem campo aparecem nele,
      e estes nao podem sumir so porque nao ha onde encaixa-los.
    -->
    <div
      v-if="errosSemCampo.length"
      class="mt-3 rounded-lg border border-red-300 bg-red-50 px-3 py-2.5 text-xs text-red-700 dark:border-red-800 dark:bg-red-900/20 dark:text-red-300"
      role="alert"
    >
      <ul class="list-disc space-y-0.5 pl-5">
        <li v-for="e in errosSemCampo" :key="e">{{ e }}</li>
      </ul>
    </div>

    <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
      <Button
        variant="primary"
        size="md"
        class="h-10"
        full-width
        :icon="DocumentCheckIcon"
        :loading="processando"
        :disabled="!podeSalvar"
        @click="emit('salvar')"
      >
        {{ processando ? 'Salvando...' : 'Salvar rascunho' }}
      </Button>

      <!--
        Travado ate a integracao entrar: um botao que parece funcionar e nao
        envia nada e pior que um botao travado com o motivo escrito.
      -->
      <Button
        variant="danger"
        size="md"
        class="h-10"
        full-width
        :icon="disparoHabilitado ? PaperAirplaneIcon : LockClosedIcon"
        :disabled="!podeDisparar"
        :title="disparoHabilitado ? '' : 'Integração com a API de disparo ainda não configurada'"
      >
        Disparar alerta
      </Button>
    </div>

    <p v-if="!disparoHabilitado" class="mt-3 flex items-start gap-2 text-xs leading-relaxed text-slate-500 dark:text-slate-400">
      <LockClosedIcon class="mt-0.5 h-3.5 w-3.5 shrink-0" />
      <span>
        O rascunho guarda a área, os municípios e a mensagem. O disparo depende da
        integração com a API, que ainda não está configurada.
      </span>
    </p>
  </PassoDoFormulario>
</template>
