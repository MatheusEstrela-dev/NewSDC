/**
 * Espelho no front de ClassificacaoDeOferta (PHP) para o formulario da
 * capacitacao: decide o que mostrar antes de gravar. A classificacao que vale
 * e a do backend.
 */
const MODALIDADES_QUE_ADMITEM_TUTORIA = ['EAD'];

/** Mesma lista de TipoTreinamento::ehEvento(). */
const TIPOS_DE_EVENTO = ['SEMINARIO', 'SIMULADO', 'WORKSHOP', 'WEBINARIO'];

export function ehEvento(tipo) {
  return TIPOS_DE_EVENTO.includes(tipo);
}

/** "Com tutoria" so e opcao para EAD fora de evento (ClassificacaoDeOferta::admiteTutoria). */
export function admiteTutoria({ modalidade, tipo }) {
  return !ehEvento(tipo) && MODALIDADES_QUE_ADMITEM_TUTORIA.includes(modalidade);
}

/** Capacitacao livre: EAD fora de evento e sem tutoria (ClassificacaoDeOferta::ehLivre). */
export function ehCapacitacaoLivre({ modalidade, tipo, comTutoria }) {
  return admiteTutoria({ modalidade, tipo }) && !comTutoria;
}
