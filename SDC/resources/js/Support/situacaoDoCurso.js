/**
 * Situacao do curso no card: rotulo, cor e chave, para o selo e para o filtro
 * das listas usarem a mesma regra.
 *
 * Concluido vem do backend (a avaliacao do curso e a etapa final: 100% da
 * trilha sem avaliar nao e concluido); o percentual fica de reserva.
 */
export function situacaoDoCurso(curso, modo = 'inscrito') {
  const concluido = modo === 'inscrito' && curso.aprovada
    && (curso.concluido ?? Math.round(curso.percentual) >= 100);
  const avaliacaoPendente = modo === 'inscrito' && curso.avaliacao_pendente === true;

  if (concluido) return { chave: 'concluido', texto: 'Concluído', classe: 'bg-emerald-500 text-white' };
  if (avaliacaoPendente) return { chave: 'avaliacao', texto: 'Avaliação pendente', classe: 'bg-amber-400 text-slate-900' };
  if (curso.situacao === 'PAUSADO') return { chave: 'pausado', texto: 'Pausado', classe: 'bg-amber-400 text-slate-900' };
  if (curso.situacao === 'DESATIVADO') return { chave: 'encerrado', texto: 'Encerrado', classe: 'bg-slate-500 text-white' };
  if (modo === 'professor') {
    // Presencial/evento nao tem rascunho de conteudo: o selo e o status da turma.
    if (curso.eh_ead === false) {
      return { chave: `status:${curso.status ?? curso.status_label ?? 'PLANEJADO'}`, texto: curso.status_label || 'Planejado', classe: 'bg-sky-500 text-white' };
    }
    return curso.publicado
      ? { chave: 'publicado', texto: 'Publicado', classe: 'bg-emerald-500 text-white' }
      : { chave: 'rascunho', texto: 'Rascunho', classe: 'bg-slate-500 text-white' };
  }
  if (modo === 'disponivel') return { chave: 'disponivel', texto: 'Inscrições abertas', classe: 'bg-emerald-500 text-white' };
  if (!curso.aprovada) return { chave: `inscricao:${curso.status ?? curso.status_label ?? 'PENDENTE'}`, texto: curso.status_label || 'Pendente', classe: 'bg-amber-400 text-slate-900' };
  if (curso.eh_ead === false) return { chave: 'inscrito', texto: 'Inscrito', classe: 'bg-sky-500 text-white' };
  return { chave: 'andamento', texto: 'Em andamento', classe: 'bg-sky-500 text-white' };
}
