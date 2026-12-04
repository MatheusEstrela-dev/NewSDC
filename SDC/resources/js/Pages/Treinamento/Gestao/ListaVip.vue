<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import MenuCurso from '@/Components/Organisms/Treinamento/Professor/MenuCurso.vue';
import ModoDeAcessoAviso from '@/Components/Organisms/Treinamento/ListaVip/ModoDeAcessoAviso.vue';
import BuscaPessoaListaVip from '@/Components/Organisms/Treinamento/ListaVip/BuscaPessoaListaVip.vue';
import ColarCpfsListaVip from '@/Components/Organisms/Treinamento/ListaVip/ColarCpfsListaVip.vue';
import TabelaListaVip from '@/Components/Organisms/Treinamento/ListaVip/TabelaListaVip.vue';
import { moduleIcon } from '@/Support/moduleIcons';

/**
 * Lista VIP do curso: quem pode ver e se inscrever quando o curso esta no modo
 * Privativo. Mesmo menu lateral das telas do curso em qualquer modalidade: Gestao,
 * inscritos e detalhes ficam nele (o menu esconde o que a modalidade nao tem).
 */
defineOptions({ layout: AuthenticatedLayout });

defineProps({
  curso: { type: Object, required: true },
  lista_vip: { type: Object, required: true },
  pessoas: { type: Object, required: true },
  pendentes: { type: Number, default: null },
  links: { type: Object, required: true },
});
</script>

<template>
  <div class="w-full pb-8">
    <PageHeader
      :title="curso.titulo"
      description="Quem pode ver e se inscrever neste curso."
      :icon-image="moduleIcon('treinamento')"
      variant="gradient"
    />

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-[14rem_1fr]">
      <MenuCurso :curso="curso" ativo="lista-vip" :pendentes="pendentes ?? 0" :lista-vip="lista_vip" :gestao-url="links.gestao" />

      <div class="min-w-0 space-y-6">
        <ModoDeAcessoAviso :lista-vip="lista_vip" :editar-url="links.editar" />
        <BuscaPessoaListaVip :curso-id="curso.id" />
        <ColarCpfsListaVip :curso-id="curso.id" />
        <TabelaListaVip :curso-id="curso.id" :pessoas="pessoas" />
      </div>
    </div>
  </div>
</template>
