<script setup>
import { computed } from 'vue';
import { ArrowDownTrayIcon, EyeIcon, PencilSquareIcon, TrashIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import Button from '@/Components/Atoms/Button/Button.vue';
import CapaDoMaterial from '@/Components/Molecules/Treinamento/Biblioteca/CapaDoMaterial.vue';

/*
 * Painel do material selecionado (escuro, como na referencia): capa grande, titulo,
 * tipo e tema, numeros (paginas | downloads | tamanho), descricao e as acoes.
 * Visualizar abre em nova aba; Baixar usa um link com `download`, entao uma falha
 * (429 do throttle, 404) nao tira a pessoa da pagina.
 */
const props = defineProps({
  material: { type: Object, required: true },
  gerenciar: { type: Boolean, default: false },
  // Botao de fechar (usado quando o painel esta dentro do modal).
  fechavel: { type: Boolean, default: false },
});

const emit = defineEmits(['editar', 'retirar', 'fechar']);

const numeros = computed(() => [
  { rotulo: 'Páginas', valor: props.material.paginas ?? '-' },
  { rotulo: 'Downloads', valor: props.material.downloads ?? 0 },
  { rotulo: 'Tamanho', valor: props.material.tamanho_rotulo ?? '-' },
]);

function visualizar() {
  window.open(props.material.url_visualizar, '_blank', 'noopener');
}

function baixar() {
  const link = document.createElement('a');
  link.href = props.material.url_baixar;
  link.download = props.material.arquivo_nome ?? '';
  link.rel = 'noopener';
  document.body.appendChild(link);
  link.click();
  link.remove();
}
</script>

<template>
  <section
    class="relative min-w-0 overflow-hidden rounded-2xl bg-[#0f1f3d] p-5 text-white shadow-xl dark:bg-slate-900 dark:ring-1 dark:ring-slate-700/60"
    aria-label="Detalhes do material"
  >
    <button
      v-if="fechavel"
      type="button"
      class="absolute right-3 top-3 z-10 flex h-9 w-9 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20 focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
      aria-label="Fechar detalhes"
      @click="emit('fechar')"
    >
      <XMarkIcon class="h-5 w-5" aria-hidden="true" />
    </button>

    <div class="mx-auto aspect-[3/4] w-40 overflow-hidden rounded-xl shadow-2xl ring-1 ring-white/10 sm:w-48">
      <CapaDoMaterial :material="material" tamanho="lg" />
    </div>

    <h2 class="mt-5 break-words text-center text-lg font-bold leading-snug">{{ material.titulo }}</h2>
    <p class="mt-1 text-center text-sm text-blue-200">
      {{ material.tipo_label }}<template v-if="material.tema"> · {{ material.tema }}</template>
    </p>
    <p v-if="material.visibilidade === 'RESTRITO'" class="mt-2 text-center">
      <span class="rounded-full bg-amber-400/20 px-2.5 py-0.5 text-[11px] font-semibold text-amber-200">{{ material.visibilidade_label }}</span>
    </p>

    <dl class="mt-5 grid grid-cols-3 divide-x divide-white/15 rounded-xl bg-white/5 py-3 text-center">
      <div v-for="item in numeros" :key="item.rotulo" class="min-w-0 px-2">
        <dd class="truncate text-base font-bold">{{ item.valor }}</dd>
        <dt class="mt-0.5 text-[11px] uppercase tracking-wide text-blue-200">{{ item.rotulo }}</dt>
      </div>
    </dl>

    <p v-if="material.publicado_em_rotulo" class="mt-3 text-center text-xs text-blue-200">
      Publicado em {{ material.publicado_em_rotulo }}
    </p>

    <p v-if="material.descricao" class="mt-4 whitespace-pre-line break-words text-sm leading-relaxed text-slate-200">
      {{ material.descricao }}
    </p>

    <div class="mt-6 flex flex-col gap-2">
      <Button size="lg" :icon="ArrowDownTrayIcon" full-width @click="baixar">Baixar</Button>
      <Button
        v-if="material.url_visualizar"
        variant="outline"
        size="lg"
        :icon="EyeIcon"
        full-width
        @click="visualizar"
      >
        Visualizar
      </Button>
    </div>

    <div v-if="gerenciar" class="mt-3 flex gap-2">
      <Button v-if="material.url_atualizar" variant="secondary" size="sm" :icon="PencilSquareIcon" class="flex-1" @click="emit('editar', material)">Editar</Button>
      <Button v-if="material.url_retirar" variant="danger" size="sm" :icon="TrashIcon" class="flex-1" @click="emit('retirar', material)">Retirar</Button>
    </div>
  </section>
</template>
