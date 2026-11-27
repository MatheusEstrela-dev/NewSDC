<template>
  <!-- ===== MODO GRUPO ===== -->
  <div v-if="isGroupMode" class="flex items-center gap-2">
    <template v-for="(vaga, idx) in vagasInline" :key="`inline-${idx}-${vaga.item.action}`">
      <ButtonIcon
        v-if="vaga.visivel"
        :icon="vaga.item.icon ?? ActionIcons[vaga.item.action]"
        :variant="vaga.item.variant ?? ActionIconVariants[vaga.item.action] ?? 'secondary'"
        :size="size"
        :title="vaga.item.label ?? ActionLabels[vaga.item.action] ?? vaga.item.action"
        @click="vaga.item.handler"
      />
      <!-- `alinhar`: a acao que nao aparece guarda o lugar, para as colunas da tabela ficarem pareadas. -->
      <span v-else :class="['inline-block shrink-0', TAMANHO_DA_VAGA[size]]" aria-hidden="true" />
    </template>

    <Dropdown
      v-if="visibleMenuActions.length > 0"
      align="right"
      width="48"
      teleport
      content-classes="py-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700"
    >
      <template #trigger>
        <ButtonIcon
          :icon="ActionIcons.options"
          variant="secondary"
          :size="size"
          title="Opcoes"
        />
      </template>

      <template #content>
        <button
          v-for="(item, idx) in visibleMenuActions"
          :key="`menu-${idx}-${item.action}`"
          type="button"
          class="w-full flex items-center gap-3 px-3 py-2 text-sm text-left transition-colors text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700"
          @click="item.handler"
        >
          <component
            :is="item.icon ?? ActionIcons[item.action]"
            :class="['w-4 h-4 flex-shrink-0', item.iconClass ?? ActionMenuIconClasses[item.action] ?? 'text-slate-400']"
          />
          <span>{{ item.label ?? ActionLabels[item.action] ?? item.action }}</span>
        </button>
      </template>
    </Dropdown>
    <span v-else-if="alinhar" :class="['inline-block shrink-0', TAMANHO_DA_VAGA[size]]" aria-hidden="true" />
  </div>

  <!-- ===== MODO UNICO (compatibilidade) ===== -->
  <template v-else-if="shouldRenderSingle">
    <input
      v-if="isUploadButton"
      ref="fileInputRef"
      type="file"
      class="hidden"
      :accept="uploadAccept"
      :multiple="uploadMultiple"
      @change="handleFileChange"
    />
    <ButtonIcon
      v-if="!showLabel"
      :icon="computedIcon"
      :variant="computedIconVariant"
      :size="size"
      :disabled="buttonDisabled"
      :type="type"
      :title="tooltipTitle"
      @click="handleClick"
    />
    <Button
      v-else
      :variant="computedVariant"
      :size="size"
      :icon="computedIcon"
      :icon-position="iconPosition"
      :disabled="buttonDisabled"
      :loading="buttonLoading"
      :type="type"
      :full-width="fullWidth"
      :title="tooltipTitle"
      @click="handleClick"
    >
      <!--
        Rotulo em span proprio para poder sumir no mobile: abaixo de `sm` o botao
        fica so com o icone, no padrao do RAT. O `title` continua no <Button>,
        entao a acao segue identificavel por toque longo e por leitor de tela.
      -->
      <slot>
        <span :class="rotuloEscondidoNoMobile ? 'hidden sm:inline' : ''">{{ computedLabel }}</span>
      </slot>
    </Button>
  </template>
</template>

<script>
/*
 * Convencao de acoes do sistema: icone, rotulo e cor por acao. Fica num <script>
 * comum para ser exportada -- quem monta botao de acao fora do ActionButton
 * (ButtonIcon ou Button soltos) importa daqui em vez de escolher cor a mao:
 *
 *   import { ActionIconVariants, ActionVariants } from '@/Components/Atoms/Button/ActionButton.vue';
 *
 * Mora no .vue e nao num .js porque o Tailwind so varre .vue: as classes de
 * ActionMenuIconClasses sumiriam do CSS final.
 *
 * Acoes sem equivalente nas antigas:
 *   spreadsheet = baixar planilha (verde de planilha; o export generico segue cinza)
 *   undo        = desfazer/reverter algo ja aplicado (vermelho, sem o laranja do delete)
 *   send        = enviar a sistema externo (informativo)
 *   ticket      = chamado de suporte (violeta, cor que nenhuma outra acao usa)
 *
 * No modo grupo, `icon` no item troca o icone da acao quando nenhum do catalogo
 * serve (ex.: reemitir certificado); cor, rotulo e permissao seguem a `action`.
 */
