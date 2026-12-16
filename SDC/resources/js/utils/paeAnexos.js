// Apoio dos anexos do protocolo PAE: formatos aceitos, pasta sugerida pelo
// nome do arquivo e traducao da leitura do PDF para a identificacao do PAE.

// Espelha StorePaeAnexoRequest::EXTENSOES e TAMANHO_MAXIMO_KB.
export const EXTENSOES_ACEITAS = ['pdf', 'jpg', 'jpeg', 'png', 'xlsx', 'pptx', 'docx', 'kmz', 'kml', 'zip', 'shp', 'shx', 'dbf', 'prj', 'cpg', 'qix', 'qmd'];
export const TAMANHO_MAXIMO_BYTES = 150 * 1024 * 1024;

const EXTENSOES_KMZ = ['kmz', 'kml'];
const EXTENSOES_SHP = ['shp', 'shx', 'dbf', 'prj', 'cpg', 'qix', 'qmd', 'zip'];

export function extensaoDe(nome) {
  return nome.includes('.') ? nome.split('.').pop().toLowerCase() : '';
}

export function formatarTamanho(bytes) {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

/**
 * Pasta sugerida pelo nome, no padrao em que os empreendedores entregam:
 * "ANEXO C - ..." (anexos da resolucao), "ANEXO 3 - ..." (anexos internos do
 * Anexo B) e a cartografia (mapas em PDF, KMZ/KML, shapefile), que vai para a
 * pasta Mapas. E so sugestao: o analista troca antes de enviar.
 */
export function categoriaSugerida(nome, categorias, padrao = 'outros') {
  const existe = (valor) => categorias.some((c) => c.value === valor);
  const extensao = extensaoDe(nome);

  const letra = nome.match(/anexo[\s_-]*([a-j])(?![a-z])/i);
  if (letra && existe(`anexo_${letra[1].toLowerCase()}`)) return `anexo_${letra[1].toLowerCase()}`;

  const numero = nome.match(/anexo[\s_-]*([1-7])(?!\d)/i);
  if (numero && existe(`anexo_b${numero[1]}`)) return `anexo_b${numero[1]}`;

  if (EXTENSOES_KMZ.includes(extensao) && existe('mapas_kmz')) return 'mapas_kmz';
  if (EXTENSOES_SHP.includes(extensao) && existe('mapas_shp')) return 'mapas_shp';
  if (/mapa/i.test(nome) && existe('mapas')) return 'mapas';

  return existe(padrao) ? padrao : 'outros';
}

// Rotulos da leitura do PDF (chaves de LeitorDadosBasicosPae), na ordem da ficha.
export const ROTULOS_LEITURA = {
  empreendedor: 'Empreendedor',
  empreendimento: 'Empreendimento',
  barragem: 'Barragem',
  mina: 'Mina',
  metodo_alteamento: 'Método de alteamento',
  volume_reservatorio: 'Volume do reservatório',
  municipio: 'Município',
  latitude: 'Latitude',
  longitude: 'Longitude',
  tipo_rejeito: 'Tipo de rejeito',
  rejeito_toxico: 'Rejeito tóxico à saúde humana',
  extensao_zas: 'Extensão da ZAS',
  populacao_zas: 'População na ZAS',
  populacao_dificuldade_locomocao: 'População com dificuldade de locomoção',
  populacao_zss: 'População na ZSS',
  municipios_zas: 'Municípios na ZAS',
  municipios_zss: 'Municípios na ZSS',
  cursos_agua: "Cursos d'água afetados",
  edificacoes_sensiveis: 'Edificações sensíveis',
  estruturas_associadas: 'Estruturas associadas',
  data_exercicio: 'Data do exercício simulado',
};

/** Campos da identificacao do protocolo que a leitura consegue sugerir. */
export function leituraParaIdentificacao(leitura) {
  const campos = leitura?.campos ?? {};

  return Object.fromEntries(Object.entries({
    // A coluna guarda 255 caracteres; a leitura pode trazer ate 300.
    barragem_nome: campos.barragem?.slice(0, 255),
    empreendedor_nome: campos.empreendedor?.slice(0, 255),
    municipio_id: leitura?.municipio_id ?? undefined,
  }).filter(([, valor]) => valor));
}
