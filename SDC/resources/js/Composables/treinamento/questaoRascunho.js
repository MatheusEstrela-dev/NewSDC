/**
 * Questao em edicao no navegador: o formulario da questao avulsa e a previa do "Importar de PDF
 * ou Word" usam o mesmo rascunho. Cada alternativa ganha uma chave local (o radio da correta
 * aponta para ela); `corpoDo` devolve o formato que a API grava.
 */
export const MIN_ALTERNATIVAS = 2;
export const MAX_ALTERNATIVAS = 10;
export const MAX_ENUNCIADO = 5000;
export const MAX_ALTERNATIVA = 2000;

let sequencia = 0;
const novaChave = () => `r${++sequencia}`;

export function novaAlternativa(texto = '', id = null) {
  return { chave: novaChave(), id, texto };
}

/** Rascunho a partir da questao da API (ou da lida do arquivo); sem questao, duas alternativas vazias. */
export function rascunhoDe(questao = null) {
  const origem = questao?.alternativas?.length ? questao.alternativas : [{}, {}];
  const alternativas = origem.map((alternativa) => novaAlternativa(alternativa.texto ?? '', alternativa.id ?? null));
  const correta = origem.findIndex((alternativa) => alternativa.correta);

  return {
    chave: novaChave(),
    enunciado: questao?.enunciado ?? '',
    alternativas,
    correta: correta >= 0 ? alternativas[correta].chave : null,
  };
}

/** O que falta para a questao poder ser gravada; vazio = pronta. */
export function problemasDo(rascunho) {
  const problemas = [];
  if (!rascunho.enunciado.trim()) problemas.push('Informe o enunciado da questão.');
  if (rascunho.alternativas.some((alternativa) => !alternativa.texto.trim())) problemas.push('Preencha o texto de todas as alternativas.');
  if (rascunho.alternativas.length < MIN_ALTERNATIVAS) problemas.push(`Use pelo menos ${MIN_ALTERNATIVAS} alternativas.`);
  if (!rascunho.alternativas.some((alternativa) => alternativa.chave === rascunho.correta)) problemas.push('Marque a alternativa correta.');
  return problemas;
}

export function corpoDo(rascunho) {
  return {
    enunciado: rascunho.enunciado.trim(),
    alternativas: rascunho.alternativas.map((alternativa) => ({
      ...(alternativa.id ? { id: alternativa.id } : {}),
      texto: alternativa.texto.trim(),
      correta: alternativa.chave === rascunho.correta,
    })),
  };
}
