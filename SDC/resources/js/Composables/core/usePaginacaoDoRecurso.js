import { computed, unref } from 'vue';

/**
 * Paginacao de um recurso paginado do Laravel no formato do Pagination.vue;
 * null enquanto o recurso nao veio. Aceita ref, valor ou funcao (props.x).
 */
export function usePaginacaoDoRecurso(recurso) {
  return computed(() => {
    const meta = (typeof recurso === 'function' ? recurso() : unref(recurso))?.meta;
    if (!meta) return null;

    return {
      current_page: meta.current_page ?? 1,
      last_page: meta.last_page ?? 1,
      per_page: meta.per_page ?? 15,
      total: meta.total ?? 0,
      from: meta.from ?? null,
      to: meta.to ?? null,
    };
  });
}
