<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Modal from '@/Components/Modal.vue';
import Heading from '@/Components/Atoms/Typography/Heading.vue';
import Text from '@/Components/Atoms/Typography/Text.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import FormField from '@/Components/Molecules/Form/FormField.vue';
import FormSelect from '@/Components/Molecules/Form/FormSelect.vue';
import FormTextarea from '@/Components/Molecules/Form/FormTextarea.vue';
import FormFileField from '@/Components/Molecules/Form/FormFileField.vue';
import ToggleField from '@/Components/Molecules/Form/ToggleField.vue';
import { gerarCapaDoPdf } from '@/Composables/treinamento/useCapaDoPdf';

/*
 * Cadastro e edicao de material da Biblioteca. `material` null = novo (POST em
 * urlCriar); com material, edita (POST multipart em material.url_atualizar, sem
 * _method). Escolhido um PDF sem capa propria, o navegador gera a capa da 1a
 * pagina e conta as paginas; se o pdf.js falhar o envio segue sem capa. Na edicao
 * de material que ja tem capa, a capa atual e mantida (a gerada so vale se o
 * gestor marcar remover a capa atual). Arquivo que nao e PDF limpa as paginas.
 * O sucesso volta pelo flash do servidor: o modal so fecha.
 */
const props = defineProps({
  show: { type: Boolean, default: false },
  material: { type: Object, default: null },
  tipos: { type: Array, default: () => [] },
  visibilidades: { type: Array, default: () => [] },
  urlCriar: { type: String, default: null },
});
const emit = defineEmits(['fechar']);

const ACEITOS = '.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.odt,.odp,.ods,.zip,.mp4';

const editando = computed(() => props.material !== null);

const form = useForm({
  titulo: '',
  descricao: '',
  tipo: '',
  tema: '',
  visibilidade: 'PUBLICO',
  destaque: false,
  paginas: '',
  arquivo: null,
  capa: null,
  remover_capa: false,
});

// Capa escolhida a mao tem prioridade sobre a gerada do PDF.
const capaManual = ref(null);
const capaGerada = ref(null);
const previa = ref('');
const gerando = ref(false);

function limparPrevia() {
  if (previa.value) URL.revokeObjectURL(previa.value);
  previa.value = '';
}

function definirPrevia(arquivo) {
  limparPrevia();
  if (arquivo) previa.value = URL.createObjectURL(arquivo);
}

watch(() => props.show, (aberto) => {
  if (!aberto) return;
  const m = props.material;
  form.defaults({
    titulo: m?.titulo ?? '',
    descricao: m?.descricao ?? '',
    tipo: m?.tipo ?? '',
    tema: m?.tema ?? '',
    visibilidade: m?.visibilidade ?? 'PUBLICO',
    destaque: m?.destaque ?? false,
    paginas: m?.paginas ?? '',
    arquivo: null,
    capa: null,
    remover_capa: false,
  }).reset();
  form.clearErrors();
  capaManual.value = null;
  capaGerada.value = null;
  limparPrevia();
});

onBeforeUnmount(limparPrevia);

const ehPdf = (arquivo) => arquivo && (arquivo.type === 'application/pdf' || /\.pdf$/i.test(arquivo.name));

// Na edicao, capa existente nao e trocada pela gerada do PDF novo.
const mantemCapaAtual = computed(() => editando.value && Boolean(props.material.url_capa) && !form.remover_capa);
const avisaCapaMantida = computed(() => mantemCapaAtual.value && capaManual.value === null && ehPdf(form.arquivo));

async function aoEscolherArquivo(arquivo) {
  form.arquivo = arquivo;
  capaGerada.value = null;
  if (!capaManual.value) limparPrevia();
  if (!ehPdf(arquivo)) {
    if (arquivo) form.paginas = '';
    return;
  }

  gerando.value = true;
  try {
    const { capa, paginas } = await gerarCapaDoPdf(arquivo);
    // O gestor pode ter trocado de arquivo enquanto o pdf.js trabalhava.
    if (form.arquivo !== arquivo) return;
    form.paginas = paginas;
    capaGerada.value = capa;
    if (!capaManual.value && !mantemCapaAtual.value) definirPrevia(capa);
  } catch {
    // Falha do pdf.js nao bloqueia o envio: segue sem capa gerada.
  } finally {
    gerando.value = false;
  }
}

