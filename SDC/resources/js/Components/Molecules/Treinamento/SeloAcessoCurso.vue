<script setup>
/**
 * Selo do modo de acesso do curso: so aparece quando o curso e restrito
 * (Lista VIP ou REDECs). Curso aberto nao mostra nada.
 */
import { StarIcon } from '@heroicons/vue/24/solid';
import Badge from '@/Components/Atoms/Badge/Badge.vue';

defineProps({
  modo: { type: String, default: null },
});
</script>

<template>
  <Badge v-if="modo === 'LISTA_VIP'" cor="violet" size="sm" title="Só quem está na lista VIP vê este curso">
    <StarIcon class="mr-1 h-3 w-3" aria-hidden="true" />
    Lista VIP
  </Badge>
  <Badge v-else-if="modo === 'REDECS'" cor="blue" size="sm" title="Só quem é das REDECs escolhidas vê este curso">
    REDECs
  </Badge>
</template>