import { markRaw } from 'vue';
import {
  ArrowDownTrayIcon, ArrowUturnLeftIcon, PaperAirplaneIcon, TicketIcon,
} from '@heroicons/vue/24/outline';

import PlusIcon from '../../Icons/PlusIcon.vue';
import EyeIcon from '../../Icons/EyeIcon.vue';
import PencilIcon from '../../Icons/PencilIcon.vue';
import TrashIcon from '../../Icons/TrashIcon.vue';
import PrinterIcon from '../../Icons/PrinterIcon.vue';
import DownloadIcon from '../../Icons/DownloadIcon.vue';
import DocumentIcon from '../../Icons/DocumentIcon.vue';
import DocumentDuplicateIcon from '../../Icons/DocumentDuplicateIcon.vue';
import DocumentTextIcon from '../../Icons/DocumentTextIcon.vue';
import QrCodeIcon from '../../Icons/QrCodeIcon.vue';
import CheckIcon from '../../Icons/CheckIcon.vue';
import ArchiveBoxIcon from '../../Icons/ArchiveBoxIcon.vue';
import UploadIcon from '../../Icons/UploadIcon.vue';
import PaperClipIcon from '../../Icons/PaperClipIcon.vue';
import ClockIcon from '../../Icons/ClockIcon.vue';
import ExclamationIcon from '../../Icons/ExclamationIcon.vue';
import EllipsisVerticalIcon from '../../Icons/EllipsisVerticalIcon.vue';
import UserIcon from '../../Icons/UserIcon.vue';
import BellIcon from '../../Icons/BellIcon.vue';

export const ActionIcons = {
  create: markRaw(PlusIcon),
  view: markRaw(EyeIcon),
  edit: markRaw(PencilIcon),
  delete: markRaw(TrashIcon),
  print: markRaw(PrinterIcon),
  export: markRaw(DownloadIcon),
  duplicate: markRaw(DocumentDuplicateIcon),
  relate: markRaw(DocumentDuplicateIcon),
  finalize: markRaw(CheckIcon),
  check: markRaw(CheckIcon),
  pdf: markRaw(DocumentTextIcon),
  ficha: markRaw(DocumentTextIcon),
  qrcode: markRaw(QrCodeIcon),
  archive: markRaw(ArchiveBoxIcon),
  upload: markRaw(UploadIcon),
  attachments: markRaw(PaperClipIcon),
  history: markRaw(ClockIcon),
  warning: markRaw(ExclamationIcon),
  options: markRaw(EllipsisVerticalIcon),
  assign: markRaw(UserIcon),
  notifications: markRaw(BellIcon),
  spreadsheet: markRaw(ArrowDownTrayIcon),
  undo: markRaw(ArrowUturnLeftIcon),
  send: markRaw(PaperAirplaneIcon),
  ticket: markRaw(TicketIcon),
};

export const ActionLabels = {
  create: 'Novo',
  view: 'Visualizar',
  edit: 'Editar',
  delete: 'Excluir',
  print: 'Imprimir',
  export: 'Exportar',
  duplicate: 'Duplicar',
  relate: 'Relacionar',
  finalize: 'Finalizar',
  check: 'Validar',
  pdf: 'PDF',
  ficha: 'Ficha cadastral',
  qrcode: 'QR Code',
  archive: 'Arquivar',
  upload: 'Upload',
  attachments: 'Anexos',
  history: 'Historico',
  warning: 'Aviso',
  options: 'Opcoes',
  assign: 'Atribuir',
  notifications: 'Notificacoes',
  spreadsheet: 'Planilha',
  undo: 'Desfazer',
  send: 'Enviar',
  ticket: 'Chamado',
};

