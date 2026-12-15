<template>
  <div class="min-w-[7.5rem] space-y-1 text-xs">
    <p class="flex items-center justify-between gap-2 tabular-nums text-slate-600 dark:text-slate-300">
      <span>{{ checklist.respondidos }} de {{ checklist.total }}</span>
      <span>{{ percentual }}%</span>
    </p>
    <div class="h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" role="progressbar" :aria-valuenow="percentual" aria-valuemin="0" aria-valuemax="100" aria-label="Checklist respondido">
      <div class="h-full rounded-full" :class="checklist.pendencias ? 'bg-amber-500' : 'bg-green-600'" :style="{ width: `${percentual}%` }" />
    </div>
    <p v-if="checklist.pendencias" class="font-semibold text-red-700 dark:text-red-300">{{ checklist.pendencias }} pendência(s)</p>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  // {total, respondidos, pendencias} da listagem (ProgressoChecklist::anotarListagem).
  checklist: { type: Object, required: true },
});

const percentual = computed(() => (props.checklist.total ? Math.floor((100 * props.checklist.respondidos) / props.checklist.total) : 0));
</script>
