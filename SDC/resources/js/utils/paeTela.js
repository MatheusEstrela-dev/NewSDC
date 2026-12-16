// Apoio comum das telas do PAE.
import { router } from '@inertiajs/vue3';

/** Da pasta para a lista, no acompanhamento do protocolo: e la que se decide, notifica, atribui e emite o CCPAE. */
export function abrirNaLista(protocoloId, { tipo, alvo }) {
  router.visit(route('pae.protocolos.index', { acompanhar: protocoloId, ...(tipo === 'aba' ? { aba: alvo } : {}) }));
}

// Meia-noite UTC e como o Laravel serializa colunas `date` com cast (Carbon).
const MEIA_NOITE_UTC = /^\d{4}-\d{2}-\d{2}T00:00:00(\.\d+)?Z?$/;

/**
 * Datas puras (YYYY-MM-DD) e valores a meia-noite UTC nao passam por Date, que
 * deslocaria um dia pelo fuso; so valores com horario real viram data local.
 */
export function formatarData(valor) {
  if (!valor) return '—';
  const texto = String(valor);
  if (texto.length > 10 && !MEIA_NOITE_UTC.test(texto)) {
    const data = new Date(texto);
    if (!Number.isNaN(data.getTime())) return data.toLocaleDateString('pt-BR');
  }
  const [ano, mes, dia] = texto.slice(0, 10).split('-');
  return `${dia}/${mes}/${ano}`;
}

/** Data e hora local de um instante ISO; vazio quando nao ha valor. */
export function formatarDataHora(valor) {
  return valor ? new Date(valor).toLocaleString('pt-BR') : '';
}

/** "Mineradora X · Barragem Y": de qual PAE a tela trata. */
export function subtituloDoPae(protocolo) {
  return [protocolo.empreendedor_nome, protocolo.barragem_nome].filter(Boolean).join(' · ') || 'PAE · Resolução GMG nº 83/2024';
}

/** UUID v4; `crypto.randomUUID` so existe em contexto seguro (https/localhost), entao cai para getRandomValues. */
export function novoUuid() {
  if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
