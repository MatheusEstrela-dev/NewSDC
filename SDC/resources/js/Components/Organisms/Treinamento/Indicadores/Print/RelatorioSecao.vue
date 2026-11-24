<template>
  <section class="rc-secao" :class="{ 'rc-secao--longa': longa }">
    <header class="rc-secao-cab">
      <p v-if="rotulo" class="rc-secao-rotulo">{{ rotulo }}</p>
      <h2 class="rc-secao-titulo">{{ titulo }}</h2>
      <p v-if="subtitulo" class="rc-secao-sub">{{ subtitulo }}</p>
    </header>
    <slot />
  </section>
</template>

<script setup>
/**
 * Um bloco do relatorio impresso, com o mesmo rotulo, titulo e subtitulo do
 * painel na tela. Bloco curto nao quebra entre paginas; `longa` (tabelas)
 * deixa quebrar entre linhas. O titulo nunca fica sozinho no pe da pagina
 * (relatorioIndicadores.css).
 */
defineProps({
  rotulo: { type: String, default: '' },
  titulo: { type: String, required: true },
  subtitulo: { type: String, default: '' },
  longa: { type: Boolean, default: false },
});
</script>
