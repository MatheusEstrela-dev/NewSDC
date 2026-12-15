<script setup>
import { computed } from 'vue';
import BasePrintModal from '@/Components/Organisms/Print/BasePrintModal.vue';
import PrintHeader from '@/Components/Organisms/Print/Sections/PrintHeader.vue';
import PrintSection from '@/Components/Organisms/Print/Sections/PrintSection.vue';
import PrintRecibo from '@/Components/Organisms/Print/Sections/PrintRecibo.vue';

const props = defineProps({
  show: {
    type: Boolean,
    default: false,
  },
  // Linha da lista, ja traduzida pelo template (mapProtocolo).
  protocolo: {
    type: Object,
    default: null,
  },
});

defineEmits(['close']);

const PRAZOS = { ok: 'Em dia', proximo: 'Próximo do vencimento', vencido: 'Vencido', pausado: 'Pausado por diligência', sem_data: 'Sem data da FEAM' };

const documentTitle = computed(() => `Protocolo PAE - ${props.protocolo?.protocoloNumero || 'N/A'}`);
</script>

<template>
  <BasePrintModal
    :show="show"
    title="Imprimir Protocolo PAE"
    :document-title="documentTitle"
    @close="$emit('close')"
  >
    <div v-if="protocolo" class="container mx-auto">
      <div class="card border-2 border-black">
        <PrintHeader
          titulo="SISTEMA INTEGRADO DE DEFESA CIVIL"
          subtitulo="PLANO DE AÇÃO DE EMERGÊNCIA - PAE"
          :numero="protocolo.protocoloNumero"
          label-numero="PROTOCOLO"
        />

        <div class="card-body p-0">
          <PrintSection titulo="DADOS DO PROTOCOLO">
            <table class="bos-table">
              <tbody>
                <tr>
                  <td class="field-label" width="18%">NÚMERO DO PROTOCOLO</td>
                  <td class="field-value" width="32%">{{ protocolo.protocoloNumero }}</td>
                  <td class="field-label" width="20%">SITUAÇÃO</td>
                  <td class="field-value" width="30%">{{ protocolo.situacaoRotulo }}</td>
                </tr>
                <tr>
                  <td class="field-label">DATA DE ENTRADA</td>
                  <td class="field-value">{{ protocolo.dataEntrada }}</td>
                  <td class="field-label">LIMITE DE ANÁLISE</td>
                  <td class="field-value">{{ protocolo.limiteAnalise }}</td>
                </tr>
              </tbody>
            </table>
          </PrintSection>

          <PrintSection titulo="IDENTIFICAÇÃO DO PAE">
            <table class="bos-table">
              <tbody>
                <tr>
                  <td class="field-label" width="18%">EMPREENDEDOR</td>
                  <td class="field-value" colspan="3">{{ protocolo.empreendedor }}</td>
                </tr>
                <tr>
                  <td class="field-label">BARRAGEM</td>
                  <td class="field-value" width="32%">{{ protocolo.estrutura }}</td>
                  <td class="field-label" width="20%">MUNICÍPIO</td>
                  <td class="field-value" width="30%">{{ protocolo.municipio }}</td>
                </tr>
                <tr>
                  <td class="field-label">COORDENADOR DO PAE</td>
                  <td class="field-value">{{ protocolo.coordenador }}</td>
                  <td class="field-label">E-MAIL</td>
                  <td class="field-value">{{ protocolo.email }}</td>
                </tr>
              </tbody>
            </table>
          </PrintSection>

          <PrintSection titulo="ANÁLISE">
            <table class="bos-table">
              <tbody>
                <tr>
                  <td class="field-label" width="18%">ANALISTA RESPONSÁVEL</td>
                  <td class="field-value" width="32%">{{ protocolo.analista }}</td>
                  <td class="field-label" width="20%">PRAZO</td>
                  <td class="field-value" width="30%">{{ PRAZOS[protocolo.prazo] ?? '' }}</td>
                </tr>
                <tr>
                  <td class="field-label">CHECKLIST GMG 83</td>
                  <td class="field-value">{{ protocolo.checklist.respondidos }} de {{ protocolo.checklist.total }} itens respondidos</td>
                  <td class="field-label">PENDÊNCIAS</td>
                  <td class="field-value">{{ protocolo.checklist.pendencias }}</td>
                </tr>
              </tbody>
            </table>
          </PrintSection>

          <PrintRecibo
            :numero-documento="protocolo.protocoloNumero"
            tipo-documento="Protocolo PAE"
            :data-criacao="protocolo.criadoEm"
          />
        </div>
      </div>
    </div>

    <div v-else class="text-center py-12 text-gray-600 dark:text-gray-400">
      Nenhum protocolo selecionado
    </div>
  </BasePrintModal>
</template>
