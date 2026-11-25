<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import MenuCurso from '@/Components/Organisms/Treinamento/Professor/MenuCurso.vue';
import ModoDeAcessoAviso from '@/Components/Organisms/Treinamento/ListaVip/ModoDeAcessoAviso.vue';
import BuscaPessoaListaVip from '@/Components/Organisms/Treinamento/ListaVip/BuscaPessoaListaVip.vue';
import ColarCpfsListaVip from '@/Components/Organisms/Treinamento/ListaVip/ColarCpfsListaVip.vue';
import TabelaListaVip from '@/Components/Organisms/Treinamento/ListaVip/TabelaListaVip.vue';
import { moduleIcon } from '@/Support/moduleIcons';

/**
 * Lista VIP do curso: quem pode ver e se inscrever quando o curso esta no modo
 * Privativo. Curso EAD ganha o menu da Area do Gestor; os demais tipos abrem so
 * a coluna de conteudo (sem menu).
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
    >
      <template v-if="!curso.ead" #actions>
        <Button variant="outline" size="sm" :href="links.gestao">Voltar à gestão</Button>
        <Button variant="outline" size="sm" :href="links.detalhes">Ver detalhes do curso</Button>
      </template>
    </PageHeader>

    <div :class="curso.ead ? 'mt-6 grid grid-cols-1 gap-6 lg:grid-cols-[14rem_1fr]' : 'mt-6'">
      <MenuCurso v-if="curso.ead" :curso="curso" ativo="lista-vip" :pendentes="pendentes ?? 0" :lista-vip="lista_vip" :gestao-url="links.gestao" />

      <div class="min-w-0 space-y-6">
        <ModoDeAcessoAviso :lista-vip="lista_vip" :editar-url="links.editar" />
        <BuscaPessoaListaVip :curso-id="curso.id" />
        <ColarCpfsListaVip :curso-id="curso.id" />
        <TabelaListaVip :curso-id="curso.id" :pessoas="pessoas" />
      </div>
    </div>
  </div>
</template>
