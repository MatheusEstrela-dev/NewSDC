<template>
  <TdapPainel :rotulo="rotulo" :titulo="titulo" :subtitulo="subtitulo">
    <ListEmptyState v-if="linhas.length === 0" :icon="icone" :title="vazioTitulo" :helper="vazioAjuda" />

    <ResponsiveTable
      v-else
      :items="linhas"
      :mobile-fields="camposMobile"
      :get-item-title="(linha) => linha[colunaPrincipal.key]"
      :get-item-subtitle="(linha) => linha.detalhe ?? ''"
      :get-item-key="(linha, indice) => indice"
    >
      <template #table>
        <div class="min-w-0 overflow-x-auto">
          <table class="w-full text-left text-xs lg:text-sm">
            <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
              <tr>
                <th class="px-4 py-2.5 font-semibold">{{ colunaPrincipal.label }}</th>
                <th v-for="coluna in colunasNumericas" :key="coluna.key" class="px-3 py-2.5 text-right font-semibold last:pr-4">{{ coluna.label }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-700/40">
              <tr v-for="(linha, indice) in linhas" :key="indice" class="text-slate-700 dark:text-slate-200">
                <td class="max-w-[22rem] px-4 py-2.5 font-medium text-slate-900 dark:text-slate-100">
                  <span class="line-clamp-2" :title="linha[colunaPrincipal.key]">{{ linha[colunaPrincipal.key] }}</span>
                  <span v-if="linha.retirado" class="ml-2 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-slate-500 dark:bg-slate-800 dark:text-slate-400">Retirado</span>
                  <span v-if="linha.detalhe" class="block text-xs font-normal text-slate-500 dark:text-slate-400">{{ linha.detalhe }}</span>
                </td>
                <td v-for="coluna in colunasNumericas" :key="coluna.key" class="px-3 py-2.5 text-right tabular-nums last:pr-4">{{ formatarNumero(linha[coluna.key]) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </ResponsiveTable>
  </TdapPainel>
</template>

<script setup>
/**
 * Tabela de contagens da secao Biblioteca do painel de indicadores. A primeira
 * coluna e o texto (material, municipio, tipo); as demais sao numeros. Ate
 * `md` vira bloco por linha (ResponsiveTable), sem rolagem lateral no celular.
 * Cada linha pode trazer `detalhe` (texto secundario) e `retirado`.
 */
import { computed } from 'vue';
import ResponsiveTable from '@/Components/Organisms/Table/ResponsiveTable.vue';
import ListEmptyState from '@/Components/Molecules/ListEmptyState.vue';
import TdapPainel from '@/Components/Molecules/Tdap/TdapPainel.vue';
import { formatarNumero } from '@/Composables/treinamento/useTemaGrafico';

const props = defineProps({
  titulo: { type: String, required: true },
  rotulo: { type: String, default: '' },
  subtitulo: { type: String, default: '' },
  icone: { type: [Object, Function], default: null },
  /** [{ key, label }]; a primeira e a coluna de texto, as demais numericas. */
  colunas: { type: Array, required: true },
  linhas: { type: Array, default: () => [] },
  vazioTitulo: { type: String, default: 'Nenhum acesso no recorte' },
  vazioAjuda: { type: String, default: 'Ajuste os filtros para ver os números.' },
});

const colunaPrincipal = computed(() => props.colunas[0]);
const colunasNumericas = computed(() => props.colunas.slice(1));
const camposMobile = computed(() => colunasNumericas.value.map((c) => ({ key: c.key, label: c.label })));
</script>
