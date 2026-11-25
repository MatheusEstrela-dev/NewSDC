<script setup>
/**
 * Aba Certificados da pagina do curso: a mesma lista da pagina de certificados,
 * carregada so quando a aba abre. Reemitir e cancelar funcionam aqui.
 */
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Pagination from '@/Components/Molecules/Navigation/Pagination.vue';
import CancelarCertificadoModal from '@/Components/Organisms/Treinamento/CancelarCertificadoModal.vue';
import CertificadosList from '@/Components/Organisms/Treinamento/CertificadosList.vue';
import { usePaginacaoDoRecurso } from '@/Composables/core/usePaginacaoDoRecurso';
import { usePermissions } from '@/Composables/usePermissions';

const props = defineProps({
  // Recurso paginado; null enquanto a aba nao pediu a lista.
  certificados: { type: Object, default: null },
});

const { can } = usePermissions();
const pagination = usePaginacaoDoRecurso(() => props.certificados);

const opcoesDaAcao = { preserveScroll: true, preserveState: true, only: ['certificados'] };

function irParaPagina(pagina) {
  router.reload({ only: ['certificados'], data: { certificados_pagina: pagina }, preserveScroll: true });
}

// O resultado (sucesso ou recusa) vem no aviso do servidor.
const reemitir = (certificado) => router.post(route('treinamentos.certificados.reemitir', certificado.id), {}, opcoesDaAcao);

const certificadoACancelar = ref(null);
const cancelando = ref(false);
const erroCancelamento = ref(null);

function abrirCancelamento(certificado) {
  erroCancelamento.value = null;
  certificadoACancelar.value = certificado;
}

function fecharCancelamento() {
  certificadoACancelar.value = null;
}

function cancelar(motivo) {
  cancelando.value = true;
  router.post(route('treinamentos.certificados.cancelar', certificadoACancelar.value.id), { motivo }, {
    ...opcoesDaAcao,
    onSuccess: fecharCancelamento,
    onError: (erros) => { erroCancelamento.value = erros.motivo || 'Não foi possível cancelar o certificado.'; },
    onFinish: () => { cancelando.value = false; },
  });
}
</script>

<template>
  <CardBase class="p-6">
    <Heading :level="3" class="mb-4 text-lg font-semibold">Certificados</Heading>

    <Text v-if="!certificados" size="sm" color="muted">Carregando os certificados...</Text>
    <Text v-else-if="certificados.data.length === 0" size="sm" color="muted">Nenhum certificado emitido ainda.</Text>
    <template v-else>
      <CertificadosList
        :certificados="certificados.data"
        :can-reemitir="can('treinamento.certificados.reemitir')"
        :can-cancelar="can('treinamento.certificados.cancelar')"
        @reemitir="reemitir"
        @cancelar="abrirCancelamento"
      />

      <div v-if="pagination" class="mt-6">
        <Pagination :pagination="pagination" @page-change="irParaPagina" />
      </div>
    </template>

    <CancelarCertificadoModal
      :show="certificadoACancelar !== null"
      :certificado="certificadoACancelar"
      :processando="cancelando"
      :erro="erroCancelamento"
      @fechar="fecharCancelamento"
      @confirmar="cancelar"
    />
  </CardBase>
</template>
