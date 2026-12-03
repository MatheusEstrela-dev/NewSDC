<script setup>
import { onMounted } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useCollapsibleSection } from '@/Composables/core/useCollapsibleSection';
import SecaoHeader from '@/Components/Molecules/Treinamento/SecaoHeader.vue';

/*
 * Secao que abre e recolhe pelo proprio cabecalho. Comeca aberta e o navegador
 * lembra o que a pessoa fechou (useCollapsibleSection, por namespace + id).
 */
const props = defineProps({
  titulo: { type: String, required: true },
  total: { type: Number, default: null },
  namespace: { type: String, required: true },
  secaoId: { type: String, required: true },
});

const { estaExpandido, alternar, expandir } = useCollapsibleSection(props.namespace, props.secaoId, {
  expandidoPorPadrao: true,
  recolherNoMobile: false,
});

// Link com ancora para esta secao (ex.: o atalho "Cronograma das turmas" dos detalhes do
// curso leva a #cronograma) abre a secao mesmo que a pessoa a tenha recolhido antes; senao a
// ancora cai num titulo fechado. Na visita do Inertia o hash vem em page.url; em aba nova,
// so em window.location.
const page = usePage();
onMounted(() => {
  const ancora = `#${props.secaoId}`;

  if (window.location.hash === ancora || (page?.url ?? '').endsWith(ancora)) {
    expandir();
  }
});
</script>

<template>
  <section>
    <SecaoHeader :titulo="titulo" :total="total" :expandido="estaExpandido" @alternar="alternar" />
    <div v-show="estaExpandido">
      <slot />
    </div>
  </section>
</template>
