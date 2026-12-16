<template>
  <div class="space-y-4">
    <div v-if="erroGeral" ref="avisoDeErro" class="scroll-mt-24">
      <PaeAviso tom="erro">{{ erroGeral }}</PaeAviso>
    </div>

    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:flex-row sm:items-center sm:justify-between">
      <div class="min-w-0">
        <p class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ checklist.titulo }}</p>
        <p class="text-xs text-slate-500 dark:text-slate-400">
          {{ resumo.respondidos }} de {{ resumo.total }} respondidos<template v-if="resumo.pendencias"> · <span class="font-semibold text-red-600 dark:text-red-300">{{ resumo.pendencias }} pendência(s)</span></template><template v-if="resumo.semDescricao"> · <span class="font-semibold text-amber-700 dark:text-amber-300">{{ resumo.semDescricao }} sem descrição</span></template>
        </p>
        <div class="mt-2 h-1.5 w-full max-w-xs overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
          <div class="h-full rounded-full bg-green-600 transition-all" :style="{ width: `${percentual}%` }" />
        </div>
      </div>
      <div class="flex flex-wrap gap-1.5" role="group" aria-label="Filtrar itens">
        <button
          v-for="opcao in filtros"
          :key="opcao.id"
          type="button"
          class="rounded-full border px-3 py-1 text-xs font-medium focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
          :class="filtro === opcao.id ? 'border-blue-500 bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300' : 'border-slate-300 text-slate-600 dark:border-slate-600 dark:text-slate-300'"
          :aria-pressed="filtro === opcao.id"
          @click="filtro = opcao.id"
        >{{ opcao.rotulo }}</button>
      </div>
    </div>

    <CollapsibleSection
      v-if="checklist.pendencias"
      namespace="pae"
      :section-id="`checklist-${checklist.slug}-pendencias`"
      title="Pendências do protocolo"
      subtitle="Reúne as pendências de todas as pastas. É o que segue na notificação ao empreendedor."
      :icon="ExclamationTriangleIcon"
      :tom="checklist.pendencias.length ? 'danger' : 'success'"
      :status-text="String(checklist.pendencias.length)"
    >
      <p v-if="!checklist.pendencias.length" class="text-sm text-slate-500 dark:text-slate-400">Nenhuma pendência até agora.</p>
      <ul v-else class="divide-y divide-slate-200 dark:divide-slate-700">
        <li v-for="pendencia in checklist.pendencias" :key="pendencia.codigo" class="py-3 text-sm">
          <p class="text-slate-800 dark:text-slate-100"><span class="mr-2 font-mono text-xs font-semibold text-slate-500 dark:text-slate-400">{{ pendencia.codigo }}</span>{{ pendencia.texto }}</p>
          <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ pendencia.pasta }}<template v-if="pendencia.artigos"> · {{ pendencia.artigos }}</template></p>
          <p v-if="pendencia.observacao" class="mt-1 whitespace-pre-line text-slate-700 dark:text-slate-300">{{ pendencia.observacao }}</p>
          <Link v-else :href="route('pae.protocolo.checklist.show', { paeProtocolo: protocoloId, pasta: pendencia.pasta_slug, itens: pendencia.codigo })" class="mt-1 inline-block text-xs font-semibold text-amber-700 hover:underline dark:text-amber-300">Falta descrever o que corrigir</Link>
        </li>
      </ul>
    </CollapsibleSection>

    <CollapsibleSection
      v-for="grupo in gruposVisiveis"
      :key="`${grupo.indice}-${filtrado}`"
      namespace="pae"
      :section-id="`checklist-${checklist.slug}-${grupo.indice}${filtrado ? '-filtrado' : ''}`"
      :title="grupo.titulo"
      :icon="ClipboardDocumentCheckIcon"
      :status-text="contagem(grupo)"
      :tom="tomDoGrupo(grupo)"
      :expandido-por-padrao="filtrado || checklist.grupos.length <= 3"
      :sanfona-no-mobile="!filtrado"
      :recolher-no-mobile="!filtrado"
    >
      <PaeChecklistItem
        v-for="item in grupo.itensFiltrados"
        :key="item.codigo"
        v-model="rascunho[item.codigo]"
        :item="item"
        :somente-leitura="!podeEditar"
        :alterado="alterados.includes(item.codigo)"
        :erro="erros[item.codigo] || ''"
      />
    </CollapsibleSection>

    <p v-if="!gruposVisiveis.length" class="text-sm text-slate-500 dark:text-slate-400">Nenhum item neste filtro.</p>

    <div v-if="podeEditar" class="sticky bottom-0 z-10 flex flex-col gap-3 rounded-xl border border-slate-200 bg-white/95 p-3 backdrop-blur dark:border-slate-700 dark:bg-slate-900/95 sm:flex-row sm:items-center sm:justify-end">
      <p class="text-sm text-slate-600 dark:text-slate-300 sm:mr-auto">
        {{ alterados.length ? `${alterados.length} alteração(ões) não salva(s)` : 'Nenhuma alteração pendente' }}
      </p>
      <Button v-if="alterados.length" variant="outline" :disabled="salvando" @click="descartar">Descartar</Button>
      <Button :loading="salvando" :disabled="!alterados.length" @click="salvar">{{ salvando ? 'Salvando...' : 'Salvar checklist' }}</Button>
    </div>
    <p v-else class="text-xs text-slate-500 dark:text-slate-400">Checklist disponível somente para consulta.</p>
    <ConfirmDialog :is-open="confirmacao.aberto" v-bind="confirmacao.opcoes" @confirm="confirmar" @cancel="cancelar" />
  </div>
