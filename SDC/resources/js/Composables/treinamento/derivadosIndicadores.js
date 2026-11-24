/**
 * Contas do painel de indicadores feitas sobre o que o servidor ja mandou e
 * que a tela e o relatorio em PDF mostram iguais. Fonte unica: o papel nao
 * pode divergir da tela.
 */

/**
 * Media mensal de concluidos ponderada pelas capacitacoes do mes:
 * soma(concluidos x capacitacoes) / soma(capacitacoes). Mes com mais turmas
 * pesa mais; mes sem participacao tem peso 0 e nao puxa a media para baixo.
 */
export function mediaPonderadaConcluidos(porMes) {
  const { soma, pesos } = (porMes ?? []).reduce((acc, m) => {
    const peso = Number(m.capacitacoes ?? 0);
    return { soma: acc.soma + Number(m.concluidos ?? 0) * peso, pesos: acc.pesos + peso };
  }, { soma: 0, pesos: 0 });

  return pesos > 0 ? soma / pesos : 0;
}

/**
 * Ranking de REDECs: porRedec traz todas (inclusive as zeradas, para a
 * cobertura); o ranking so mostra quem teve participante, da maior para a
 * menor. Nao altera a lista recebida.
 */
export const rankingDeRedecs = (porRedec) => (porRedec ?? [])
  .filter((r) => Number(r.participantes) > 0)
  .sort((a, b) => Number(b.participantes) - Number(a.participantes));

/**
 * As duas perguntas de nota da pesquisa do curso, satisfacao geral e
 * relevancia do conteudo (RN17), com media, quantidade e distribuicao por
 * nota que o servidor ja manda.
 */
export const eixosDeSatisfacao = (satisfacao) => [
  {
    chave: 'geral',
    titulo: 'Satisfação geral',
    n: satisfacao?.n ?? 0,
    media: satisfacao?.media ?? null,
    distribuicao: satisfacao?.distribuicao ?? [],
    singular: 'avaliação',
    plural: 'avaliações',
  },
  {
    chave: 'relevancia',
    titulo: 'Relevância do conteúdo',
    n: satisfacao?.n_relevancia ?? 0,
    media: satisfacao?.media_relevancia ?? null,
    distribuicao: satisfacao?.distribuicao_relevancia ?? [],
    singular: 'resposta',
    plural: 'respostas',
  },
];

/**
 * Linhas do ranking de satisfacao num formato so. Com curso ou turma no
 * filtro compara turmas (com a versao do curso EAD); sem ele compara cursos.
 */
export const rankingDeSatisfacao = (satisfacao, porTurma) => (porTurma
  ? (satisfacao?.por_turma ?? []).map((t) => ({
    chave: `t:${t.treinamento_id}`,
    nome: t.titulo,
    versao: t.versao,
    n: t.n,
    media: t.media,
    media_relevancia: t.media_relevancia,
    comentarios: t.comentarios ?? 0,
  }))
  : (satisfacao?.por_curso ?? []).map((c, i) => ({
    chave: `c:${c.curso_id ?? `sem-${i}`}`,
    nome: c.nome,
    versao: null,
    n: c.n,
    media: c.media,
    media_relevancia: c.media_relevancia,
    comentarios: c.comentarios ?? 0,
  })));
