<script setup>
import ActionButton from '@/Components/Atoms/Button/ActionButton.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import CanalAlertaChip from '@/Components/Atoms/Alertas/CanalAlertaChip.vue';
import StatusAlertaBadge from '@/Components/Atoms/Alertas/StatusAlertaBadge.vue';
import ListEmptyState from '@/Components/Molecules/ListEmptyState.vue';
import Pagination from '@/Components/Molecules/Navigation/Pagination.vue';
import StatCard from '@/Components/Molecules/Statistics/StatCard.vue';
import StatCardsGrid from '@/Components/Molecules/Statistics/StatCardsGrid.vue';
import ListContainer from '@/Components/Organisms/ListContainer.vue';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import ResponsiveTable from '@/Components/Organisms/Table/ResponsiveTable.vue';
import { formatarDataHora } from '@/Composables/useFormatoAlerta';
import { usePermissions } from '@/Composables/usePermissions';
import { moduleIcon } from '@/Support/moduleIcons';
import {
  ExclamationTriangleIcon,
  InboxStackIcon,
  MegaphoneIcon,
  PencilSquareIcon,
  PlusIcon,
} from '@heroicons/vue/24/outline';
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
  // Paginator do Laravel: { data, current_page, last_page, per_page, total, from, to }.
  alertas: { type: Object, default: () => ({ data: [] }) },
  // CanalAlerta::todosParaTela(): [{ chave, rotulo, descricao, ... }].
  canais: { type: Array, default: () => [] },
  // ConsultaDeAlertas::contarPorStatus(): { total, rascunho, disparado, ... }.
  contagens: { type: Object, default: () => ({}) },
  // Status aplicados a lista: { status: ['falhou', 'parcial'] }.
  filtros: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['filtrar']);

const { can } = usePermissions();
const podeCriar = computed(() => can('alertas.disparos.create'));

/*
 * Os canais saem do config e entram na descricao do cabecalho: sao dois, fixos,
 * e cards informativos so para eles ocupavam a dobra que agora e dos filtros.
 * Na tabela cada linha diz por quais canais aquele alerta sai.
 */
const descricao = computed(() => {
  const rotulos = props.canais.map((c) => c.rotulo);
  const canais = rotulos.length > 1
    ? `${rotulos.slice(0, -1).join(', ')} e ${rotulos.at(-1)}`
    : (rotulos[0] ?? 'SMS e DCA');

  return `Disparo por ${canais}, a partir da área de risco em KML ou KMZ.`;
});

/*
 * Cards = filtros rapidos (secao 5 de 01 - Frontend). "Com falha" junta falhou
 * e parcial: nos dois algum canal recusou e o operador precisa agir, e separar
 * deixaria dois cards quase sempre zerados. Disparando (transitorio) e
 * cancelado (historico) aparecem no Total, sem card proprio.
 */
const CARDS = [
  { id: 'total', titulo: 'Total', status: [], variant: 'info', icon: InboxStackIcon },
  { id: 'rascunhos', titulo: 'Rascunhos', subtitulo: 'Montados, nada enviado', status: ['rascunho'], variant: 'warning', icon: PencilSquareIcon },
  { id: 'disparados', titulo: 'Disparados', subtitulo: 'Aceitos pelos canais', status: ['disparado'], variant: 'success', icon: MegaphoneIcon },
  { id: 'falhas', titulo: 'Com falha', subtitulo: 'Falhou ou parcial', status: ['falhou', 'parcial'], variant: 'danger', icon: ExclamationTriangleIcon },
];

const valorDo = (card) => (card.status.length
  ? card.status.reduce((soma, s) => soma + (props.contagens[s] ?? 0), 0)
  : (props.contagens.total ?? 0));

const filtroAtual = computed(() => props.filtros?.status ?? []);

// Sem anel no card ativo (convencao do projeto): quem diz o recorte e o
// subtitulo da lista, com o nome do card que o aplicou.
const rotuloDoFiltro = computed(() => {
  if (filtroAtual.value.length === 0) {
    return '';
  }

  const chave = [...filtroAtual.value].sort().join(',');
  const card = CARDS.find((c) => [...c.status].sort().join(',') === chave);

  return `Filtro: ${card?.titulo ?? filtroAtual.value.join(', ')}`;
});

const filtrar = (status) => emit('filtrar', { status, page: 1 });
const irParaPagina = (page) => emit('filtrar', { status: filtroAtual.value, page });

const linhas = computed(() => (props.alertas?.data ?? []).map((a) => ({
  ...a,
  titulo: `${a.dominio_rotulo} · ${a.nivel_rotulo}`,
  inicio: formatarDataHora(a.vigencia_inicio),
  fim: formatarDataHora(a.vigencia_fim),
  criado_em: formatarDataHora(a.created_at),
})));

const paginacao = computed(() => ({
  current_page: props.alertas?.current_page ?? 1,
  last_page: props.alertas?.last_page ?? 1,
  per_page: props.alertas?.per_page ?? 20,
  total: props.alertas?.total ?? 0,
  from: props.alertas?.from ?? null,
  to: props.alertas?.to ?? null,
}));

// Card do celular: titulo e subtitulo identificam o alerta; ficam so os campos
// que decidem se vale abrir (regra 9 de 04 - Responsividade).
const CAMPOS_MOBILE = [
  { key: 'status', label: 'Status' },
  { key: 'canais', label: 'Canais' },
  { key: 'total_municipios', label: 'Municípios' },
  { key: 'vigencia', label: 'Vigência', fullWidth: true },
];

