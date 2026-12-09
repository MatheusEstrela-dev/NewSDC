<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import PageHeader from '@/Components/Organisms/PageHeader.vue';
import CardBase from '@/Components/Atoms/Card/CardBase.vue';
import TextInput from '@/Components/Atoms/Input/TextInput.vue';
import SelectInput from '@/Components/Atoms/Input/SelectInput.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import MunicipioBuscaSelect from '@/Components/Molecules/Treinamento/MunicipioBuscaSelect.vue';
import PastaBuscaSelect from '@/Components/Molecules/Treinamento/PastaBuscaSelect.vue';
import PastaFormModal from '@/Components/Organisms/Treinamento/Pastas/PastaFormModal.vue';
import ComTutoriaField from '@/Components/Molecules/Treinamento/ComTutoriaField.vue';
import AprovacaoAutomaticaField from '@/Components/Molecules/Treinamento/AprovacaoAutomaticaField.vue';
import AcessoAoCursoField from '@/Components/Molecules/Treinamento/AcessoAoCursoField.vue';
import { CheckIcon } from '@heroicons/vue/24/outline';
import { moduleIcon } from '@/Support/moduleIcons';
import { ehEvento } from '@/Support/categoriaOferta';
import { useToast } from '@/Composables/useToast';
import ConfirmDialog from '@/Components/Admin/ConfirmDialog.vue';
import { useConfirmacao } from '@/Composables/core/useConfirmacao';
import { useAlteracoesNaoSalvas } from '@/Composables/core/useAlteracoesNaoSalvas';

