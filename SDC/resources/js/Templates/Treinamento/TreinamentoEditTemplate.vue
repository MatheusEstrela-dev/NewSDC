<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import TextInput from '@/Components/Atoms/Input/TextInput.vue';
import SelectInput from '@/Components/Atoms/Input/SelectInput.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import MunicipioBuscaSelect from '@/Components/Molecules/Treinamento/MunicipioBuscaSelect.vue';
import CursoBuscaSelect from '@/Components/Molecules/Treinamento/CursoBuscaSelect.vue';
import CursoFormModal from '@/Components/Organisms/Treinamento/Catalogo/CursoFormModal.vue';
import ComTutoriaField from '@/Components/Molecules/Treinamento/ComTutoriaField.vue';
import AprovacaoAutomaticaField from '@/Components/Molecules/Treinamento/AprovacaoAutomaticaField.vue';
import AcessoAoCursoField from '@/Components/Molecules/Treinamento/AcessoAoCursoField.vue';
import { moduleIcon } from '@/Support/moduleIcons';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
  treinamento: {
    type: Object,
    required: true,
  },
  filterOptions: {
    type: Object,
    default: () => ({ tipos: [], categorias: [] }),
  },
  publicos: {
    type: Array,
    default: () => [],
  },
  municipios: {
    type: Array,
    default: () => [],
  },
  cursos: {
    type: Array,
    default: () => [],
  },
  modoOptions: {
    type: Array,
    default: () => [],
  },
  redecOptions: {
    type: Array,
    default: () => [],
  },
  lista_vip_total: {
    type: Number,
    default: 0,
  },
});

const { show: toast } = useToast();

const form = useForm({
  titulo: props.treinamento.titulo ?? '',
  descricao: props.treinamento.descricao ?? '',
  carga_horaria: props.treinamento.carga_horaria ?? '',
  categoria: props.treinamento.categoria ?? 'CURSO',
  tipo: props.treinamento.tipo ?? 'PRESENCIAL',
  publico_alvo: props.treinamento.publico_alvo ?? '',
  inscricao_aprovacao_automatica: props.treinamento.inscricao_aprovacao_automatica ?? false,
  instrutor: props.treinamento.instrutor ?? '',
  local: props.treinamento.local ?? '',
  curso_id: props.treinamento.curso_id ?? null,
  municipio_id: props.treinamento.municipio_id ?? null,
  data_inicio: props.treinamento.data_inicio ?? '',
  data_fim: props.treinamento.data_fim ?? '',
  hora_inicio: props.treinamento.hora_inicio ?? '',
  numero_vagas: props.treinamento.numero_vagas ?? '',
  percentual_frequencia_minimo: props.treinamento.percentual_frequencia_minimo ?? 75,
  presenca_autoconfirmavel: props.treinamento.presenca_autoconfirmavel ?? false,
  modo_acesso: props.treinamento.modo_acesso ?? 'ABERTO',
  redecs: [...(props.treinamento.redec_ids ?? [])],
  cpfs_lista_vip: '',
  com_tutoria: props.treinamento.com_tutoria ?? false,
});

// Mesma regra do backend (usaControleDePresenca): o EAD nao tem presenca, exceto na categoria Evento.
const usaPresenca = computed(() => form.tipo !== 'EAD' || form.categoria === 'EVENTO');

const cursosLista = ref([...props.cursos]);
const modalCurso = ref(false);

function cursoCriado(curso) {
  cursosLista.value = [...cursosLista.value, curso].sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
  form.curso_id = curso.id;
}

function salvar() {
  form.put(route('treinamentos.update', props.treinamento.id), {
    onError: () => toast('Verifique os campos do formulario.', 'error'),
  });
}

function cancelar() {
  router.visit(route('treinamentos.show', props.treinamento.id));
}
</script>

