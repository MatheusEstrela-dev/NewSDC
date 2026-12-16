import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, shallowRef, watch } from 'vue';

/** A resposta ruim varia: quase sempre "Nao", mas em alguns itens e "Sim" (vem do servidor). */
export function ehPendencia(item, valor) {
  return !!item.desfavoravel && valor?.resposta === item.desfavoravel;
}

/** Cobrado ao avancar de etapa, nao ao salvar. */
export function faltaDescricao(item, valor) {
  return (ehPendencia(item, valor) || valor?.resposta === 'nao_aplicavel') && !valor.observacao?.trim();
}

/** Resposta que nao veio do sistema. Salvar de novo e seguro: regrava o mesmo valor. */
function avisoDeFalha(status) {
  const sufixo = 'O que você preencheu continua na tela.';
  if (!status) return `Sem conexão com o servidor: não dá para saber se gravou. Salve de novo em instantes. ${sufixo}`;
  if (status === 401 || status === 419) return `Não foi gravado: sua sessão expirou. Entre de novo em outra aba e clique em Salvar checklist aqui. ${sufixo}`;
  return `Não foi gravado: o servidor respondeu com erro (${status}). Salve de novo em instantes. ${sufixo}`;
}

// Checklist GMG 83 de uma pasta: guarda o rascunho local e envia so os itens
// alterados. `checklist` e um getter da prop do Inertia.
export function usePaeChecklist(protocoloId, checklist) {
  const salvando = ref(false);
  const erros = ref({});
  const rascunho = reactive({});
  const original = shallowRef({});

  const itens = computed(() => checklist().grupos.flatMap((grupo) => grupo.itens));

  const alterados = computed(() => Object.keys(rascunho).filter((codigo) => {
    const atual = rascunho[codigo];
    const base = original.value[codigo];
    return base && (atual.resposta !== base.resposta || atual.observacao.trim() !== base.observacao.trim());
  }));

  // Dados novos do servidor nao apagam o que o analista ainda nao salvou: depois
  // de um erro de validacao o Inertia tambem reenvia as props.
  watch(checklist, () => {
    const emEdicao = new Set(alterados.value);
    original.value = Object.fromEntries(itens.value.map((item) => [
      item.codigo,
      { resposta: item.resposta ?? null, observacao: item.observacao ?? '' },
    ]));
    Object.keys(rascunho).filter((codigo) => !original.value[codigo]).forEach((codigo) => delete rascunho[codigo]);
    Object.entries(original.value).forEach(([codigo, base]) => {
      if (!emEdicao.has(codigo)) rascunho[codigo] = { ...base };
    });
  }, { immediate: true });

  const resumo = computed(() => {
    const avaliaveis = itens.value.filter((item) => item.tipo === 'resposta');
    const respondidos = avaliaveis.filter((item) => rascunho[item.codigo]?.resposta);
    return {
      total: avaliaveis.length,
      respondidos: respondidos.length,
      pendencias: itens.value.filter((item) => ehPendencia(item, rascunho[item.codigo])).length,
      semDescricao: itens.value.filter((item) => faltaDescricao(item, rascunho[item.codigo])).length,
    };
  });

  const erroGeral = computed(() => {
    const chaves = Object.keys(erros.value);
    if (!chaves.length) return '';
    return chaves.some((chave) => rascunho[chave]) ? 'Corrija os itens destacados.' : erros.value[chaves[0]];
  });

  function salvar() {
    const codigos = alterados.value;
    if (!codigos.length || salvando.value) return;

    // Rede caida, sessao vencida ou erro do servidor nao passam pelo onError: sem isto o
    // botao so volta ao normal e parece que gravou.
    const avisarFalha = (evento) => {
      evento.preventDefault();
      erros.value = { gravacao: avisoDeFalha(evento.detail.response?.status) };
    };
    const ouvintes = ['invalid', 'exception'].map((nome) => router.on(nome, avisarFalha));

    const respostas = codigos.map((codigo) => ({ codigo, ...rascunho[codigo] }));
    router.put(route('pae.protocolo.checklist.salvar', [protocoloId, checklist().slug]), { respostas }, {
      preserveScroll: true,
      preserveState: true,
      onStart: () => { salvando.value = true; },
      onSuccess: () => { erros.value = {}; },
      onError: (recebidos) => {
        erros.value = Object.fromEntries(Object.entries(recebidos).map(([campo, mensagem]) => {
          const indice = campo.match(/^respostas\.(\d+)\./)?.[1];
          return [indice !== undefined ? codigos[Number(indice)] : campo, mensagem];
        }));
      },
      onFinish: () => {
        salvando.value = false;
        ouvintes.forEach((parar) => parar());
      },
    });
  }

  function descartar() {
    Object.entries(original.value).forEach(([codigo, base]) => { rascunho[codigo] = { ...base }; });
    erros.value = {};
  }

  return { rascunho, alterados, resumo, salvando, erroGeral, erros, salvar, descartar };
}