const abrir = (alerta) => router.visit(route('alertas.show', alerta.id));
const acoesDe = (alerta) => [{ action: 'view', label: 'Ver alerta', handler: () => abrir(alerta) }];

const TH = 'whitespace-nowrap px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400';
const TD = 'px-4 py-3 align-top text-sm text-slate-600 dark:text-slate-300';
</script>

<template>
  <div class="w-full pb-8">
    <PageHeader
      title="Alertas à população"
      :description="descricao"
      :icon="MegaphoneIcon"
      :icon-image="moduleIcon('alertas')"
      variant="gradient"
    >
      <template #actions>
        <Button v-if="podeCriar" :href="route('alertas.novo')" variant="primary" size="md" :icon="PlusIcon">
          Novo alerta
        </Button>
      </template>
    </PageHeader>

    <StatCardsGrid>
      <StatCard
        v-for="card in CARDS"
        :key="card.id"
        :title="card.titulo"
        :subtitle="card.subtitulo"
        :value="valorDo(card)"
        :variant="card.variant"
        :icon="card.icon"
        clickable
        @click="filtrar(card.status)"
      />
    </StatCardsGrid>

    <div
      v-if="linhas.length === 0"
      class="rounded-xl border border-slate-200 bg-white dark:border-slate-700/50 dark:bg-slate-800/60"
    >
      <ListEmptyState
        v-if="filtroAtual.length"
        :icon="InboxStackIcon"
        title="Nenhum alerta com este status"
        helper="Use o card Total para ver todos os alertas."
      />
      <ListEmptyState
        v-else
        :icon="MegaphoneIcon"
        title="Nenhum alerta montado ainda"
        helper="Monte um alerta a partir do KML ou KMZ da área de risco: o sistema desenha o contorno e lista os municípios atingidos."
      />
    </div>

    <template v-else>
      <ResponsiveTable
        :items="linhas"
        :mobile-fields="CAMPOS_MOBILE"
        :get-item-title="(a) => a.titulo"
        :get-item-subtitle="(a) => `#${a.id} · criado em ${a.criado_em} por ${a.criado_por ?? '-'}`"
        :get-item-key="(a) => a.id"
      >
        <template #mobile-status="{ item }">
          <StatusAlertaBadge :status="item.status" :rotulo="item.status_rotulo" />
        </template>
        <template #mobile-canais="{ item }">
          <span class="flex flex-wrap gap-1">
            <CanalAlertaChip v-for="c in item.canais" :key="c.chave" :chave="c.chave" :rotulo="c.rotulo" />
          </span>
        </template>
        <template #mobile-vigencia="{ item }">
          {{ item.inicio }} até {{ item.fim }}
        </template>
        <template #mobile-actions="{ item }">
          <ActionButton module="alertas" resource="disparos" size="sm" :actions="acoesDe(item)" />
        </template>

        <template #table>
          <ListContainer title="Alertas" :icon="MegaphoneIcon" :count="paginacao.total" :subtitle="rotuloDoFiltro">
            <template v-if="filtroAtual.length" #header-actions>
              <Button variant="outline" size="sm" @click="filtrar([])">Ver todos</Button>
            </template>

            <table class="w-full text-left text-sm">
              <thead class="border-b border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-900/50">
                <tr>
                  <th :class="TH">Alerta</th>
                  <th :class="TH">Status</th>
                  <th :class="TH">Canais</th>
                  <th :class="[TH, 'text-right']">Municípios</th>
                  <th :class="TH">Vigência</th>
                  <!-- Autoria so em xl: abaixo disso a sidebar aberta deixa a
                       tabela sem largura para sete colunas. -->
                  <th :class="[TH, 'hidden xl:table-cell']">Criado</th>
                  <th :class="[TH, 'table-actions-head w-20 text-right']">
                    <span class="sr-only">Ações</span>
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                <!-- A linha inteira abre o detalhe; o botao do fim e o caminho
                     de teclado e leitor de tela. -->
                <tr
                  v-for="a in linhas"
                  :key="a.id"
                  class="table-row-solid cursor-pointer transition-colors hover:bg-slate-50 dark:hover:bg-slate-800/50"
                  @click="abrir(a)"
                >
                  <td :class="TD">
                    <span class="block font-medium text-slate-900 dark:text-slate-100">{{ a.titulo }}</span>
                    <span class="block text-xs text-slate-400">#{{ a.id }}</span>
                  </td>
                  <td :class="TD">
                    <StatusAlertaBadge :status="a.status" :rotulo="a.status_rotulo" />
                  </td>
                  <td :class="TD">
                    <span class="flex flex-wrap gap-1">
                      <CanalAlertaChip v-for="c in a.canais" :key="c.chave" :chave="c.chave" :rotulo="c.rotulo" />
                    </span>
                  </td>
                  <td :class="[TD, 'text-right font-mono tabular-nums']">{{ a.total_municipios }}</td>
                  <td :class="[TD, 'whitespace-nowrap']">
                    <span class="block">{{ a.inicio }}</span>
                    <span class="block text-xs text-slate-400">até {{ a.fim }}</span>
                  </td>
                  <td :class="[TD, 'hidden xl:table-cell']">
                    <span class="block">{{ a.criado_por ?? '-' }}</span>
                    <span class="block text-xs text-slate-400">{{ a.criado_em }}</span>
                  </td>
                  <td class="table-actions-cell w-20 px-4 py-3 text-right" @click.stop>
                    <div class="flex justify-end">
                      <ActionButton module="alertas" resource="disparos" :actions="acoesDe(a)" />
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </ListContainer>
        </template>
      </ResponsiveTable>

      <Pagination :pagination="paginacao" @page-change="irParaPagina" />
    </template>
  </div>
</template>
