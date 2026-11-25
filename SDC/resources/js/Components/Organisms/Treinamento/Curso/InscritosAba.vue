<script setup>
/**
 * Aba Inscritos da pagina do curso: a mesma lista da gestao de inscricoes,
 * carregada so quando a aba abre. Aprova e reprova aqui; chamada, presenca e
 * liberacao de CPF continuam em Gerenciar inscricoes.
 */
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Pagination from '@/Components/Molecules/Navigation/Pagination.vue';
import BuscaDeLista from '@/Components/Molecules/Treinamento/BuscaDeLista.vue';
import InscricoesTable from '@/Components/Organisms/Treinamento/InscricoesTable.vue';
import ReprovarInscricaoModal from '@/Components/Organisms/Treinamento/ReprovarInscricaoModal.vue';
import { usePaginacaoDoRecurso } from '@/Composables/core/usePaginacaoDoRecurso';
import { usePermissions } from '@/Composables/usePermissions';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
  treinamento: { type: Object, required: true },
  // Recurso paginado; null enquanto a aba nao pediu a lista.
  inscritos: { type: Object, default: null },
});

const { can } = usePermissions();
const { show: toast } = useToast();
const pagination = usePaginacaoDoRecurso(() => props.inscritos);

// Recarga parcial: a lista, o resumo da turma e a inscricao de quem olha. O
// preserveState mantem a aba aberta depois de aprovar ou reprovar.
const RECARREGAR = ['treinamento', 'inscritos', 'minhaInscricao'];
const opcoesDaAcao = { preserveScroll: true, preserveState: true, only: RECARREGAR };

// Termo que a aba abre com ela (veio na URL); a troca de termo volta para a primeira pagina.
const termo = ref(new URLSearchParams(window.location.search).get('inscritos_busca') ?? '');

function recarregar(parametros) {
  router.reload({ only: ['inscritos'], data: parametros, preserveScroll: true });
}

const irParaPagina = (pagina) => recarregar({ inscritos_pagina: pagina });

function buscar(valor) {
  termo.value = valor;
  recarregar({ inscritos_busca: valor || undefined, inscritos_pagina: undefined });
}

function aprovar(inscricao) {
  router.post(route('treinamentos.inscricoes.aprovar', inscricao.id), {}, {
    ...opcoesDaAcao,
    onError: (errors) => toast(Object.values(errors)[0] || 'Não foi possível aprovar.', 'error'),
  });
}

// Motivo obrigatorio: coletado pelo modal (a requisicao sai de la).
const inscricaoEmReprovacao = ref(null);
</script>

<template>
  <CardBase class="p-6">
    <Heading :level="3" class="mb-4 text-lg font-semibold">Inscritos</Heading>

    <div v-if="inscritos" class="mb-4 w-full sm:max-w-sm">
      <BuscaDeLista :valor="termo" placeholder="Buscar por nome, e-mail ou CPF" @buscar="buscar" />
    </div>

    <Text v-if="!inscritos" size="sm" color="muted">Carregando os inscritos...</Text>
    <Text v-else-if="inscritos.data.length === 0" size="sm" color="muted">
      {{ termo ? 'Nenhum inscrito encontrado para esta busca.' : 'Ninguém se inscreveu ainda.' }}
    </Text>
    <template v-else>
      <InscricoesTable
        :inscricoes="inscritos.data"
        :can-aprovar="can('treinamento.inscricoes.aprovar')"
        :can-reprovar="can('treinamento.inscricoes.reprovar')"
        :usa-controle-presenca="treinamento.usa_controle_presenca"
        @aprovar="aprovar"
        @reprovar="(inscricao) => { inscricaoEmReprovacao = inscricao; }"
      />

      <div v-if="pagination" class="mt-6">
        <Pagination :pagination="pagination" @page-change="irParaPagina" />
      </div>
    </template>

    <ReprovarInscricaoModal
      :show="inscricaoEmReprovacao !== null"
      :inscricao="inscricaoEmReprovacao"
      :opcoes="opcoesDaAcao"
      @fechar="inscricaoEmReprovacao = null"
    />
  </CardBase>
</template>
