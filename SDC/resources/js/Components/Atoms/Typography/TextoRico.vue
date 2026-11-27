<script setup>
/**
 * Exibe texto rico (descricao do item do Treinamento). O HTML vem LIMPO do servidor
 * (App\Support\Html\TextoRico: lista fechada de tags e classes da paleta): so passe aqui o que
 * saiu dele. O visual e o da classe .texto-rico, a mesma do editor.
 */
defineProps({
  html: { type: String, default: '' },
});
</script>

<template>
  <!-- eslint-disable-next-line vue/no-v-html -- HTML limpo no servidor (TextoRico) -->
  <div v-if="html" class="texto-rico" v-html="html" />
</template>
