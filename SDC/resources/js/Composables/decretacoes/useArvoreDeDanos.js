import { ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { formatOnLoad } from '@/Composables/ui/useDesastreMask';

/**
 * Arvore de danos em edicao: municipios > categorias > desastres > itens > campos.
 *
 * E uma copia do que o servidor mandou, sempre com a mascara aplicada. Sem ela o valor
 * cru ("1500.00") voltaria ao servidor como 150.000,00 no salvamento seguinte.
 *
 * Resposta com erro nao troca a copia: o que a pessoa digitou continua na tela para
 * salvar de novo.
 *
 * @param {() => Array} origem Le a prop com os municipios
 * @returns {import('vue').Ref<Array>}
 */
export function useArvoreDeDanos(origem) {
  const page = usePage();
  const municipios = ref(copiar(origem()));

  watch(origem, (novos) => {
    if (Object.keys(page.props.errors ?? {}).length === 0) {
      municipios.value = copiar(novos);
    }
  }, { deep: true });

  return municipios;
}

function copiar(municipios) {
  const copia = JSON.parse(JSON.stringify(municipios ?? []));
  formatOnLoad(copia);

  return copia;
}