const props = defineProps({
  treinamento: {
    type: Object,
    required: true,
  },
  filterOptions: {
    type: Object,
    default: () => ({ tipos: [], modalidades: [] }),
  },
  publicos: {
    type: Array,
    default: () => [],
  },
  municipios: {
    type: Array,
    default: () => [],
  },
  pastas: {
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
  tipo: props.treinamento.tipo ?? 'CURSO',
  modalidade: props.treinamento.modalidade ?? 'PRESENCIAL',
  publico_alvo: props.treinamento.publico_alvo ?? '',
  inscricao_aprovacao_automatica: props.treinamento.inscricao_aprovacao_automatica ?? false,
  instrutor: props.treinamento.instrutor ?? '',
  local: props.treinamento.local ?? '',
  pasta_id: props.treinamento.pasta_id ?? null,
  municipio_id: props.treinamento.municipio_id ?? null,
  data_inicio: props.treinamento.data_inicio ?? '',
  data_fim: props.treinamento.data_fim ?? '',
  hora_inicio: props.treinamento.hora_inicio ?? '',
  numero_vagas: props.treinamento.numero_vagas ?? '',
  percentual_frequencia_minimo: props.treinamento.percentual_frequencia_minimo ?? 75,
  presenca_autoconfirmavel: props.treinamento.presenca_autoconfirmavel ?? false,
  modo_acesso: props.treinamento.modo_acesso ?? 'ABERTO',
  redecs: [...(props.treinamento.redec_ids ?? [])],
  compdecs: [...(props.treinamento.compdec_ids ?? [])],
  cpfs_lista_vip: '',
  com_tutoria: props.treinamento.com_tutoria ?? false,
});

// O que nao e salvo se perde (regra 5 da issue #88): sair com o formulario alterado pede confirmacao.
const { confirmacao, pedirConfirmacao, confirmar, cancelar: cancelarConfirmacao } = useConfirmacao();
useAlteracoesNaoSalvas(computed(() => form.isDirty), pedirConfirmacao);

// Mesma regra do backend (usaControleDePresenca): o EAD nao tem presenca, exceto nos tipos de evento.
const usaPresenca = computed(() => form.modalidade !== 'EAD' || ehEvento(form.tipo));

const pastasLista = ref([...props.pastas]);
const modalPasta = ref(false);

function pastaCriada(pasta) {
  pastasLista.value = [...pastasLista.value, pasta].sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
  form.pasta_id = pasta.id;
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
          <label class="field-label">Pasta <span class="req">*</span></label>
          <PastaBuscaSelect v-model="form.pasta_id" :pastas="pastasLista" @novo="modalPasta = true" />
          <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
            Em que pasta de Meus cursos e do portal a capacitação aparece.
          </p>
          <p v-if="form.errors.pasta_id" class="field-error">{{ form.errors.pasta_id }}</p>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3">
          <div>
            <label class="field-label">Tipo <span class="req">*</span></label>
            <SelectInput
              v-model="form.tipo"
              :options="(filterOptions.tipos || []).map(t => ({ value: t.value, label: t.label }))"
              placeholder=""
            />
            <p v-if="form.errors.tipo" class="field-error">{{ form.errors.tipo }}</p>
          </div>
          <div>
            <label class="field-label">Modalidade <span class="req">*</span></label>
            <SelectInput
              v-model="form.modalidade"
              :options="(filterOptions.modalidades || []).map(m => ({ value: m.value, label: m.label }))"
              placeholder=""
            />
            <p v-if="form.errors.modalidade" class="field-error">{{ form.errors.modalidade }}</p>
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
          :model-value="{ modo_acesso: form.modo_acesso, redecs: form.redecs, compdecs: form.compdecs, cpfs_lista_vip: form.cpfs_lista_vip }"
          :modo-options="modoOptions"
          :redec-options="redecOptions"
          :municipios="municipios"
          :errors="form.errors"
          :lista-vip-url="route('treinamentos.gestor.lista-vip', treinamento.id)"
          :lista-vip-total="lista_vip_total"
          @update:model-value="(v) => { form.modo_acesso = v.modo_acesso; form.redecs = v.redecs; form.compdecs = v.compdecs; form.cpfs_lista_vip = v.cpfs_lista_vip; }"
        />

        <ComTutoriaField
          v-model="form.com_tutoria"
          :modalidade="form.modalidade"
          :tipo="form.tipo"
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
          :modalidade="form.modalidade"
          :tipo="form.tipo"
          :com-tutoria="form.com_tutoria"
        />

        <label v-if="usaPresenca" class="flex items-start gap-2 text-sm text-slate-700 dark:text-slate-300">
          <input type="checkbox" v-model="form.presenca_autoconfirmavel" class="mt-0.5 rounded border-slate-300 dark:border-slate-600" />
          <span>
            Permitir que o próprio inscrito confirme a presença dele
            <span class="block text-xs text-slate-500 dark:text-slate-400">
              Sem isso, treinamentos presenciais só têm presença confirmada pelo staff (QR Code ou manual). Cursos EAD acompanham a presença pela trilha.
            </span>
          </span>
        </label>
      </div>

      <!-- Rodape fixo: o Salvar fica a vista no formulario longo, com o aviso do que ainda nao foi salvo. -->
      <footer class="sticky bottom-0 z-10 -mx-6 -mb-6 mt-6 flex flex-col gap-3 rounded-b-xl border-t border-slate-200 bg-white/95 px-6 py-4 backdrop-blur dark:border-slate-700/50 dark:bg-slate-900/95 sm:flex-row sm:items-center sm:justify-end">
        <p v-if="form.isDirty" class="text-sm font-medium text-amber-700 dark:text-amber-400 sm:mr-auto" role="status">
          Alterações não salvas: salve antes de sair desta tela.
        </p>
        <div class="flex items-center justify-end gap-2">
          <Button variant="outline" type="button" @click="cancelar">Cancelar</Button>
          <Button variant="success" size="lg" type="button" :icon="CheckIcon" :loading="form.processing" :disabled="!form.titulo.trim() || !form.pasta_id || form.processing" @click="salvar">
            Salvar
          </Button>
        </div>
      </footer>
    </CardBase>

    <PastaFormModal :show="modalPasta" @fechar="modalPasta = false" @criado="pastaCriada" />
    <ConfirmDialog :is-open="confirmacao.aberto" v-bind="confirmacao.opcoes" @confirm="confirmar" @cancel="cancelarConfirmacao" />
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
