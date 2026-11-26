<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import BibliotecaVitrine from '@/Components/Organisms/Treinamento/Biblioteca/BibliotecaVitrine.vue';

defineOptions({ layout: AuthenticatedLayout });

defineProps({
  // MaterialBibliotecaResource::pagina(..., 'portal', false)
  biblioteca: { type: Object, required: true },
});
</script>

<template>
  <div class="pb-8">
    <div class="mb-6">
      <Heading :level="1" class="text-2xl font-bold text-slate-800 dark:text-slate-100">Integração de Saberes / Biblioteca</Heading>
      <Text size="sm" color="muted">Cartilhas, manuais e demais materiais da Defesa Civil de Minas Gerais para consultar e baixar.</Text>
    </div>

    <BibliotecaVitrine :biblioteca="biblioteca" />
  </div>
</template>
