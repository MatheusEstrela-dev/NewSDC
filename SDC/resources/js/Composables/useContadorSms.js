// Contagem de SMS como a operadora conta, e nao como o textarea conta.
//
// Um unico caractere fora do alfabeto GSM 03.38 (o "Ó" de GEOLÓGICO, o "ç", o
// "ã") troca a mensagem INTEIRA para UCS-2, e o segmento cai de 160 para 70
// caracteres. O texto padrao do alerta geologico tem ~120 caracteres: em GSM e
// 1 SMS, em UCS-2 sao 2. O operador precisa ver isso antes de disparar.

const GSM_BASICO = new Set(
  '@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?'
  + '¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà',
);

// Tabela de extensao: cada um ocupa 2 posicoes (ESC + caractere).
const GSM_EXTENSAO = new Set('^{}\\[~]|€\f');

const LIMITES = {
  'GSM-7': { unico: 160, parte: 153 },
  'UCS-2': { unico: 70, parte: 67 },
};

export function analisarSms(texto) {
  const valor = String(texto ?? '');
  let unidadesGsm = 0;
  let ehGsm = true;
  const foraDoGsm = new Set();

  for (const caractere of valor) {
    if (GSM_BASICO.has(caractere)) {
      unidadesGsm += 1;
    } else if (GSM_EXTENSAO.has(caractere)) {
      unidadesGsm += 2;
    } else {
      ehGsm = false;
      foraDoGsm.add(caractere);
    }
  }

  const codificacao = ehGsm ? 'GSM-7' : 'UCS-2';
  // UCS-2 conta unidade UTF-16: emoji ocupa 2, e .length ja conta assim.
  const unidades = ehGsm ? unidadesGsm : valor.length;
  const limite = LIMITES[codificacao];
  const segmentos = unidades === 0 ? 0 : (unidades <= limite.unico ? 1 : Math.ceil(unidades / limite.parte));

  return {
    codificacao,
    unidades,
    segmentos,
    porSegmento: segmentos > 1 ? limite.parte : limite.unico,
    foraDoGsm: [...foraDoGsm],
  };
}

// Quantas unidades cabem em N SMS na codificacao dada. Mensagem dividida perde
// o cabecalho de juncao em cada parte, por isso 2 SMS nao e 2 x 160.
export function capacidadeSms(codificacao, segmentos) {
  const limite = LIMITES[codificacao] ?? LIMITES['GSM-7'];
  const n = Math.max(1, Number(segmentos) || 1);

  return n === 1 ? limite.unico : limite.parte * n;
}

// Troca so os acentos, para o operador testar se cabe em 1 SMS sem eles.
// \p{M} = marcas combinantes que o NFD separa da letra (acento, cedilha, til).
export function semAcentos(texto) {
  return String(texto ?? '').normalize('NFD').replace(/\p{M}/gu, '');
}
