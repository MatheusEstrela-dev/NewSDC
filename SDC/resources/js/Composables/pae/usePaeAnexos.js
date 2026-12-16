import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { useToast } from '@/Composables/useToast';

function primeiroErro(erros, padrao) {
  const primeiro = Object.values(erros ?? {})[0];
  return (Array.isArray(primeiro) ? primeiro[0] : primeiro) || padrao;
}

/**
 * Envio e remocao dos anexos do protocolo. A lista vem sempre das props do
 * Inertia: o servidor responde com a pagina atualizada.
 */
export function usePaeAnexos(protocoloId) {
  const ocupado = ref(false);
  const progresso = ref(0);
  const erro = ref('');
  const { show: toast } = useToast();

  function enviar({ onSuccess, onError, ...dados }) {
    ocupado.value = true;
    progresso.value = 0;
    erro.value = '';

    router.post(route('pae.protocolo.anexos.store', protocoloId), dados, {
      preserveScroll: true,
      preserveState: true,
      forceFormData: true,
      onProgress: (p) => { progresso.value = Math.round(p?.percentage ?? 0); },
      onSuccess: () => onSuccess?.(),
      onError: (erros) => onError?.(primeiroErro(erros, 'Não foi possível enviar o anexo. Tente novamente.')),
      onCancel: () => onError?.('Envio cancelado antes da conclusão.'),
      onFinish: () => { ocupado.value = false; },
    });
  }

  function remover(anexoId) {
    ocupado.value = true;
    erro.value = '';

    router.delete(route('pae.protocolo.anexos.destroy', [protocoloId, anexoId]), {
      preserveScroll: true,
      preserveState: true,
      onSuccess: () => toast('Anexo removido.'),
      onError: (erros) => { erro.value = primeiroErro(erros, 'Não foi possível remover o anexo. Tente novamente.'); },
      onFinish: () => { ocupado.value = false; },
    });
  }

  const baixar = (anexoId) => window.location.assign(route('pae.protocolo.anexos.download', [protocoloId, anexoId]));
  const visualizar = (anexoId) => window.open(route('pae.protocolo.anexos.view', [protocoloId, anexoId]), '_blank', 'noopener');

  return { ocupado, progresso, erro, enviar, remover, baixar, visualizar };
}
