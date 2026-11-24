<script setup>
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { StarIcon } from '@heroicons/vue/24/outline';
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import ListEmptyState from '@/Components/Molecules/ListEmptyState.vue';
import Pagination from '@/Components/Molecules/Navigation/Pagination.vue';
import ResponsiveTable from '@/Components/Organisms/Table/ResponsiveTable.vue';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';

const props = defineProps({
  cursoId: { type: Number, required: true },
  pessoas: { type: Object, required: true },
});

const SEM_CONTA = 'Sem conta ainda';

const CAMPOS_MOBILE = [
  { key: 'cpf_mascarado', label: 'CPF' },
  { key: 'tipo', label: 'Tipo' },
  { key: 'inscrito_texto', label: 'Inscrito' },
  { key: 'adicionado_texto', label: 'Adicionado em' },
];

const TH = 'whitespace-nowrap px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400';
const TD = 'px-4 py-2.5 text-sm text-slate-700 dark:text-slate-200';

const { confirmacao, pedirConfirmacao, confirmar, cancelar } = useConfirmacao();

const linhas = computed(() => (props.pessoas?.data ?? []).map((p) => ({
  ...p,
  inscrito_texto: p.inscrito ? 'Sim' : 'Não',
  adicionado_texto: p.adicionado_por ? `${p.adicionado_em} · por ${p.adicionado_por}` : p.adicionado_em,
})));

const paginacao = computed(() => props.pessoas?.meta ?? null);
const temPaginas = computed(() => (paginacao.value?.last_page ?? 1) > 1);

// Vazio de verdade so quando a lista toda esta vazia (meta.total), nao quando a pagina atual ficou sem linhas.
const listaVazia = computed(() => (paginacao.value ? paginacao.value.total === 0 : linhas.value.length === 0));

const corDoTipo = (tipo) => {
  if (tipo === 'SERVIDOR') return 'blue';
  if (tipo === 'CIDADAO') return 'purple';

  return 'slate';
};

function irParaPagina(page) {
  router.get(route('treinamentos.gestor.lista-vip', props.cursoId), { page }, {
    preserveState: true,
    preserveScroll: true,
    only: ['pessoas'],
  });
}

// Removeu a ultima linha de uma pagina que nao e a primeira: volta para a pagina anterior.
function voltarSeAPaginaEsvaziou() {
  const meta = paginacao.value;

  if (linhas.value.length === 0 && meta && meta.total > 0 && meta.current_page > 1) {
    irParaPagina(Math.min(meta.current_page - 1, meta.last_page));
  }
}

function remover(linha) {
  pedirConfirmacao({
    title: 'Remover da lista VIP',
    message: `Remover ${linha.nome ?? `o CPF ${linha.cpf_mascarado}`} da lista?`,
    description: linha.inscrito
      ? 'Esta pessoa já está inscrita no curso e continua inscrita.'
      : 'Ela deixa de ver o curso enquanto o curso estiver no modo Privativo.',
    variant: 'danger',
    confirmText: 'Remover',
  }, () => router.delete(
    route('treinamentos.gestor.lista-vip.pessoas.destroy', { treinamento: props.cursoId, entrada: linha.id }),
    { preserveScroll: true, onSuccess: voltarSeAPaginaEsvaziou },
  ));
}
</script>

<template>
  <div class="min-w-0">
    <ListEmptyState
      v-if="listaVazia"
      :icon="StarIcon"
      title="Ninguém na lista ainda"
      helper="Adicione pessoas pela busca ou colando CPFs."
    />

    <template v-else>
      <ResponsiveTable
        :items="linhas"
        :mobile-fields="CAMPOS_MOBILE"
        :get-item-title="(l) => l.nome ?? SEM_CONTA"
        :get-item-subtitle="() => ''"
        :get-item-key="(l) => l.id"
      >
        <template #mobile-tipo="{ item }">
          <Badge :cor="corDoTipo(item.tipo)" size="sm">{{ item.tipo_label }}</Badge>
        </template>

        <template #mobile-actions="{ item }">
          <Button size="sm" variant="outline" @click="remover(item)">Remover</Button>
        </template>

        <template #table>
          <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700">
              <thead class="bg-slate-50 dark:bg-slate-800/60">
                <tr>
                  <th :class="TH">Pessoa</th>
                  <th :class="TH">CPF</th>
                  <th :class="TH">Tipo</th>
                  <th :class="TH">Inscrito</th>
                  <th :class="TH">Adicionado em</th>
                  <th :class="[TH, 'text-right']"><span class="sr-only">Ações</span></th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="linha in linhas" :key="linha.id">
                  <td :class="[TD, 'max-w-xs truncate font-medium']" :title="linha.nome ?? SEM_CONTA">{{ linha.nome ?? SEM_CONTA }}</td>
                  <td :class="[TD, 'whitespace-nowrap tabular-nums']">{{ linha.cpf_mascarado }}</td>
                  <td :class="TD"><Badge :cor="corDoTipo(linha.tipo)" size="sm">{{ linha.tipo_label }}</Badge></td>
                  <td :class="TD">{{ linha.inscrito_texto }}</td>
                  <td :class="TD">
                    <span class="whitespace-nowrap">{{ linha.adicionado_em }}</span>
                    <span v-if="linha.adicionado_por" class="block text-xs text-slate-500 dark:text-slate-400">por {{ linha.adicionado_por }}</span>
                  </td>
                  <td :class="[TD, 'text-right']">
                    <Button size="sm" variant="outline" @click="remover(linha)">Remover</Button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </ResponsiveTable>

      <Pagination v-if="temPaginas" class="mt-4" :pagination="paginacao" @page-change="irParaPagina" />
    </template>

    <ConfirmDialog :is-open="confirmacao.aberto" v-bind="confirmacao.opcoes" @confirm="confirmar" @cancel="cancelar" />
  </div>
</template>
