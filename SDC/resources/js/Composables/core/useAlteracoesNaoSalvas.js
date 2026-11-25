import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';

/**
 * Pede confirmacao antes de sair de uma tela com alteracoes nao salvas, tanto
 * na navegacao do Inertia quanto ao fechar ou recarregar a aba.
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

  function aoNavegar(evento) {
    const { visit } = evento.detail;
    if (saidaLiberada || !pendente.value || visit.method !== 'get' || visit.prefetch || visit.only?.length) return;

    evento.preventDefault();
    pedirConfirmacao({
      title: 'Alterações não salvas',
      message: 'Há alterações não salvas nesta tela. Sair sem salvar?',
      variant: 'warning',
      confirmText: 'Sair sem salvar',
      cancelText: 'Continuar aqui',
    }, () => {
      saidaLiberada = true;
      router.visit(visit.url, { preserveScroll: visit.preserveScroll });
    });
  }

  function aoFechar(evento) {
    if (pendente.value) evento.preventDefault();
  }

  onMounted(() => {
    pararDeOuvir = router.on('before', aoNavegar);
    window.addEventListener('beforeunload', aoFechar);
  });

  onBeforeUnmount(() => {
    pararDeOuvir?.();
    window.removeEventListener('beforeunload', aoFechar);
  });
}
