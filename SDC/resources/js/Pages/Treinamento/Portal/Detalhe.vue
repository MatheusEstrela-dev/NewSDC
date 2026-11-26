<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import SeloAcessoCurso from '@/Components/Molecules/Treinamento/SeloAcessoCurso.vue';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import EscolhaDeTurma from '@/Components/Molecules/Treinamento/EscolhaDeTurma.vue';
import InscricaoSexoModal from '@/Components/Organisms/Treinamento/InscricaoSexoModal.vue';
import { useToast } from '@/Composables/useToast';

defineOptions({ layout: AuthenticatedLayout });

const props = defineProps({
  treinamento: { type: Object, required: true },
  minhaInscricao: { type: Object, default: null },
  turmas_inscricao: { type: Array, default: () => [] },
  sexoPadrao: { type: String, default: null },
  dataNascimentoPadrao: { type: String, default: null },
});

const { show: toast } = useToast();
const qrCanvas = ref(null);

const formatDate = (dateValue) => {
  if (!dateValue) return null;
  const d = new Date(dateValue);
  if (isNaN(d.getTime())) return dateValue;
  return d.toLocaleDateString('pt-BR', { timeZone: 'UTC' });
};

async function desenharQr() {
  if (!props.minhaInscricao?.qr_code_token || !qrCanvas.value) return;
  const QRCode = (await import('qrcode')).default;
  QRCode.toCanvas(qrCanvas.value, props.minhaInscricao.qr_code_token, { width: 220 });
}

onMounted(desenharQr);
watch(() => props.minhaInscricao?.qr_code_token, desenharQr);

// vagas_total soma as turmas ativas; numero_vagas e o fallback da oferta de turma unica
const vagasTotal = computed(() => props.treinamento.vagas_total ?? props.treinamento.numero_vagas);

const modalInscricao = ref(false);

const inscrevendo = ref(false);

// O modal fica aberto ate o sucesso (o que foi digitado nao se perde); o sucesso aparece no
// banner do flash (texto vem do servidor, conforme o status).
function inscreverSe(perfil) {
  inscrevendo.value = true;
  router.post(route('portal.treinamento.inscricoes.store', props.treinamento.link_publico_slug), perfil, {
    preserveScroll: true,
    onSuccess: () => { modalInscricao.value = false; },
    onFinish: () => { inscrevendo.value = false; },
    onError: (errors) => toast(Object.values(errors)[0] || 'Não foi possível concluir a inscrição.', 'error'),
  });
}

function confirmarPresenca() {
  router.post(route('portal.treinamento.inscricoes.presenca', props.minhaInscricao.id), {}, {
    preserveScroll: true,
    onError: (errors) => toast(Object.values(errors)[0] || 'Não foi possível confirmar a presença.', 'error'),
  });
}
</script>