export const ActionVariants = {
  create: 'primary',
  view: 'primary',
  edit: 'warning',
  delete: 'danger',
  print: 'info',
  export: 'secondary',
  duplicate: 'secondary',
  relate: 'secondary',
  finalize: 'success',
  check: 'success',
  pdf: 'danger',
  ficha: 'info',
  archive: 'warning',
  upload: 'black',
  attachments: 'success',
  history: 'info',
  warning: 'warning',
  options: 'secondary',
  assign: 'info',
  notifications: 'secondary',
  spreadsheet: 'success',
  undo: 'danger',
  send: 'info',
  ticket: 'violet',
};

export const ActionIconVariants = {
  create: 'primary',
  view: 'primary',
  edit: 'warning',
  delete: 'vibrant-danger',
  print: 'info',
  export: 'secondary',
  duplicate: 'secondary',
  relate: 'secondary',
  finalize: 'success',
  check: 'success',
  pdf: 'vibrant-danger',
  ficha: 'info',
  archive: 'topaz',
  upload: 'black',
  attachments: 'success',
  history: 'success',
  warning: 'vibrant-warning',
  options: 'secondary',
  assign: 'info',
  notifications: 'secondary',
  spreadsheet: 'success',
  undo: 'danger',
  send: 'info',
  ticket: 'violet',
};

// Cores dos icones dentro do dropdown de Opcoes (modo grupo).
// Espelham as variantes inline (ActionIconVariants) em classes Tailwind diretas.
// Sobrescrevivel por item via `iconClass: 'text-...'`.
export const ActionMenuIconClasses = {
  create: 'text-blue-500',
  view: 'text-blue-500',
  edit: 'text-yellow-500',
  delete: 'text-red-500',
  print: 'text-cyan-500',
  export: 'text-cyan-500',
  duplicate: 'text-slate-400',
  relate: 'text-indigo-400',
  finalize: 'text-emerald-500',
  check: 'text-emerald-400',
  qrcode: 'text-cyan-400',
  pdf: 'text-[#ff4d00]',
  ficha: 'text-sky-500',
  archive: 'text-yellow-500',
  upload: 'text-slate-400',
  attachments: 'text-emerald-500',
  history: 'text-cyan-500',
  warning: 'text-amber-500',
  options: 'text-slate-400',
  assign: 'text-sky-400',
  notifications: 'text-slate-400',
  spreadsheet: 'text-emerald-500',
  undo: 'text-red-500',
  send: 'text-sky-500',
  ticket: 'text-violet-500',
};
</script>

<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Button from './Button.vue';
import ButtonIcon from './ButtonIcon.vue';
import Dropdown from '@/Components/Dropdown.vue';
import { usePermissions } from '@/Composables/auth';

const ACTION_ALIAS = {
  check: 'validar',
  archive: 'arquivar',
  assign: 'atribuir',
  relate: 'create',
};

const UI_ONLY_ACTIONS = ['options', 'warning', 'notifications'];

// Lugar vazio do mesmo tamanho do ButtonIcon de cada tamanho (padding + icone), para `alinhar`.
const TAMANHO_DA_VAGA = { sm: 'h-6 w-6', md: 'h-8 w-8', lg: 'h-10 w-10' };

const props = defineProps({
  module: { type: String, default: 'global' },
  resource: { type: String, default: null },
  action: {
    type: String,
    default: null,
    validator: (value) => value === null || [
      'create', 'view', 'edit', 'delete', 'print',
      'export', 'duplicate', 'relate', 'finalize', 'attachments',
      'history', 'archive', 'upload', 'warning',
      'options', 'assign', 'notifications', 'check', 'pdf',
      'spreadsheet', 'undo', 'send', 'ticket',
    ].includes(value),
  },
  actions: { type: Array, default: null },
  // Modo grupo: guarda o lugar de cada acao que nao aparece e o do menu (colunas pareadas na tabela).
  alinhar: { type: Boolean, default: false },
  allowed: { type: Boolean, default: null },
  /*
   * Verbo a usar no slug de permissao, no lugar da `action`.
   *
   * Cada item do modo GRUPO ja aceitava isto; no modo unico nao havia como
   * dizer a mesma coisa, e o botao solto ficava preso ao verbo da action --
   * `history` pedindo `{module}.{resource}.history`, que em varios modulos nao
   * existe. Slug inexistente nao "falha aberto": ele some para todo mundo que
   * nao seja super-admin, calado.
   *
   * Serve para reaproveitar permissao que existe em vez de inventar slug --
   * mesmo uso documentado em Cisterna/BeneficiariosTable.vue.
   */
  aliasOverride: { type: String, default: null },
  fallback: { type: String, default: 'hide', validator: v => ['hide', 'disable'].includes(v) },
  variant: { type: String, default: null },
  label: { type: String, default: null },
  showLabel: { type: Boolean, default: true },
  // Forca ou dispensa o rotulo-so-no-desktop. `null` deixa a decisao para a
  // natureza da acao (ver ACOES_SECUNDARIAS).
  rotuloSoNoDesktop: { type: Boolean, default: null },
  icon: { type: [Object, Function], default: null },
  size: { type: String, default: 'md' },
  iconPosition: { type: String, default: 'left' },
  disabled: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  type: { type: String, default: 'button' },
  fullWidth: { type: Boolean, default: false },
  tooltipText: { type: String, default: '' },
  uploadUrl: { type: String, default: null },
  uploadFieldName: { type: String, default: 'arquivo' },
  uploadData: { type: Object, default: () => ({}) },
  uploadAccept: { type: String, default: '' },
  uploadMultiple: { type: Boolean, default: false },
  uploadOptions: { type: Object, default: () => ({}) },
});

