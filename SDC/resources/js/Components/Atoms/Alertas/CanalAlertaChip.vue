<script setup>
import { computed } from 'vue';

const props = defineProps({
  // 'sms' ou 'dca' (CanalAlerta).
  chave: { type: String, required: true },
  // Rotulo completo vindo do config ("SMS 40199", "Defesa Civil Alerta (DCA)").
  rotulo: { type: String, default: '' },
  // Lista e celular mostram a sigla; o detalhe tem largura para o nome.
  completo: { type: Boolean, default: false },
});

// Cor por canal, fixa aqui como no StatusAlertaBadge: SMS chega a quem se
// cadastrou, DCA toca em todo aparelho da area -- o laranja marca o mais
// invasivo dos dois.
const CLASSES = {
  sms: 'bg-sky-500/10 text-sky-700 ring-sky-500/25 dark:text-sky-300',
  dca: 'bg-orange-500/10 text-orange-700 ring-orange-500/25 dark:text-orange-300',
};

const classes = computed(() => CLASSES[props.chave] ?? 'bg-slate-500/10 text-slate-600 ring-slate-500/25 dark:text-slate-300');
const texto = computed(() => (props.completo && props.rotulo ? props.rotulo : props.chave.toUpperCase()));
</script>

<template>
  <span
    :class="classes"
    :title="rotulo || null"
    class="inline-flex items-center whitespace-nowrap rounded-md px-2 py-0.5 text-[11px] font-semibold ring-1"
  >
    {{ texto }}
  </span>
</template>
