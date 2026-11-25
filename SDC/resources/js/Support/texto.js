/** Texto em minusculas e sem acento, para comparar o que o usuario digita. */
export const semAcento = (texto) => String(texto ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
