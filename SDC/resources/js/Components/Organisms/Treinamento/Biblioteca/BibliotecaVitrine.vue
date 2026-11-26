<script setup>
import { computed, ref } from 'vue';
import { MagnifyingGlassIcon } from '@heroicons/vue/24/outline';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Modal from '@/Components/Modal.vue';
import MaterialCard from '@/Components/Molecules/Treinamento/Biblioteca/MaterialCard.vue';
import MaterialDetalhePainel from '@/Components/Organisms/Treinamento/Biblioteca/MaterialDetalhePainel.vue';
import { useMobile } from '@/Composables/useMobile';
import { semAcento } from '@/Support/texto';

/*
 * Vitrine da Biblioteca (SDC e portal): busca, faixa de destaques, chips por tipo,
 * grade de capas e painel do material selecionado. Em lg o painel e uma coluna
 * lateral fixa; abaixo disso abre num modal. As acoes de gestao so aparecem com
 * `biblioteca.gerenciar` e saem como eventos (a pagina decide o que fazer).
 */
const props = defineProps({
  // Pacote de MaterialBibliotecaResource::pagina().
  biblioteca: { type: Object, required: true },
});

const emit = defineEmits(['editar', 'retirar']);

const { isDesktop } = useMobile();

const busca = ref('');
const tipoAtivo = ref(null);
const selecionadoId = ref(null);

const materiais = computed(() => props.biblioteca.materiais ?? []);
const gerenciar = computed(() => Boolean(props.biblioteca.gerenciar));

// Chips: so os tipos que existem no acervo, na ordem em que aparecem.
const tiposPresentes = computed(() => {
  const vistos = new Map();
  materiais.value.forEach((m) => { if (!vistos.has(m.tipo)) vistos.set(m.tipo, m.tipo_label); });
  return [...vistos].map(([valor, rotulo]) => ({ valor, rotulo }));
});

const filtrados = computed(() => {
  const termo = semAcento(busca.value).trim();
  return materiais.value.filter((m) => {
    if (tipoAtivo.value && m.tipo !== tipoAtivo.value) return false;
    if (!termo) return true;
    return [m.titulo, m.descricao, m.tema, m.tipo_label].some((campo) => semAcento(campo).includes(termo));
  });
});

const filtrando = computed(() => Boolean(busca.value.trim()) || tipoAtivo.value !== null);
const destaques = computed(() => (filtrando.value ? [] : materiais.value.filter((m) => m.destaque)));

// Em lg o primeiro da lista ja vem aberto; no celular so abre o que a pessoa tocar.
const selecionado = computed(() => {
  const explicito = materiais.value.find((m) => m.id === selecionadoId.value);
  if (explicito) return explicito;
  return isDesktop.value ? filtrados.value[0] ?? null : null;
});

const selecionar = (material) => { selecionadoId.value = material.id; };
const fechar = () => { selecionadoId.value = null; };
const alternarTipo = (valor) => { tipoAtivo.value = tipoAtivo.value === valor ? null : valor; };

const modalAberto = computed(() => !isDesktop.value && selecionado.value !== null);

const chip = (ativo) => [
  'min-h-[36px] shrink-0 whitespace-nowrap rounded-full border px-3.5 py-1.5 text-sm font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500',
  ativo
    ? 'border-blue-600 bg-blue-600 text-white'
    : 'border-slate-200 bg-white text-slate-600 hover:border-blue-300 hover:text-blue-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:text-blue-300',
];
</script>

<template>
  <div class="min-w-0">
    <!-- Busca e acoes -->
    <div class="mb-6 flex flex-wrap items-center gap-3">
      <div class="relative min-w-0 flex-1 basis-64">
        <MagnifyingGlassIcon class="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" aria-hidden="true" />
        <input
          v-model="busca"
          type="search"
          placeholder="Buscar por título, tema ou tipo..."
          aria-label="Buscar na biblioteca"
          class="w-full rounded-xl border border-slate-300 bg-white py-3 pl-11 pr-4 text-sm text-slate-900 shadow-sm placeholder:text-slate-400 focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/30 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
        />
      </div>
      <div v-if="$slots.acoes" class="flex flex-wrap items-center gap-2">
        <slot name="acoes" />
      </div>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
      <div class="min-w-0 space-y-8">
        <!-- Destaques: a faixa rola por dentro, a pagina nao -->
        <section v-if="destaques.length" aria-label="Destaques">
          <h2 class="mb-3 text-lg font-bold text-slate-900 dark:text-slate-100">Destaques</h2>
          <div class="min-w-0 overflow-x-auto pb-3">
            <ul class="flex w-max gap-4">
              <li v-for="material in destaques" :key="material.id">
                <MaterialCard
                  :material="material"
                  tamanho="lg"
                  :selecionado="selecionado?.id === material.id"
                  @selecionar="selecionar"
                />
              </li>
            </ul>
          </div>
        </section>

        <section aria-label="Acervo">
          <h2 class="mb-3 text-lg font-bold text-slate-900 dark:text-slate-100">Categorias</h2>
          <div v-if="tiposPresentes.length" class="mb-4 min-w-0 overflow-x-auto pb-2">
            <div class="flex w-max gap-2">
              <button type="button" :class="chip(tipoAtivo === null)" :aria-pressed="tipoAtivo === null" @click="tipoAtivo = null">Todos</button>
              <button
                v-for="tipo in tiposPresentes"
                :key="tipo.valor"
                type="button"
                :class="chip(tipoAtivo === tipo.valor)"
                :aria-pressed="tipoAtivo === tipo.valor"
                @click="alternarTipo(tipo.valor)"
              >
                {{ tipo.rotulo }}
              </button>
            </div>
          </div>

          <Text v-if="!filtrados.length" color="muted">
            {{ materiais.length ? 'Nenhum material encontrado para a busca.' : 'Nenhum material disponível na biblioteca por enquanto.' }}
          </Text>
          <ul v-else class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
            <li v-for="material in filtrados" :key="material.id" class="min-w-0">
              <MaterialCard :material="material" :selecionado="selecionado?.id === material.id" @selecionar="selecionar" />
            </li>
          </ul>
        </section>
      </div>

      <!-- Coluna lateral (lg+) -->
      <aside v-if="isDesktop && selecionado" class="min-w-0">
        <div class="sticky top-24">
          <MaterialDetalhePainel
            :material="selecionado"
            :gerenciar="gerenciar"
            @editar="emit('editar', $event)"
            @retirar="emit('retirar', $event)"
          />
        </div>
      </aside>
    </div>

    <!-- Folha (abaixo de lg) -->
    <Modal :show="modalAberto" max-width="md" @close="fechar">
      <MaterialDetalhePainel
        v-if="selecionado"
        :material="selecionado"
        :gerenciar="gerenciar"
        fechavel
        @editar="emit('editar', $event)"
        @retirar="emit('retirar', $event)"
        @fechar="fechar"
      />
    </Modal>
  </div>
</template>