const emit = defineEmits([
  'click',
  'files-selected',
  'upload-start',
  'upload-success',
  'upload-error',
  'upload-finish',
]);

const fileInputRef = ref(null);
const isUploading = ref(false);

const { can } = usePermissions();
const page = usePage();

const isSuperAdmin = computed(() => Boolean(page.props.auth?.user?.is_super_admin));

/**
 * Decide se uma acao deve ser visivel para o usuario atual.
 *
 * Ordem de avaliacao (cada passo encerra se decidir):
 *  1. Super-admin: bypass total (RBAC ignorado).
 *  2. UI-only (`options`/`warning`/`notifications`): sempre visivel, nao tem slug.
 *  3. `allowed === false` (regra de negocio nega): esconde, nao consulta RBAC.
 *  4. Sem slug possivel (sem resource E module ausente/global):
 *     fail-closed — so mostra se `allowed === true` explicito.
 *  5. Caso geral: monta slug `{module}.{resource?}.{action}` e consulta `can()`.
 *     `allowed` ja foi tratado nos passos 3-4 acima. Se chegou aqui,
 *     `allowed` e `null` (default) ou `true` (regra de negocio nao bloqueou),
 *     em ambos os casos delegamos a decisao final ao RBAC.
 */
function hasPermissionFor({ action, module = props.module, resource = props.resource, allowed = null, aliasOverride = null }) {
  // 1. Super-admin bypass
  if (isSuperAdmin.value) return true;

  // 2. UI-only actions nao consultam RBAC
  if (UI_ONLY_ACTIONS.includes(action)) return true;

  // 3. Regra de negocio explicita bloqueia: short-circuit antes de qualquer consulta
  if (allowed === false) return false;

  const slugAction = aliasOverride ?? ACTION_ALIAS[action] ?? action;
  const noResource = resource === '' || resource === null || resource === undefined;
  const hasUsableModule = module && module !== 'global';

  // 4. Sem slug possivel: fail-closed
  if (noResource && !hasUsableModule) {
    return allowed === true;
  }

  // 5. Consulta RBAC com slug montado
  const slug = noResource ? `${module}.${slugAction}` : `${module}.${resource}.${slugAction}`;
  return can(slug);
}

const isGroupMode = computed(() => Array.isArray(props.actions));

// Item do grupo que aparece: `oculto` (regra da tela, ex.: curso sem conteudo) some ate para o
// super-admin; o resto segue a permissao.
const mostra = (a) => !a.oculto && hasPermissionFor({
  action: a.action,
  module: a.module,
  resource: a.resource,
  allowed: a.allowed ?? null,
  aliasOverride: a.aliasOverride ?? null,
});

const inlineActions = computed(() => (props.actions ?? []).filter(a => (a.placement ?? 'inline') === 'inline'));

const visibleInlineActions = computed(() => inlineActions.value.filter(mostra));

// Com `alinhar`, toda acao inline ocupa o seu lugar (vazio quando nao aparece) e o menu de opcoes
// tambem: em coluna de tabela os icones ficam pareados entre as linhas.
const vagasInline = computed(() => (props.alinhar
  ? inlineActions.value.map((item) => ({ item, visivel: mostra(item) }))
  : visibleInlineActions.value.map((item) => ({ item, visivel: true }))));

