import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';

/**
 * Pede confirmacao antes de sair de uma tela com alteracoes nao salvas: na
 * navegacao do Inertia, no Voltar/Avancar do navegador e ao fechar ou recarregar
 * a aba.
 *
 * So intercepta visitas GET completas: envio de formulario e recarga parcial
 * (`only`) nao descartam o que esta na tela.
 *
 * @param {import('vue').Ref<boolean>} pendente
 * @param {(opcoes: object, aoConfirmar: () => void) => void} pedirConfirmacao  De useConfirmacao.
 */
export function useAlteracoesNaoSalvas(pendente, pedirConfirmacao) {
  let saidaLiberada = false;
  let pararDeOuvir = null;

  function pedirSaida(sair) {
    pedirConfirmacao({
      title: 'Alterações não salvas',
      message: 'Há alterações não salvas nesta tela. Sair sem salvar?',
      variant: 'warning',
      confirmText: 'Sair sem salvar',
      cancelText: 'Continuar aqui',
    }, () => {
      saidaLiberada = true;
      sair();
    });
  }

  function aoNavegar(evento) {
    const { visit } = evento.detail;
    if (saidaLiberada || !pendente.value || visit.method !== 'get' || visit.prefetch || visit.only?.length) return;

    evento.preventDefault();
    pedirSaida(() => router.visit(visit.url, { preserveScroll: visit.preserveScroll }));
  }

  // O Voltar nao passa pelo `before`: no popstate o Inertia ja trocou a tela. A
  // Navigation API avisa antes; em navegador sem ela o Voltar segue sem pergunta.
  // Voltar para outro documento recarrega a pagina e cai no `beforeunload`.
  function aoPercorrerHistorico(evento) {
    if (evento.navigationType !== 'traverse' || !evento.cancelable || !evento.destination.sameDocument) return;
    if (saidaLiberada || !pendente.value) return;

    evento.preventDefault();
    const { key } = evento.destination;
    pedirSaida(() => window.navigation.traverseTo(key));
  }

  function aoFechar(evento) {
    if (pendente.value) evento.preventDefault();
  }

  onMounted(() => {
    pararDeOuvir = router.on('before', aoNavegar);
    window.addEventListener('beforeunload', aoFechar);
    window.navigation?.addEventListener('navigate', aoPercorrerHistorico);
  });

  onBeforeUnmount(() => {
    pararDeOuvir?.();
    window.removeEventListener('beforeunload', aoFechar);
    window.navigation?.removeEventListener('navigate', aoPercorrerHistorico);
  });
}
