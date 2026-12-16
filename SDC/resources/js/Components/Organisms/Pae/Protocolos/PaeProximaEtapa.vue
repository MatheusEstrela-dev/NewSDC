<template>
  <section v-if="etapas.length || erro" class="rounded-xl border border-blue-200 bg-blue-50/60 p-4 dark:border-blue-500/30 dark:bg-blue-500/5" aria-label="Próxima etapa do protocolo">
    <h4 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Próxima etapa</h4>
    <div v-if="erro && !etapaAberta" ref="avisoDeErro" class="mt-3 scroll-mt-24">
      <PaeAviso tom="erro">{{ erro }}</PaeAviso>
    </div>

    <ul class="mt-3 space-y-3">
      <li v-for="etapa in etapas" :key="chaveDe(etapa)" class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
          <p class="min-w-0 text-sm font-medium text-slate-800 dark:text-slate-100">
            {{ etapa.rotulo }}
            <span v-if="!etapa.liberada" class="ml-1 text-xs font-normal text-amber-700 dark:text-amber-300">ainda não liberada</span>
          </p>
          <Button
            class="w-full flex-shrink-0 sm:w-auto"
            size="sm"
            :variant="etapa.variante"
            :disabled="form.processing || (!etapa.liberada && etapa.tipo !== 'aba')"
            @click="acionar(etapa)"
          >{{ etapa.tipo === 'aba' ? 'Abrir' : etapa.rotulo }}</Button>
        </div>

        <p v-if="etapa.aviso" class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ etapa.aviso }}</p>

        <ul v-if="etapa.impedimentos.length" class="mt-2 space-y-2 border-t border-slate-200 pt-2 dark:border-slate-700">
          <li v-for="impedimento in etapa.impedimentos" :key="impedimento.mensagem" class="text-sm text-slate-700 dark:text-slate-300">
            {{ impedimento.mensagem }}
            <span v-if="impedimento.itens.length" class="mt-1 flex flex-wrap gap-1.5">
              <Link
                v-for="grupo in porPasta(impedimento.itens)"
                :key="grupo.slug"
                :href="route('pae.protocolo.checklist.show', { paeProtocolo: protocoloId, pasta: grupo.slug, itens: grupo.codigos.join(',') })"
                class="rounded-full border border-slate-300 px-2 py-0.5 text-xs font-medium text-blue-700 hover:bg-blue-50 dark:border-slate-600 dark:text-blue-300 dark:hover:bg-slate-800"
                :title="grupo.codigos.join(', ')"
              >{{ rotuloDoGrupo(grupo) }}</Link>
            </span>
            <Link
              v-if="impedimento.tela === 'informacoes'"
              :href="route('pae.protocolo.informacoes', protocoloId)"
              class="mt-1 inline-block rounded-full border border-slate-300 px-2 py-0.5 text-xs font-medium text-blue-700 hover:bg-blue-50 dark:border-slate-600 dark:text-blue-300 dark:hover:bg-slate-800"
            >Informações básicas</Link>
          </li>
        </ul>

        <form v-if="etapaAberta === etapa" class="mt-3 space-y-3 border-t border-slate-200 pt-3 dark:border-slate-700" @submit.prevent="enviar(etapa)">
          <FormTextarea v-model="form.obs" :label="etapa.exige_obs ? 'Justificativa' : 'Observação (opcional)'" :required="etapa.exige_obs" :rows="3" :maxlength="500" :error="erro" />
          <div class="flex justify-end gap-2">
            <Button size="sm" variant="outline" :disabled="form.processing" @click="fechar">Cancelar</Button>
            <Button type="submit" size="sm" :variant="etapa.variante" :loading="form.processing" :disabled="etapa.exige_obs && form.obs.trim().length < 10">Confirmar</Button>
          </div>
        </form>
      </li>
    </ul>

  </section>
</template>

<script setup>
/**
 * O que falta para o protocolo andar e o botao que o faz andar. As etapas e os
 * impedimentos vem do servidor (ProximasEtapas); aqui nao ha regra.
 */
import Button from '@/Components/Atoms/Button/Button.vue';
import FormTextarea from '@/Components/Molecules/Form/FormTextarea.vue';
import PaeAviso from '@/Components/Molecules/Pae/PaeAviso.vue';
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

const props = defineProps({
  acompanhamento: { type: Object, default: null },
  protocoloId: { type: Number, required: true },
});
// `abrir` leva {tipo, alvo}: aba do acompanhamento, atribuicao ou CCPAE.
// `pendente` diz se ha justificativa digitada e nao enviada.
const emit = defineEmits(['abrir', 'atualizado', 'pendente']);

const LIMITE_DE_CODIGOS = 4;

const etapas = computed(() => props.acompanhamento?.proximas_etapas ?? []);
const form = useForm({ novo_status: '', obs: '' });
const erro = computed(() => form.errors.obs || form.errors.status || form.errors.protocolo);

// Guarda a chave, nao a etapa: depois de uma recusa o servidor manda outra lista, e
// a etapa que deixou de estar liberada fecha o formulario mas mantem o motivo na tela.
const aberta = ref('');
const chaveDe = (etapa) => `${etapa.tipo}:${etapa.alvo}:${etapa.rotulo}`;
const etapaAberta = computed(() => etapas.value.find((etapa) => etapa.liberada && chaveDe(etapa) === aberta.value) ?? null);
watch(() => !!etapaAberta.value && form.obs.trim() !== '', (pendente) => emit('pendente', pendente));

const avisoDeErro = ref(null);
watch(avisoDeErro, (aviso) => aviso?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }));

function porPasta(itens) {
  const grupos = new Map();
  itens.forEach(({ codigo, pasta, pasta_slug: slug }) => {
    if (!grupos.has(slug)) grupos.set(slug, { slug, pasta, codigos: [] });
    grupos.get(slug).codigos.push(codigo);
  });
  return [...grupos.values()];
}

function rotuloDoGrupo({ pasta, codigos }) {
  return codigos.length <= LIMITE_DE_CODIGOS ? codigos.join(', ') : `${pasta} (${codigos.length} itens)`;
}

function acionar(etapa) {
  form.clearErrors();
  if (['aba', 'atribuir', 'ccpae'].includes(etapa.tipo)) {
    emit('abrir', { tipo: etapa.tipo, alvo: etapa.alvo });
    return;
  }
  form.obs = '';
  aberta.value = chaveDe(etapa);
}

function fechar() {
  aberta.value = '';
  form.reset();
  form.clearErrors();
}

function enviar(etapa) {
  const url = etapa.tipo === 'rota'
    ? route(etapa.alvo, props.protocoloId)
    : route('pae.protocolos.status', props.protocoloId);
  form.novo_status = etapa.tipo === 'status' ? etapa.alvo : '';
  form.post(url, {
    preserveScroll: true,
    preserveState: true,
    onSuccess: fechar,
    // Recusado ou aceito, o que esta na tela pode ter mudado.
    onFinish: () => emit('atualizado'),
  });
}
</script>
