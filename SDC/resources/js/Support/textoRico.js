/**
 * Texto rico da barra de formatacao (EditorDeTexto): paleta fechada e as marcas do TipTap.
 *
 * Cor, realce e tamanho viram classes (`tt-cor-*`, `tt-realce-*`, `tt-tam-*`), nunca estilo
 * inline: o servidor (App\Support\Html\TextoRico) so aceita estas, e o CSS delas fica em
 * resources/css/components/texto-rico.css. Mudou a paleta, muda nos tres lugares. As amostras de
 * cor da barra ficam no EditorDeTexto.vue: o Tailwind so varre .vue.
 */
import { Mark, mergeAttributes } from '@tiptap/vue-3';

export const CORES = [
  { valor: 'vermelho', rotulo: 'Vermelho' },
  { valor: 'laranja', rotulo: 'Laranja' },
  { valor: 'verde', rotulo: 'Verde' },
  { valor: 'azul', rotulo: 'Azul' },
  { valor: 'roxo', rotulo: 'Roxo' },
  { valor: 'cinza', rotulo: 'Cinza' },
];

export const REALCES = [
  { valor: 'amarelo', rotulo: 'Amarelo' },
  { valor: 'verde', rotulo: 'Verde' },
  { valor: 'azul', rotulo: 'Azul' },
  { valor: 'rosa', rotulo: 'Rosa' },
];

// Do menor para o maior; 'normal' e a ausencia da marca.
export const TAMANHOS = ['pequeno', 'normal', 'grande', 'maior'];

const valorDaClasse = (elemento, prefixo, valores) => {
  const classe = [...elemento.classList].find((nome) => nome.startsWith(`${prefixo}-`));
  const valor = classe?.slice(prefixo.length + 1);

  return valores.includes(valor) ? valor : null;
};

/**
 * Marca de uma classe `{prefixo}-{valor}` num elemento (span ou mark). `consuming: false` deixa
 * um mesmo span trazer cor e tamanho de uma vez (HTML colado ou antigo).
 */
function marcaDeClasse({ nome, tag, prefixo, valores }) {
  return Mark.create({
    name: nome,

    addAttributes() {
      return {
        valor: {
          default: null,
          parseHTML: (elemento) => valorDaClasse(elemento, prefixo, valores),
          renderHTML: (atributos) => (atributos.valor ? { class: `${prefixo}-${atributos.valor}` } : {}),
        },
      };
    },

    parseHTML() {
      return [{
        tag: `${tag}[class]`,
        consuming: false,
        getAttrs: (elemento) => (valorDaClasse(elemento, prefixo, valores) ? null : false),
      }];
    },

    renderHTML({ HTMLAttributes }) {
      return [tag, mergeAttributes(HTMLAttributes), 0];
    },
  });
}

export const CorDoTexto = marcaDeClasse({ nome: 'corDoTexto', tag: 'span', prefixo: 'tt-cor', valores: CORES.map((c) => c.valor) });
export const Realce = marcaDeClasse({ nome: 'realce', tag: 'mark', prefixo: 'tt-realce', valores: REALCES.map((r) => r.valor) });
export const TamanhoDoTexto = marcaDeClasse({ nome: 'tamanhoDoTexto', tag: 'span', prefixo: 'tt-tam', valores: TAMANHOS.filter((t) => t !== 'normal') });

/** Um degrau acima ou abaixo na escala de tamanhos, a partir do tamanho do trecho selecionado. */
export function mudarTamanho(editor, passo) {
  const atual = editor.getAttributes('tamanhoDoTexto').valor ?? 'normal';
  const indice = Math.min(TAMANHOS.length - 1, Math.max(0, TAMANHOS.indexOf(atual) + passo));
  const novo = TAMANHOS[indice];
  const cadeia = editor.chain().focus();

  (novo === 'normal' ? cadeia.unsetMark('tamanhoDoTexto') : cadeia.setMark('tamanhoDoTexto', { valor: novo })).run();
}

const CAIXAS = {
  maiusculas: (texto) => texto.toLocaleUpperCase('pt-BR'),
  minusculas: (texto) => texto.toLocaleLowerCase('pt-BR'),
  // Primeira letra de cada palavra.
  palavras: (texto) => texto
    .toLocaleLowerCase('pt-BR')
    .replace(/(^|[\s([{"'“‘-])(\p{L})/gu, (_, antes, letra) => antes + letra.toLocaleUpperCase('pt-BR')),
};

/** Maiusculas/minusculas do trecho selecionado, mantendo a formatacao de cada pedaco. */
export function trocarCaixa(editor, modo) {
  const { state, view } = editor;
  const { from, to, empty } = state.selection;
  const transformar = CAIXAS[modo];

  if (empty || !transformar) return;

  const tr = state.tr;
  state.doc.nodesBetween(from, to, (no, posicao) => {
    if (!no.isText) return;

    const inicio = Math.max(from, posicao);
    const fim = Math.min(to, posicao + no.nodeSize);
    const trecho = no.text.slice(inicio - posicao, fim - posicao);
    const novo = transformar(trecho);

    if (novo !== trecho) {
      tr.replaceWith(tr.mapping.map(inicio), tr.mapping.map(fim), state.schema.text(novo, no.marks));
    }
  });

  if (tr.docChanged) {
    view.dispatch(tr);
    editor.commands.focus();
  }
}
