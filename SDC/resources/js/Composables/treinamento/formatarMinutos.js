/** Tempo de item/pasta/curso: 45 -> "45 min"; 60 -> "1h"; 90 -> "1h 30min". */
export function formatarMinutos(minutos) {
  if (minutos === null || minutos === undefined || minutos === '') return '';
  const total = Math.max(0, Math.round(Number(minutos)));
  const h = Math.floor(total / 60);
  const m = total % 60;

  if (h === 0) return `${m} min`;
  return m === 0 ? `${h}h` : `${h}h ${m}min`;
}

/** Minutos do video, arredondados para cima: a sugestao de tempo do item de video. */
export function minutosDoVideo(segundos) {
  if (!segundos) return null;
  return Math.max(1, Math.ceil(Number(segundos) / 60));
}