<template>
  <div class="treinamento-edit-container">
    <PageHeader
      title="Editar capacitação"
      :description="treinamento.titulo"
      :icon-image="moduleIcon('treinamento')"
      variant="gradient"
    />

    <CardBase class="p-6">
      <div v-if="form.processing" class="mb-4 h-1 w-full overflow-hidden bg-slate-200 dark:bg-slate-700">
        <div class="h-full w-1/2 animate-pulse rounded-r-full bg-blue-600" />
      </div>

      <div class="space-y-4">
        <div>
          <label class="field-label">Título <span class="req">*</span></label>
          <TextInput v-model="form.titulo" :maxlength="255" placeholder="Ex: Curso de Primeiros Socorros" />
          <p v-if="form.errors.titulo" class="field-error">{{ form.errors.titulo }}</p>
        </div>

        <div>
          <label class="field-label">Descrição</label>
          <textarea
            v-model="form.descricao"
            rows="4"
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"
          ></textarea>
          <p v-if="form.errors.descricao" class="field-error">{{ form.errors.descricao }}</p>
        </div>

        <div>
          <label class="field-label">Curso do catálogo <span class="req">*</span></label>
          <CursoBuscaSelect v-model="form.curso_id" :cursos="cursosLista" @novo="modalCurso = true" />
          <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            O curso agrupa as turmas e vale para a regra de inscrições e a consulta para edital.
          </p>
          <p v-if="form.errors.curso_id" class="field-error">{{ form.errors.curso_id }}</p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3">
          <div>
            <label class="field-label">Categoria <span class="req">*</span></label>
            <SelectInput
              v-model="form.categoria"
              :options="(filterOptions.categorias || []).map(c => ({ value: c.value, label: c.label }))"
              placeholder=""
            />
          </div>
          <div>
            <label class="field-label">Tipo <span class="req">*</span></label>
            <SelectInput
              v-model="form.tipo"
              :options="(filterOptions.tipos || []).map(t => ({ value: t.value, label: t.label }))"
              placeholder=""
            />
          </div>
          <div>
            <label class="field-label">Público <span class="req">*</span></label>
            <SelectInput
              v-model="form.publico_alvo"
              :options="publicos.map(p => ({ value: p.value, label: p.label }))"
              placeholder="Selecione"
            />
            <p v-if="form.modo_acesso === 'LISTA_VIP'" class="mt-1 text-xs text-slate-500 dark:text-slate-400">
              Com a Lista VIP ligada, quem decide é a lista
            </p>
            <p v-if="form.errors.publico_alvo" class="field-error">{{ form.errors.publico_alvo }}</p>
          </div>
          <div>
            <label class="field-label">Carga Horária (h) <span class="req">*</span></label>
            <TextInput v-model="form.carga_horaria" type="number" />
            <p v-if="form.errors.carga_horaria" class="field-error">{{ form.errors.carga_horaria }}</p>
          </div>
        </div>

        <AcessoAoCursoField
          :model-value="{ modo_acesso: form.modo_acesso, redecs: form.redecs, cpfs_lista_vip: form.cpfs_lista_vip }"
          :modo-options="modoOptions"
          :redec-options="redecOptions"
          :errors="form.errors"
          :lista-vip-url="route('treinamentos.gestor.lista-vip', treinamento.id)"
          :lista-vip-total="lista_vip_total"
          @update:model-value="(v) => { form.modo_acesso = v.modo_acesso; form.redecs = v.redecs; form.cpfs_lista_vip = v.cpfs_lista_vip; }"
        />

        <ComTutoriaField
          v-model="form.com_tutoria"
          :tipo="form.tipo"
          :categoria="form.categoria"
          :erro="form.errors.com_tutoria"
        />

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label class="field-label">Instrutor</label>
            <TextInput v-model="form.instrutor" :maxlength="255" />
          </div>
          <div>
            <label class="field-label">Local / Link Online</label>
            <TextInput v-model="form.local" :maxlength="255" />
          </div>
        </div>

        <div>
          <label class="field-label">Município de realização</label>
          <MunicipioBuscaSelect v-model="form.municipio_id" :municipios="municipios" />
          <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            Opcional. Alimenta o painel de indicadores das capacitações (mapa e ranking por município). Deixe vazio para cursos EAD.
          </p>
          <p v-if="form.errors.municipio_id" class="field-error">{{ form.errors.municipio_id }}</p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <div>
            <label class="field-label">Data de Início</label>
            <TextInput v-model="form.data_inicio" type="date" />
          </div>
          <div>
            <label class="field-label">Data de Término</label>
            <TextInput v-model="form.data_fim" type="date" />
            <p v-if="form.errors.data_fim" class="field-error">{{ form.errors.data_fim }}</p>
          </div>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
          <div v-if="usaPresenca">
            <label class="field-label">Horário de Início</label>
            <TextInput v-model="form.hora_inicio" type="time" />
            <p v-if="form.errors.hora_inicio" class="field-error">{{ form.errors.hora_inicio }}</p>
          </div>
          <div v-if="usaPresenca">
            <label class="field-label">Frequência Mínima (%)</label>
            <TextInput v-model="form.percentual_frequencia_minimo" type="number" />
          </div>
          <div>
            <label class="field-label">Vagas</label>
            <TextInput v-model="form.numero_vagas" type="number" min="1" placeholder="Ilimitadas" />
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Deixe em branco para vagas ilimitadas.</p>
            <p v-if="form.errors.numero_vagas" class="field-error">{{ form.errors.numero_vagas }}</p>
          </div>
        </div>

        <AprovacaoAutomaticaField
          v-model="form.inscricao_aprovacao_automatica"
          :tipo="form.tipo"
          :categoria="form.categoria"
          :com-tutoria="form.com_tutoria"
        />

        <label v-if="usaPresenca" class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
          <input type="checkbox" v-model="form.presenca_autoconfirmavel" class="mt-0.5 rounded border-slate-300 dark:border-slate-600" />
          <span>
            Permitir que o próprio inscrito confirme a presença dele
            <span class="block text-xs text-slate-500 dark:text-slate-400">
              Sem isso, treinamentos presenciais só têm presença confirmada pelo staff (QR Code ou manual). Cursos online sempre permitem autoconfirmação.
            </span>
          </span>
        </label>
      </div>

      <footer class="mt-6 flex items-center justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-700/50">
        <Button variant="secondary" size="sm" type="button" @click="cancelar">Cancelar</Button>
        <Button variant="success" size="sm" :loading="form.processing" :disabled="!form.titulo.trim() || form.processing" @click="salvar">
          Atualizar
        </Button>
      </footer>
    </CardBase>

    <CursoFormModal :show="modalCurso" rapido @fechar="modalCurso = false" @criado="cursoCriado" />
  </div>
</template>

<style scoped>
.treinamento-edit-container {
  @apply w-full pb-8 bg-slate-50 dark:bg-slate-950;
}
.field-label { @apply mb-1 block text-xs font-medium text-slate-600 dark:text-slate-300; }
.field-error { @apply mt-1 text-xs text-red-500; }
.req { @apply text-red-500; }
</style>
