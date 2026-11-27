<script setup>
/**
 * Selo do modo de acesso do curso: so aparece quando o curso e restrito
 * (Lista VIP, REDECs ou COMPDECs). Curso aberto nao mostra nada.
 */
import { StarIcon } from '@heroicons/vue/24/solid';
import Badge from '@/Components/Atoms/Badge/Badge.vue';

defineProps({
  modo: { type: String, default: null },
});
</script>

<template>
  <Badge v-if="modo === 'LISTA_VIP'" cor="yellow" size="sm" title="Só quem está na lista VIP vê este curso">
    <StarIcon class="mr-1 h-3 w-3 text-yellow-500 dark:text-yellow-400" aria-hidden="true" />
    Lista VIP
  </Badge>
  <Badge v-else-if="modo === 'REDECS'" cor="blue" size="sm" title="Só quem é das REDECs escolhidas vê este curso">
    REDECs
  </Badge>
  <Badge v-else-if="modo === 'COMPDECS'" cor="blue" size="sm" title="Só quem é das COMPDECs escolhidas vê este curso">
    COMPDECs
  </Badge>
</template>