<template>
  <div class="max-w-2xl mx-auto">
    <img
      v-if="treinamento.capa_url"
      :src="treinamento.capa_url"
      :alt="`Capa do curso: ${treinamento.titulo}`"
      class="mb-4 aspect-[16/6] w-full rounded-lg border border-slate-200 object-cover dark:border-slate-700"
      loading="lazy"
    />
    <img
      v-else-if="treinamento.esta_publicado"
      :src="route('treinamentos.divulgacao', treinamento.id)"
      :alt="`Imagem de divulgação: ${treinamento.titulo}`"
      class="w-full rounded-lg border border-slate-200 dark:border-slate-700 mb-4"
    />

    <CardBase class="p-6">
      <div class="flex items-start justify-between mb-3 gap-3">
        <Heading :level="1" class="text-2xl font-bold text-slate-800 dark:text-slate-100">{{ treinamento.titulo }}</Heading>
        <div class="flex shrink-0 flex-wrap items-center gap-2">
          <Badge :color="treinamento.modalidade_color">{{ treinamento.modalidade_label }}</Badge>
          <SeloAcessoCurso :modo="treinamento.modo_acesso" />
        </div>
      </div>

      <Text v-if="treinamento.descricao" size="base" class="text-slate-700 dark:text-slate-300 mb-6">
        {{ treinamento.descricao }}
      </Text>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
        <div v-if="treinamento.instrutor">
          <Text size="sm" color="muted" class="mb-1">Instrutor</Text>
          <Text size="base" class="font-medium">{{ treinamento.instrutor }}</Text>
        </div>
        <div v-if="treinamento.local">
          <Text size="sm" color="muted" class="mb-1">Local</Text>
          <Text size="base" class="font-medium">{{ treinamento.local }}</Text>
        </div>
        <div v-if="treinamento.data_inicio">
          <Text size="sm" color="muted" class="mb-1">Data</Text>
          <Text size="base" class="font-medium">
            {{ formatDate(treinamento.data_inicio) }}
            <span v-if="treinamento.data_fim"> até {{ formatDate(treinamento.data_fim) }}</span>
          </Text>
        </div>
        <div>
          <Text size="sm" color="muted" class="mb-1">Carga Horária</Text>
          <Text size="base" class="font-medium">{{ treinamento.carga_horaria }}h</Text>
        </div>
        <div>
          <Text size="sm" color="muted" class="mb-1">Vagas</Text>
          <Text size="base" class="font-medium">
            <span v-if="vagasTotal">{{ treinamento.vagas_disponiveis }} de {{ vagasTotal }} disponíveis</span>
            <span v-else>Ilimitadas</span>
          </Text>
        </div>
      </div>

      <div class="pt-6 border-t border-slate-200 dark:border-slate-700">
        <EscolhaDeTurma v-if="!minhaInscricao && turmas_inscricao.length" class="mb-4" :turmas="turmas_inscricao" somente-leitura />
        <div v-if="minhaInscricao" class="space-y-4">
          <div class="flex items-center gap-3">
            <Text size="sm">Sua inscrição:</Text>
            <Badge :color="minhaInscricao.status === 'APROVADA' ? 'green' : minhaInscricao.status === 'REPROVADA' ? 'red' : 'yellow'">
              {{ minhaInscricao.status_label }}
            </Badge>
          </div>

          <Text v-if="minhaInscricao.turma?.varias" size="sm" color="muted">
            Sua turma: {{ minhaInscricao.turma.nome }} · {{ minhaInscricao.turma.rotulo_aulas }}
          </Text>

          <div v-if="minhaInscricao.status === 'APROVADA' && ['PRESENCIAL', 'SEMI_PRESENCIAL'].includes(treinamento.modalidade)" class="text-center">
            <Text size="sm" color="muted" class="mb-2">Apresente este QR Code no dia do evento/curso para confirmar sua presença.</Text>
            <canvas ref="qrCanvas" class="mx-auto rounded-lg border border-slate-200 dark:border-slate-700"></canvas>
          </div>

          <Button
            v-if="minhaInscricao.status === 'APROVADA' && treinamento.modalidade === 'EAD'"
            variant="primary"
            :href="route('portal.treinamento.cursos.sala', treinamento.link_publico_slug)"
          >
            Abrir sala de aula
          </Button>

          <Button
            v-if="minhaInscricao.status === 'APROVADA' && (treinamento.modalidade === 'ONLINE' || treinamento.presenca_autoconfirmavel) && treinamento.presenca_liberada"
            variant="success"
            @click="confirmarPresenca"
          >
            Confirmar minha presença
          </Button>

          <a
            v-if="minhaInscricao.certificado_disponivel"
            :href="route('portal.treinamento.certificados.imprimir', minhaInscricao.certificado_id)"
            target="_blank"
            class="inline-block text-sm font-medium text-blue-600 hover:underline dark:text-blue-400"
          >
            Ver / imprimir certificado
          </a>
        </div>

        <Button v-else-if="treinamento.pode_receber_inscricao" variant="primary" @click="modalInscricao = true">
          Inscrever-se
        </Button>
        <Text v-else-if="treinamento.situacao === 'PAUSADO'" size="sm" color="muted">Este curso está pausado e não recebe inscrições no momento.</Text>
        <Text v-else size="sm" color="muted">Este treinamento não está recebendo inscrições no momento.</Text>
      </div>
    </CardBase>

    <InscricaoSexoModal
      :show="modalInscricao"
      :titulo="treinamento.titulo"
      :padrao="sexoPadrao"
      :data-nascimento-padrao="dataNascimentoPadrao"
      :turmas="turmas_inscricao"
      :processando="inscrevendo"
      @fechar="modalInscricao = false"
      @confirmar="inscreverSe"
    />
  </div>
</template>
