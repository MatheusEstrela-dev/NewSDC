<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { InformationCircleIcon } from '@heroicons/vue/24/outline';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import Badge from '@/Components/Atoms/Badge/Badge.vue';

/**
 * Modo de acesso atual do curso. Nao ha chave liga/desliga aqui: o modo se
 * escolhe no formulario do curso. Fora do modo "Privativo (lista VIP)" a lista
 * pode ser montada, mas ainda nao restringe ninguem.
 */
const props = defineProps({
  listaVip: { type: Object, required: true },
  editarUrl: { type: String, required: true },
});

const vale = computed(() => props.listaVip.modo === 'LISTA_VIP');
</script>

<template>
  <CardBase>
    <div class="flex flex-wrap items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
      <span class="font-medium">Modo de acesso do curso:</span>
      <Badge :variant="vale ? 'success' : 'neutral'" size="sm">{{ listaVip.modo_label }}</Badge>
    </div>

    <div
      v-if="!vale"
      role="status"
      class="mt-3 flex min-w-0 items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200"
    >
      <InformationCircleIcon class="mt-0.5 h-5 w-5 flex-shrink-0" aria-hidden="true" />
      <p class="min-w-0">
        Este curso está em modo «{{ listaVip.modo_label }}»: a lista só vale no modo Privativo (lista VIP).
        Você já pode preparar a lista.
        <Link :href="editarUrl" class="font-medium underline underline-offset-2">Mudar o acesso do curso</Link>
      </p>
    </div>
  </CardBase>
</template>