function aoEscolherCapa(arquivo) {
  capaManual.value = arquivo;
  form.remover_capa = false;
  definirPrevia(arquivo ?? capaGerada.value);
}

// Marcar remover a capa atual libera a capa gerada do PDF ja escolhido.
watch(() => form.remover_capa, (remover) => {
  if (capaManual.value) return;
  if (remover && capaGerada.value) definirPrevia(capaGerada.value);
  else if (!remover) limparPrevia();
});

const capaAtual = computed(() => (editando.value && !form.remover_capa ? props.material.url_capa : null));
const imagemDaCapa = computed(() => previa.value || capaAtual.value);

const titulo = computed(() => (editando.value ? 'Editar material' : 'Novo material'));
const url = computed(() => (editando.value ? props.material.url_atualizar : props.urlCriar));

function enviar() {
  form
    .transform((dados) => ({
      ...dados,
      arquivo: dados.arquivo ?? undefined,
      capa: capaManual.value ?? (mantemCapaAtual.value ? undefined : capaGerada.value) ?? undefined,
      remover_capa: editando.value ? dados.remover_capa : undefined,
    }))
    .post(url.value, {
      forceFormData: true,
      preserveScroll: true,
      onSuccess: () => emit('fechar'),
    });
}
</script>

<template>
  <Modal :show="show" max-width="2xl" @close="emit('fechar')">
    <form class="space-y-4 p-4 sm:p-6" @submit.prevent="enviar">
      <Heading :level="3" class="text-lg font-semibold">{{ titulo }}</Heading>

      <FormField v-model="form.titulo" label="Título" required :maxlength="160" :error="form.errors.titulo" />

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <FormSelect v-model="form.tipo" label="Tipo" required :options="tipos" :error="form.errors.tipo" />
        <FormSelect v-model="form.visibilidade" label="Visibilidade" required :options="visibilidades" :error="form.errors.visibilidade" />
        <FormField v-model="form.tema" label="Tema" :maxlength="80" :error="form.errors.tema" />
        <FormField v-model="form.paginas" label="Páginas" type="number" inputmode="numeric" :error="form.errors.paginas" />
      </div>

      <FormTextarea v-model="form.descricao" label="Descrição" :rows="3" :maxlength="2000" :error="form.errors.descricao" />

      <ToggleField v-model="form.destaque" label="Destacar na Biblioteca" description="Aparece na faixa de destaques, no topo." />

      <div class="space-y-1">
        <FormFileField
          :model-value="form.arquivo"
          label="Arquivo"
          :required="!editando"
          :accept="ACEITOS"
          :error="form.errors.arquivo"
          :hint="editando ? `Atual: ${material.arquivo_nome}. Envie outro só para substituí-lo (os acessos são mantidos).` : 'PDF, imagem, Office, OpenDocument, ZIP ou MP4, até 50 MB.'"
          @update:model-value="aoEscolherArquivo"
        />
        <Text v-if="gerando" color="muted">Gerando a capa a partir do PDF...</Text>
      </div>

      <div class="flex flex-col gap-4 sm:flex-row">
        <div class="flex h-40 w-[7.5rem] shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-900">
          <img v-if="imagemDaCapa" :src="imagemDaCapa" alt="Prévia da capa" class="h-full w-full object-cover" />
          <span v-else class="px-2 text-center text-xs text-slate-500 dark:text-slate-400">Sem capa</span>
        </div>
        <div class="min-w-0 flex-1 space-y-3">
          <Text v-if="avisaCapaMantida" color="muted">A capa atual será mantida.</Text>
          <FormFileField
            :model-value="capaManual"
            label="Capa (opcional)"
            accept=".jpg,.jpeg,.png,.webp"
            :error="form.errors.capa"
            hint="Sem capa, o PDF usa a 1ª página e a imagem usa ela mesma. JPG, PNG ou WebP, até 4 MB."
            @update:model-value="aoEscolherCapa"
          />
          <ToggleField
            v-if="editando && material.url_capa"
            v-model="form.remover_capa"
            label="Remover a capa atual"
            :disabled="capaManual !== null"
          />
        </div>
      </div>

      <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
        <Button type="button" variant="outline" @click="emit('fechar')">Cancelar</Button>
        <Button type="submit" variant="primary" :loading="form.processing || gerando">
          {{ editando ? 'Salvar alterações' : 'Cadastrar material' }}
        </Button>
      </div>
    </form>
  </Modal>
</template>