const visibleMenuActions = computed(() => (props.actions ?? []).filter(a => a.placement === 'menu').filter(mostra));

const hasPermissionSingle = computed(() => hasPermissionFor({
  action: props.action,
  module: props.module,
  resource: props.resource,
  allowed: props.allowed,
  aliasOverride: props.aliasOverride,
}));

const shouldRenderSingle = computed(() => {
  if (props.fallback === 'hide') return hasPermissionSingle.value;
  return true;
});

const isDisabledSingle = computed(() => {
  if (props.fallback === 'disable') return !hasPermissionSingle.value;
  return false;
});

const isUploadButton = computed(() => props.action === 'upload' && !!props.uploadUrl);

const buttonDisabled = computed(() => isDisabledSingle.value || props.disabled || props.loading || isUploading.value);
const buttonLoading = computed(() => props.loading || isUploading.value);

const computedVariant = computed(() => props.variant || ActionVariants[props.action] || 'primary');
const computedIconVariant = computed(() => props.variant || ActionIconVariants[props.action] || 'secondary');
const computedIcon = computed(() => props.icon || (props.action ? ActionIcons[props.action] : null) || null);
const computedLabel = computed(() => props.label !== null ? props.label : ActionLabels[props.action] || '');

/**
 * Acoes cujo rotulo nao vale a largura em tela estreita.
 *
 * Exportar e arquivar sao secundarias em toda tela do sistema: quem entra num
 * modulo vai criar ou consultar, nao exportar. Com cinco botoes rotulados o
 * cabecalho do PAE e do Plantao quebrava em quatro linhas e o card recortava o
 * ultimo -- e no Plantao "Exportar Excel" ainda virava "Exp", que nao diz nada.
 *
 * Abaixo de `sm` elas ficam so com o icone. O rotulo volta a partir de `sm`.
 * Criar e analisar mantem o nome sempre: sao o motivo de a tela existir.
 */
const ACOES_SECUNDARIAS = ['export', 'archive'];

const rotuloEscondidoNoMobile = computed(() => {
  if (props.rotuloSoNoDesktop !== null) {
    return props.rotuloSoNoDesktop;
  }

  return ACOES_SECUNDARIAS.includes(props.action);
});

const tooltipTitle = computed(() => {
  if (!hasPermissionSingle.value && props.fallback === 'disable') {
    return props.tooltipText || 'Voce nao possui permissao para esta acao';
  }
  return props.tooltipText || computedLabel.value || '';
});

const handleClick = (event) => {
  if (!hasPermissionSingle.value || buttonDisabled.value) return;
  emit('click', event);
  if (isUploadButton.value) fileInputRef.value?.click();
};

const appendFormValue = (formData, key, value) => {
  if (value === null || value === undefined) return;
  if (Array.isArray(value)) {
    value.forEach((item) => appendFormValue(formData, `${key}[]`, item));
    return;
  }
  formData.append(key, value);
};

const buildUploadPayload = (files) => {
  const formData = new FormData();
  Object.entries(props.uploadData).forEach(([key, value]) => {
    appendFormValue(formData, key, value);
  });
  files.forEach((file) => {
    formData.append(props.uploadFieldName, file);
  });
  return formData;
};

const uploadFiles = (files) => {
  if (!files.length || !props.uploadUrl) return;

  isUploading.value = true;
  emit('upload-start', files);

  router.post(props.uploadUrl, buildUploadPayload(files), {
    preserveScroll: true,
    forceFormData: true,
    ...props.uploadOptions,
    onSuccess: (pageObj) => {
      props.uploadOptions.onSuccess?.(pageObj);
      emit('upload-success', { files, page: pageObj });
    },
    onError: (errors) => {
      props.uploadOptions.onError?.(errors);
      emit('upload-error', { files, errors });
    },
    onFinish: (visit) => {
      props.uploadOptions.onFinish?.(visit);
      isUploading.value = false;
      emit('upload-finish', { files, visit });
    },
  });
};

const handleFileChange = (event) => {
  const files = Array.from(event.target.files || []);
  emit('files-selected', files);
  uploadFiles(files);
  event.target.value = '';
};
</script>
