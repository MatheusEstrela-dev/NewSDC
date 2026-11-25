import { computed, ref, unref, watch } from 'vue';
import { situacaoDoCurso } from '@/Support/situacaoDoCurso';
import { semAcento } from '@/Support/texto';

const TODAS = 'todas';

/**
 * Filtro das listas de cursos de uma pasta: texto (sem acento) e situacao.
 * As opcoes nascem das situacoes presentes na lista, com a contagem; trocar de
 * pasta limpa o que estava digitado.
 *
 * @param {() => Array} cursos lista principal (recebe o filtro de situacao)
 * @param {string} modo modo do card ('inscrito', 'professor', ...)
 * @param {() => Array} [outros] lista que so responde a busca (ex.: disponiveis)
 * @param {() => unknown} [chavePasta] muda junto com a pasta aberta
 */
export function useFiltroDeCursos(cursos, modo = 'inscrito', outros = null, chavePasta = null) {
  const busca = ref('');
  const situacao = ref(TODAS);

  const combina = (curso) => {
    const termo = semAcento(busca.value).trim();
    if (termo === '') return true;

    return semAcento([curso.titulo, curso.descricao, curso.instrutor, curso.tipo_label, curso.modalidade_label].filter(Boolean).join(' ')).includes(termo);
  };

  const comTexto = computed(() => unref(cursos()).filter(combina));
  const filtrados = computed(() => comTexto.value.filter((c) => situacao.value === TODAS || situacaoDoCurso(c, modo).chave === situacao.value));
  const outrosFiltrados = computed(() => (outros ? unref(outros()).filter(combina) : []));

  const opcoes = computed(() => {
    const contagem = new Map();
    for (const curso of comTexto.value) {
      const { chave, texto } = situacaoDoCurso(curso, modo);
      contagem.set(chave, { chave, rotulo: texto, total: (contagem.get(chave)?.total ?? 0) + 1 });
    }

    return [{ chave: TODAS, rotulo: 'Todas', total: comTexto.value.length }, ...contagem.values()];
  });

  // A situacao escolhida sumiu da lista (busca ou troca de pasta): volta para todas.
  watch(opcoes, (lista) => {
    if (situacao.value !== TODAS && !lista.some((o) => o.chave === situacao.value)) situacao.value = TODAS;
  });

  if (chavePasta) {
    watch(chavePasta, () => { busca.value = ''; situacao.value = TODAS; });
  }

  return { busca, situacao, opcoes, filtrados, outrosFiltrados };
}
