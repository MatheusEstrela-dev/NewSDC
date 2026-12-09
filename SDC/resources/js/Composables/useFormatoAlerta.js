// Formatos do modulo Alertas, compartilhados por criacao, lista e detalhe.

export function formatarArea(km2) {
  return `${Number(km2 ?? 0).toLocaleString('pt-BR', { maximumFractionDigits: 0 })} km²`;
}

// Encosto na divisa arredonda para 0%, o que esconderia que ha intersecao: se o
// municipio esta na lista, a area toca o territorio dele.
export function formatarPercentual(valor) {
  if (valor === null || valor === undefined) {
    return '';
  }

  return Number(valor) < 1
    ? '<1%'
    : `${Number(valor).toLocaleString('pt-BR', { maximumFractionDigits: 0 })}%`;
}

export function formatarDataHora(valor) {
  if (!valor) {
    return '-';
  }

  const data = new Date(valor);

  return Number.isNaN(data.getTime())
    ? String(valor)
    : data.toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit' });
}

export function formatarVigencia(inicio, fim) {
  return inicio && fim ? `${formatarDataHora(inicio)} até ${formatarDataHora(fim)}` : '-';
}

// Mesmo formato do boletim da CEDEC: "A, B, C e D."
export function listaComoBoletim(nomes) {
  if (nomes.length === 0) {
    return '';
  }

  return nomes.length > 1
    ? `${nomes.slice(0, -1).join(', ')} e ${nomes.at(-1)}.`
    : `${nomes[0]}.`;
}
