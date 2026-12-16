<template>
  <ul class="space-y-2">
    <li v-for="impedimento in impedimentos" :key="impedimento.mensagem" class="text-sm">
      {{ impedimento.mensagem }}
      <span v-if="atalhosDe(impedimento).length" class="mt-1 flex flex-wrap gap-1.5">
        <Link
          v-for="atalho in atalhosDe(impedimento)"
          :key="atalho.href"
          :href="atalho.href"
          :title="atalho.titulo"
          class="rounded-full border border-slate-300 bg-white px-2 py-0.5 text-xs font-medium text-blue-700 hover:bg-blue-50 dark:border-slate-600 dark:bg-slate-900 dark:text-blue-300 dark:hover:bg-slate-800"
        >{{ atalho.rotulo }}</Link>
      </span>
    </li>
  </ul>
</template>

<script setup>
/**
 * O que falta para o protocolo andar, com atalho para onde cada falta se resolve:
 * os itens do checklist, ja filtrados, ou a aba Informacoes basicas.
 */
import { Link } from '@inertiajs/vue3';

const props = defineProps({
  impedimentos: { type: Array, required: true },
  protocoloId: { type: Number, required: true },
  // Tela em que a lista aparece: nao faz sentido um atalho para ela mesma.
  telaAtual: { type: String, default: '' },
});

const LIMITE_DE_CODIGOS = 4;

function atalhosDe({ itens, tela }) {
  if (tela === 'informacoes') {
    return props.telaAtual === tela ? [] : [{ rotulo: 'Informações básicas', href: route('pae.protocolo.informacoes', props.protocoloId) }];
  }

  const pastas = new Map();
  itens.forEach(({ codigo, pasta, pasta_slug: slug }) => {
    if (!pastas.has(slug)) pastas.set(slug, { slug, pasta, codigos: [] });
    pastas.get(slug).codigos.push(codigo);
  });
  return [...pastas.values()].map(({ slug, pasta, codigos }) => ({
    rotulo: codigos.length <= LIMITE_DE_CODIGOS ? codigos.join(', ') : `${pasta} (${codigos.length} itens)`,
    titulo: codigos.join(', '),
    href: route('pae.protocolo.checklist.show', { paeProtocolo: props.protocoloId, pasta: slug, itens: codigos.join(',') }),
  }));
}
</script>