</template>

<script setup>
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import CollapsibleSection from '@/Components/Molecules/CollapsibleSection.vue';
import PaeAviso from '@/Components/Molecules/Pae/PaeAviso.vue';
import PaeChecklistItem from '@/Components/Organisms/Pae/Checklist/PaeChecklistItem.vue';
import { useAlteracoesNaoSalvas } from '@/Composables/core/useAlteracoesNaoSalvas';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';
import { ehPendencia, faltaDescricao, usePaeChecklist } from '@/Composables/pae/usePaeChecklist';
import { ClipboardDocumentCheckIcon, ExclamationTriangleIcon } from '@heroicons/vue/24/outline';
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';

const props = defineProps({
  protocoloId: { type: Number, required: true },
  checklist: { type: Object, required: true },
  podeEditar: { type: Boolean, default: false },
  // Codigos apontados como impedimento da proxima etapa; abrem ja filtrados.
  itensIndicados: { type: Array, default: () => [] },
});

const filtros = computed(() => [
  ...(props.itensIndicados.length ? [{ id: 'indicados', rotulo: `Indicados (${props.itensIndicados.length})` }] : []),
  { id: 'todos', rotulo: 'Todos' },
  { id: 'pendentes', rotulo: 'Sem resposta' },
  { id: 'pendencias', rotulo: 'Pendências' },
  { id: 'sem_descricao', rotulo: 'Sem descrição' },
]);

const { rascunho, alterados, resumo, salvando, erroGeral, erros, salvar, descartar } = usePaeChecklist(props.protocoloId, () => props.checklist);
const { confirmacao, pedirConfirmacao, confirmar, cancelar } = useConfirmacao();
useAlteracoesNaoSalvas(computed(() => alterados.value.length > 0), pedirConfirmacao);

// Salva-se no rodape e o aviso fica no topo: sem rolar, a recusa passa despercebida.
const avisoDeErro = ref(null);
watch(erros, async () => {
  await nextTick();
  avisoDeErro.value?.scrollIntoView({ block: 'start', behavior: 'smooth' });
});

const filtro = ref(props.itensIndicados.length ? 'indicados' : 'todos');
// Filtrado, o grupo abre sozinho: sobram poucos itens e todos interessam.
const filtrado = computed(() => filtro.value !== 'todos');

const percentual = computed(() => (resumo.value.total ? Math.round((100 * resumo.value.respondidos) / resumo.value.total) : 0));

function passaFiltro(item) {
  // Item em edicao nao some do filtro antes de salvar (ex.: marcar "Nao" e descrever a pendencia).
  if (alterados.value.includes(item.codigo)) return true;
  const valor = rascunho[item.codigo];
  if (filtro.value === 'indicados') return props.itensIndicados.includes(item.codigo);
  if (filtro.value === 'pendentes') return item.tipo === 'resposta' && !valor?.resposta;
  if (filtro.value === 'pendencias') return ehPendencia(item, valor);
  if (filtro.value === 'sem_descricao') return faltaDescricao(item, valor);
  return true;
}

const gruposVisiveis = computed(() => props.checklist.grupos
  .map((grupo, indice) => ({ ...grupo, indice, itensFiltrados: grupo.itens.filter(passaFiltro) }))
  .filter((grupo) => grupo.itensFiltrados.length));

function avaliaveis(grupo) {
  return grupo.itens.filter((item) => item.tipo === 'resposta');
}

function contagem(grupo) {
  const lista = avaliaveis(grupo);
  if (!lista.length) return '';
  return `${lista.filter((item) => rascunho[item.codigo]?.resposta).length}/${lista.length}`;
}

function tomDoGrupo(grupo) {
  if (grupo.itens.some((item) => ehPendencia(item, rascunho[item.codigo]))) return 'danger';
  const lista = avaliaveis(grupo);
  return lista.length && lista.every((item) => rascunho[item.codigo]?.resposta) ? 'success' : 'info';
}
</script>
