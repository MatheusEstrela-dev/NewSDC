<script setup>
/**
 * Editor de texto rico com a barra de formatacao no estilo do grupo Fonte do Word, so o essencial:
 * desfazer, tamanho, maiusculas/minusculas, negrito, italico, sublinhado, tachado, subscrito,
 * sobrescrito, cor, realce, listas e limpar formatacao. v-model: HTML.
 *
 * Cor, realce e tamanho sao classes de paleta fixa (Support/textoRico.js), nunca estilo inline; o
 * servidor limpa o HTML de novo ao gravar e ao exibir (App\Support\Html\TextoRico).
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { onClickOutside } from '@vueuse/core';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Subscript from '@tiptap/extension-subscript';
import Superscript from '@tiptap/extension-superscript';
import {
  ArrowUturnLeftIcon, ArrowUturnRightIcon, BoldIcon, ItalicIcon, ListBulletIcon, NumberedListIcon,
  StrikethroughIcon, UnderlineIcon,
} from '@heroicons/vue/24/outline';
import { CORES, CorDoTexto, REALCES, Realce, TamanhoDoTexto, mudarTamanho, trocarCaixa } from '@/Support/textoRico';

const props = defineProps({
  modelValue: { type: String, default: '' },
  // Nome acessivel da area de texto (o rotulo do campo).
  rotulo: { type: String, default: 'Texto' },
});

const emit = defineEmits(['update:modelValue']);

// Amostras da paleta: classes aqui, no .vue, para o Tailwind gera-las.
const AMOSTRA_DA_COR = {
  vermelho: 'bg-red-600',
  laranja: 'bg-orange-500',
  verde: 'bg-emerald-600',
  azul: 'bg-blue-600',
  roxo: 'bg-violet-600',
  cinza: 'bg-slate-500',
};
const AMOSTRA_DO_REALCE = {
  amarelo: 'bg-yellow-200',
  verde: 'bg-emerald-200',
  azul: 'bg-sky-200',
  rosa: 'bg-pink-200',
};

const editor = useEditor({
  content: props.modelValue || '',
  extensions: [
    StarterKit.configure({ heading: false, code: false, codeBlock: false, blockquote: false, horizontalRule: false, link: false }),
    Subscript,
    Superscript,
    CorDoTexto,
    Realce,
    TamanhoDoTexto,
  ],
  editorProps: {
    attributes: {
      class: 'texto-rico min-h-[14rem] max-h-[28rem] overflow-y-auto px-3 py-2.5 focus:outline-none',
      role: 'textbox',
      'aria-multiline': 'true',
      'aria-label': props.rotulo,
    },
  },
  onUpdate: ({ editor: atual }) => emit('update:modelValue', atual.isEmpty ? '' : atual.getHTML()),
});

// Valor trocado por fora (o modal abre outro item): recarrega sem devolver o evento.
watch(() => props.modelValue, (novo) => {
  const atual = editor.value;
  if (!atual) return;

  const html = atual.isEmpty ? '' : atual.getHTML();
  if ((novo || '') !== html) atual.commands.setContent(novo || '', { emitUpdate: false });
});

onBeforeUnmount(() => editor.value?.destroy());

// Menus da barra (cor, realce, maiusculas): um aberto por vez; clique fora fecha.
const menu = ref(null);
const barra = ref(null);
onClickOutside(barra, () => { menu.value = null; });
const alternarMenu = (nome) => { menu.value = menu.value === nome ? null : nome; };

const ativo = (nome) => editor.value?.isActive(nome) ?? false;
const corAtual = computed(() => editor.value?.getAttributes('corDoTexto').valor ?? null);
const realceAtual = computed(() => editor.value?.getAttributes('realce').valor ?? null);

function executar(acao) {
  acao(editor.value.chain().focus()).run();
}

function marcar(nome, valor) {
  const cadeia = editor.value.chain().focus();
  (valor ? cadeia.setMark(nome, { valor }) : cadeia.unsetMark(nome)).run();
  menu.value = null;
}

function caixa(modo) {
  trocarCaixa(editor.value, modo);
  menu.value = null;
}

const classeBotao = (ligado = false) => [
  'inline-flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 transition-colors disabled:cursor-not-allowed disabled:opacity-40',
  ligado
    ? 'bg-blue-500/15 text-blue-700 dark:text-blue-300'
    : 'text-slate-600 hover:bg-slate-200 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-700 dark:hover:text-white',
];
const classeMenu = 'absolute left-0 top-full z-20 mt-1 rounded-lg border border-slate-200 bg-white p-1.5 shadow-lg dark:border-slate-700 dark:bg-slate-800';
const classeItemDoMenu = 'block w-full rounded-md px-2.5 py-1.5 text-left text-sm text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700';
</script>

<template>
  <div class="rounded-lg border border-slate-300 bg-white focus-within:border-blue-500 focus-within:ring-2 focus-within:ring-blue-500/20 dark:border-slate-700 dark:bg-slate-800">
    <div
      ref="barra"
      role="toolbar"
      aria-label="Formatação do texto"
      class="flex flex-wrap items-center gap-0.5 rounded-t-lg border-b border-slate-200 bg-slate-50 px-1.5 py-1 dark:border-slate-700 dark:bg-slate-900/50"
    >
      <button type="button" :class="classeBotao()" title="Desfazer (Ctrl+Z)" aria-label="Desfazer" :disabled="!editor?.can().undo()" @click="executar((c) => c.undo())">
        <ArrowUturnLeftIcon class="h-4 w-4" aria-hidden="true" />
      </button>
      <button type="button" :class="classeBotao()" title="Refazer (Ctrl+Y)" aria-label="Refazer" :disabled="!editor?.can().redo()" @click="executar((c) => c.redo())">
        <ArrowUturnRightIcon class="h-4 w-4" aria-hidden="true" />
      </button>

      <span class="mx-1 h-5 w-px bg-slate-300 dark:bg-slate-600" aria-hidden="true" />

      <button type="button" :class="classeBotao()" title="Diminuir o tamanho" aria-label="Diminuir o tamanho" @click="mudarTamanho(editor, -1)">
        <span class="text-[11px] font-bold" aria-hidden="true">A</span><span class="text-[10px] font-bold" aria-hidden="true">&minus;</span>
      </button>
      <button type="button" :class="classeBotao()" title="Aumentar o tamanho" aria-label="Aumentar o tamanho" @click="mudarTamanho(editor, 1)">
        <span class="text-sm font-bold" aria-hidden="true">A</span><span class="text-[10px] font-bold" aria-hidden="true">+</span>
      </button>
      <div class="relative">
        <button type="button" :class="classeBotao(menu === 'caixa')" title="Maiúsculas e minúsculas" aria-label="Maiúsculas e minúsculas" :aria-expanded="menu === 'caixa'" @click="alternarMenu('caixa')">
          <span class="text-xs font-bold" aria-hidden="true">Aa</span>
        </button>
        <div v-if="menu === 'caixa'" :class="[classeMenu, 'w-56']">
          <button type="button" :class="classeItemDoMenu" @click="caixa('maiusculas')">MAIÚSCULAS</button>
          <button type="button" :class="classeItemDoMenu" @click="caixa('minusculas')">minúsculas</button>
          <button type="button" :class="classeItemDoMenu" @click="caixa('palavras')">Primeira Letra De Cada Palavra</button>
        </div>
      </div>

      <span class="mx-1 h-5 w-px bg-slate-300 dark:bg-slate-600" aria-hidden="true" />

      <button type="button" :class="classeBotao(ativo('bold'))" title="Negrito (Ctrl+B)" aria-label="Negrito" :aria-pressed="ativo('bold')" @click="executar((c) => c.toggleBold())">
        <BoldIcon class="h-4 w-4" aria-hidden="true" />
      </button>
      <button type="button" :class="classeBotao(ativo('italic'))" title="Itálico (Ctrl+I)" aria-label="Itálico" :aria-pressed="ativo('italic')" @click="executar((c) => c.toggleItalic())">
        <ItalicIcon class="h-4 w-4" aria-hidden="true" />
      </button>
      <button type="button" :class="classeBotao(ativo('underline'))" title="Sublinhado (Ctrl+U)" aria-label="Sublinhado" :aria-pressed="ativo('underline')" @click="executar((c) => c.toggleUnderline())">
        <UnderlineIcon class="h-4 w-4" aria-hidden="true" />
      </button>
      <button type="button" :class="classeBotao(ativo('strike'))" title="Tachado (Ctrl+Shift+S)" aria-label="Tachado" :aria-pressed="ativo('strike')" @click="executar((c) => c.toggleStrike())">
        <StrikethroughIcon class="h-4 w-4" aria-hidden="true" />
      </button>
      <button type="button" :class="classeBotao(ativo('subscript'))" title="Subscrito (Ctrl+,)" aria-label="Subscrito" :aria-pressed="ativo('subscript')" @click="executar((c) => c.toggleSubscript())">
        <span class="text-xs font-semibold" aria-hidden="true">x<sub>2</sub></span>
      </button>
      <button type="button" :class="classeBotao(ativo('superscript'))" title="Sobrescrito (Ctrl+.)" aria-label="Sobrescrito" :aria-pressed="ativo('superscript')" @click="executar((c) => c.toggleSuperscript())">
        <span class="text-xs font-semibold" aria-hidden="true">x<sup>2</sup></span>
      </button>

      <span class="mx-1 h-5 w-px bg-slate-300 dark:bg-slate-600" aria-hidden="true" />

      <div class="relative">
        <button type="button" :class="classeBotao(menu === 'cor')" title="Cor da fonte" aria-label="Cor da fonte" :aria-expanded="menu === 'cor'" @click="alternarMenu('cor')">
          <span class="flex flex-col items-center leading-none" aria-hidden="true">
            <span class="text-sm font-bold">A</span>
            <span :class="['mt-0.5 h-1 w-4 rounded-full', corAtual ? AMOSTRA_DA_COR[corAtual] : 'bg-slate-400']" />
          </span>
        </button>
        <div v-if="menu === 'cor'" :class="[classeMenu, 'w-48']">
          <div class="flex flex-wrap gap-1.5 p-1">
            <button
              v-for="cor in CORES"
              :key="cor.valor"
              type="button"
              :title="cor.rotulo"
              :aria-label="`Cor ${cor.rotulo}`"
              :class="['h-6 w-6 rounded-full', AMOSTRA_DA_COR[cor.valor], corAtual === cor.valor ? 'ring-2 ring-blue-500 ring-offset-2 dark:ring-offset-slate-800' : '']"
              @click="marcar('corDoTexto', cor.valor)"
            />
          </div>
          <button type="button" :class="classeItemDoMenu" @click="marcar('corDoTexto', null)">Automática</button>
        </div>
      </div>
      <div class="relative">
        <button type="button" :class="classeBotao(menu === 'realce')" title="Realce do texto" aria-label="Realce do texto" :aria-expanded="menu === 'realce'" @click="alternarMenu('realce')">
          <span :class="['rounded px-1 text-xs font-bold text-slate-900', realceAtual ? AMOSTRA_DO_REALCE[realceAtual] : 'bg-yellow-200']" aria-hidden="true">ab</span>
        </button>
        <div v-if="menu === 'realce'" :class="[classeMenu, 'w-44']">
          <div class="flex flex-wrap gap-1.5 p-1">
            <button
              v-for="realce in REALCES"
              :key="realce.valor"
              type="button"
              :title="realce.rotulo"
              :aria-label="`Realce ${realce.rotulo}`"
              :class="['h-6 w-6 rounded-md border border-slate-300 dark:border-slate-600', AMOSTRA_DO_REALCE[realce.valor], realceAtual === realce.valor ? 'ring-2 ring-blue-500 ring-offset-2 dark:ring-offset-slate-800' : '']"
              @click="marcar('realce', realce.valor)"
            />
          </div>
          <button type="button" :class="classeItemDoMenu" @click="marcar('realce', null)">Sem realce</button>
        </div>
      </div>

      <span class="mx-1 h-5 w-px bg-slate-300 dark:bg-slate-600" aria-hidden="true" />

      <button type="button" :class="classeBotao(ativo('bulletList'))" title="Lista com marcadores (Ctrl+Shift+8)" aria-label="Lista com marcadores" :aria-pressed="ativo('bulletList')" @click="executar((c) => c.toggleBulletList())">
        <ListBulletIcon class="h-4 w-4" aria-hidden="true" />
      </button>
      <button type="button" :class="classeBotao(ativo('orderedList'))" title="Lista numerada (Ctrl+Shift+7)" aria-label="Lista numerada" :aria-pressed="ativo('orderedList')" @click="executar((c) => c.toggleOrderedList())">
        <NumberedListIcon class="h-4 w-4" aria-hidden="true" />
      </button>

      <span class="mx-1 h-5 w-px bg-slate-300 dark:bg-slate-600" aria-hidden="true" />

      <button type="button" :class="classeBotao()" title="Limpar formatação" aria-label="Limpar formatação" @click="executar((c) => c.unsetAllMarks().clearNodes())">
        <span class="text-xs font-semibold" aria-hidden="true">T<sub>x</sub></span>
      </button>
    </div>

    <EditorContent :editor="editor" />
  </div>
</template>
