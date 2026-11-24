<script setup>
import { ref, computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import Label from '@/Components/Atoms/Typography/Label.vue';
import { useBuscaSobDemanda } from '@/Composables/ui/useBuscaSobDemanda';

const props = defineProps({
  cursoId: { type: Number, required: true },
});

const MINIMO = 3;
const ID_CAMPO = 'lista-vip-busca';

const termo = ref('');
const { resultados, carregando, falhou, buscar } = useBuscaSobDemanda(
  () => route('treinamentos.gestor.lista-vip.busca', props.cursoId),
  { minimo: MINIMO },
);

const page = usePage();
const erroPessoa = computed(() => page.props.errors?.pessoa ?? null);

const curto = computed(() => termo.value.trim().length < MINIMO);
const vazio = computed(() => !curto.value && !carregando.value && !falhou.value && resultados.value.length === 0);

function aoDigitar(evento) {
  termo.value = evento.target.value;
  buscar(termo.value);
}

// Ao adicionar, refaz a busca para o botao do resultado virar "Ja esta na lista".
function adicionar(pessoa) {
  router.post(
    route('treinamentos.gestor.lista-vip.pessoas.store', props.cursoId),
    { tipo: pessoa.tipo, id: pessoa.id },
    {
      preserveScroll: true,
      onSuccess: () => buscar(termo.value),
    },
  );
}

const corDoTipo = (tipo) => (tipo === 'SERVIDOR' ? 'blue' : 'purple');
</script>

<template>
  <CardBase>
    <Label :for-id="ID_CAMPO">Buscar pessoa</Label>
    <input
      :id="ID_CAMPO"
      type="text"
      autocomplete="off"
      :value="termo"
      placeholder="Nome ou CPF de servidor ou cidadão"
      class="mt-1 w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm text-slate-900 outline-none transition-colors placeholder:text-slate-400 hover:border-slate-400 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 dark:border-slate-700/50 dark:bg-slate-900/50 dark:text-slate-200 dark:placeholder:text-slate-500 dark:hover:border-slate-600"
      @input="aoDigitar"
    >

    <p v-if="erroPessoa" role="alert" class="mt-2 text-sm text-red-600 dark:text-red-400">{{ erroPessoa }}</p>

    <div class="mt-2 text-sm" aria-live="polite">
      <p v-if="falhou" role="alert" class="text-red-600 dark:text-red-400">Não foi possível buscar agora.</p>
      <p v-else-if="termo.trim() !== '' && curto" class="text-slate-500 dark:text-slate-400">Digite ao menos 3 letras ou números.</p>
      <p v-else-if="carregando" class="text-slate-500 dark:text-slate-400">Buscando...</p>
      <p v-else-if="vazio" class="text-slate-500 dark:text-slate-400">
        Ninguém encontrado. Quem ainda não tem conta entra pelo CPF, em Colar CPFs.
      </p>
    </div>

    <ul v-if="resultados.length > 0" class="mt-2 divide-y divide-slate-100 dark:divide-slate-800">
      <li
        v-for="pessoa in resultados"
        :key="`${pessoa.tipo}-${pessoa.id}`"
        class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2"
      >
        <span class="min-w-0 flex-1 basis-40 truncate font-medium text-slate-800 dark:text-slate-100" :title="pessoa.nome">{{ pessoa.nome }}</span>
        <Badge :cor="corDoTipo(pessoa.tipo)" size="sm">{{ pessoa.tipo_label }}</Badge>
        <span class="text-sm tabular-nums text-slate-500 dark:text-slate-400">{{ pessoa.cpf_mascarado }}</span>
        <Button v-if="pessoa.na_lista" size="sm" variant="outline" disabled>Já está na lista</Button>
        <Button v-else size="sm" variant="outline" @click="adicionar(pessoa)">Adicionar</Button>
      </li>
    </ul>
  </CardBase>
</template>
