<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import {
  AdjustmentsHorizontalIcon, ClipboardDocumentListIcon, DocumentCheckIcon, EyeIcon, FolderIcon, StarIcon, UserGroupIcon,
} from '@heroicons/vue/24/outline';
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import CancelarCursoModal from '@/Components/Organisms/Treinamento/Gestao/CancelarCursoModal.vue';
import { useMobile } from '@/Composables/useMobile';
import { useToast } from '@/Composables/useToast';
import { usePermissions } from '@/Composables/usePermissions';
import { pendenciasDe } from '@/Composables/treinamento/useProvaApi';

/**
 * Menu lateral do curso na Area do Gestor (rascunho 3, P1). Compartilhado
 * pelas abas do curso: so muda a entrada ativa. RN03 separa dois grupos: a
 * estrutura da turma (o que se monta: conteudo, provas, correcoes, previa) e
 * a gestao da turma (inscritos e desenho operacional: vagas, periodo,
 * cronograma), com a Gestao so para quem abre a gestao.
 *
 * Presencial, semipresencial e online tambem montam a grade (as pastas sao as
 * aulas da chamada), mas nao tem sala: provas, correcoes e previa ficam so no
 * EAD, e os inscritos sao as inscricoes com a chamada.
 *
 * Mesmo visual da pasta do protocolo PAE (PaeProtocoloPasta): cartao com
 * titulo por grupo, icone em cada tela e a tela aberta em azul cheio; no
 * celular, faixa rolavel. Ver detalhes, publicar e cancelar nao sao telas: ficam
 * num bloco proprio de situacao, fora da lista, e so aqui, em todas as abas.
 */

// Rotulos dos grupos centralizados: "Estrutura da turma" e provisorio (Ponto
// em Aberto 3 de issue_regras.md).
const ROTULO_GRUPO_ESTRUTURA = 'Estrutura da turma';
const ROTULO_GRUPO_GESTAO = 'Gestão da turma';
const ROTULOS_REDEC_VISIVEIS = 3;

const props = defineProps({
  curso: { type: Object, required: true },
  ativo: { type: String, required: true },
  pendentes: { type: Number, default: 0 },
  // Resumo do acesso do curso ({ modo, modo_label, total, redecs }); null quando a pagina nao o manda.
  listaVip: { type: Object, default: null },
  // Publicar da propria tela (o Conteudo mostra as pendencias e o "O que mudou"); sem ela vale o fluxo do menu.
  publicarNaTela: { type: Function, default: null },
  // Destino da aba Gestao quando nao e a do professor (gestor que nao leciona o curso, na Lista VIP).
  gestaoUrl: { type: String, default: null },
});

const { can } = usePermissions();
const { isMobile } = useMobile();

// Sala de aula (provas, correcoes, previa, andamento dos alunos e o publicar do conteudo): so o EAD;
// as rotas dela respondem 404 fora dele.
const ehEad = computed(() => props.curso.ead !== false);
// Area do curso (Conteudo e a Gestao da area): o servidor diz se quem ve a abre (CursoDoMenu).
const abreArea = computed(() => props.curso.area_do_curso !== false);

// Inscritos: no EAD com a area, o andamento dos alunos; nos demais, as inscricoes do curso com a
// chamada (o Voltar delas devolve a Gestao de onde vieram).
const entradaInscritos = computed(() => {
  if (ehEad.value && abreArea.value) {
    return { chave: 'alunos', rotulo: 'Inscritos', icone: UserGroupIcon, dica: 'Andamento dos alunos aprovados no curso', href: route('treinamentos.professor.alunos', props.curso.id) };
  }

  if (!can('treinamento.inscricoes.view')) return null;

  return {
    chave: 'inscritos',
    rotulo: 'Inscritos',
    icone: UserGroupIcon,
    dica: ehEad.value ? 'Inscrições do curso, por turma' : 'Inscrições e chamada do curso, por aula',
    href: route('treinamentos.inscricoes.index', {
      treinamento: props.curso.id,
      origem: abreArea.value ? 'treinamentos.professor.gestao' : 'treinamentos.gestor.show',
    }),
    contador: props.curso.total_inscricoes ?? 0,
    varianteContador: 'default',
  };
});

const urlDaGestao = computed(() => props.gestaoUrl
  ?? route(abreArea.value ? 'treinamentos.professor.gestao' : 'treinamentos.gestor.show', props.curso.id));

// `dica` vira o title de cada tela: diz o que ha nela antes do clique.
const grupos = computed(() => [
  {
    titulo: ROTULO_GRUPO_ESTRUTURA,
    visivel: abreArea.value,
    entradas: ehEad.value
      ? [
        { chave: 'conteudo', rotulo: 'Conteúdo', icone: FolderIcon, dica: 'Pastas e itens do curso, na ordem que o aluno vê', href: route('treinamentos.professor.conteudo', props.curso.id) },
        { chave: 'provas', rotulo: 'Provas', icone: ClipboardDocumentListIcon, dica: 'Questões e configuração das provas de cada pasta', href: route('treinamentos.professor.provas', props.curso.id) },
        { chave: 'correcoes', rotulo: 'Correções', icone: DocumentCheckIcon, dica: 'Entregas de projeto aguardando correção', href: route('treinamentos.professor.correcoes', props.curso.id), contador: props.pendentes },
        { chave: 'previa', rotulo: 'Prévia', icone: EyeIcon, dica: 'Ver o curso como o aluno vê', href: route('treinamentos.professor.previa', props.curso.id) },
      ]
      : [
        { chave: 'conteudo', rotulo: 'Conteúdo', icone: FolderIcon, dica: 'Aulas (pastas) da chamada e materiais de apoio', href: route('treinamentos.professor.conteudo', props.curso.id) },
      ],
  },
  {
    titulo: ROTULO_GRUPO_GESTAO,
    visivel: true,
    entradas: [
      ...(entradaInscritos.value ? [entradaInscritos.value] : []),
      ...(can('treinamento.gestor.acessar')
        ? [
          { chave: 'gestao', rotulo: 'Gestão', icone: AdjustmentsHorizontalIcon, dica: 'Vagas, período, cronograma e histórico do curso', href: urlDaGestao.value },
          {
            chave: 'lista-vip',
            rotulo: 'Lista VIP',
            icone: StarIcon,
            dica: 'Quem pode ver e se inscrever neste curso',
            href: route('treinamentos.gestor.lista-vip', props.curso.id),
            contador: props.listaVip?.modo === 'LISTA_VIP' ? props.listaVip.total : 0,
            varianteContador: 'default',
          },
        ]
        : []),
    ],
  },
].filter((grupo) => grupo.visivel && grupo.entradas.length > 0));

// Linha de acesso da "Situacao do curso": so aparece quando o curso nao e aberto a todos.
const textoAcesso = computed(() => {
  const lista = props.listaVip;
  if (!lista) return null;

  if (lista.modo === 'LISTA_VIP') {
    return `Acesso: só a lista VIP (${lista.total} ${lista.total === 1 ? 'pessoa' : 'pessoas'})`;
  }

  if (lista.modo === 'REDECS') {
    const rotulos = (lista.redecs ?? []).map((r) => r.label ?? `REDEC ${r.id}`);
    const resto = rotulos.length - ROTULOS_REDEC_VISIVEIS;
    const visiveis = rotulos.slice(0, ROTULOS_REDEC_VISIVEIS).join(', ');

    return `Acesso: só as REDECs: ${visiveis}${resto > 0 ? ` e mais ${resto}` : ''}`;
  }

  if (lista.modo === 'COMPDECS') {
    const rotulos = (lista.compdecs ?? []).map((c) => c.label ?? c.nome ?? `Município ${c.id}`);
    const resto = rotulos.length - ROTULOS_REDEC_VISIVEIS;
    const visiveis = rotulos.slice(0, ROTULOS_REDEC_VISIVEIS).join(', ');

    return rotulos.length
      ? `Acesso: só as COMPDECs de ${visiveis}${resto > 0 ? ` e mais ${resto}` : ''}`
      : 'Acesso: só as COMPDECs escolhidas';
  }

  return null;
});

const tituloGrupoClasses = 'px-3 pb-2 text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400';

function classeEntrada(chave) {
  return chave === props.ativo
    ? 'bg-blue-600 text-white shadow-sm'
    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-700/60 dark:hover:text-white';
}

// Publicar e cancelar moram so aqui, em todas as abas: nenhuma tela repete o botao.
// No EAD o publicar e o do conteudo (rota do professor, que confere itens e provas); fora dele e a
// rota de sempre do curso (TreinamentoPublicarController), que pede quem edita cursos.
const mostrarPublicar = computed(() => !props.curso.publicado && (ehEad.value ? abreArea.value : can('treinamento.cursos.edit')));
const podeCancelar = computed(() => can('treinamento.cursos.cancelar') && props.curso.cancelavel === true);
const modalCancelar = ref(false);

const { show: toast } = useToast();

const urlPublicar = () => route('treinamentos.professor.publicar', props.curso.id);

const urlConteudo = () => route('treinamentos.professor.conteudo', props.curso.id);

// Versao > 1 exige o "O que mudou": o modal vive no Conteudo, que le ?publicar=1 ao abrir.
function pedirNotasNoConteudo() {
  router.visit(urlConteudo(), { data: { publicar: 1 } });
}

// Fora do EAD nao ha pendencia de conteudo: a rota do curso so recusa curso concluido ou cancelado.
function publicarForaDoEad() {
  router.post(route('treinamentos.publicar', props.curso.id), {}, {
    preserveScroll: true,
    onError: (erros) => toast(erros?.status ?? 'Não foi possível publicar o curso.', 'error'),
  });
}

// As pendencias so chegam na resposta do publicar e somem ao navegar: fora do
// Conteudo, e so quando o erro traz pendencias, leva o professor para la e repete a
// tentativa uma unica vez (bloqueada de novo) para a lista aparecer onde e exibida.
function publicar() {
  if (!ehEad.value) {
    publicarForaDoEad();

    return;
  }

  if (props.publicarNaTela) {
    props.publicarNaTela();

    return;
  }

  // Nem toda aba conhece a versao: nela, o erro de versao_notas faz o mesmo desvio abaixo.
  if ((props.curso.versao ?? 1) > 1) {
    pedirNotasNoConteudo();

    return;
  }

  router.post(urlPublicar(), {}, {
    preserveScroll: true,
    onError: (erros) => {
      if (erros?.versao_notas) {
        pedirNotasNoConteudo();

        return;
      }

      if (pendenciasDe(erros).length === 0) {
        toast(erros?.publicar ?? 'Não foi possível publicar o curso.', 'error');

        return;
      }

      toast('O curso não pode ser publicado ainda. Veja as pendências na aba Conteúdo.', 'error');
      if (props.ativo === 'conteudo') return;

      router.visit(urlConteudo(), {
        onSuccess: () => router.post(urlPublicar(), {}, { preserveScroll: true }),
      });
    },
  });
}
</script>

<template>
  <nav aria-label="Menu do curso" class="min-w-0">
    <div :class="isMobile ? 'space-y-2' : 'sticky top-4 rounded-xl border border-slate-200 bg-white p-2 dark:border-slate-700 dark:bg-slate-800/50'">
      <!-- Celular: as telas viram uma faixa rolavel; quem transborda rola dentro de si. -->
      <div v-if="isMobile" class="min-w-0 overflow-x-auto rounded-xl bg-slate-100 p-1.5 [scrollbar-width:none] dark:bg-slate-800/30 [&::-webkit-scrollbar]:hidden">
        <ul class="flex w-max items-center gap-1">
          <template v-for="(grupo, indice) in grupos" :key="grupo.titulo">
            <li v-if="indice > 0" class="mx-1 h-5 w-px bg-slate-300 dark:bg-slate-600" aria-hidden="true" />
            <li v-for="entrada in grupo.entradas" :key="entrada.chave">
              <Link
                :href="entrada.href"
                class="flex items-center gap-2 whitespace-nowrap rounded-lg px-3 py-2 text-sm font-medium transition-colors"
                :class="classeEntrada(entrada.chave)"
                :aria-current="entrada.chave === ativo ? 'page' : undefined"
                :title="entrada.dica"
              >
                <component :is="entrada.icone" class="h-4 w-4 flex-shrink-0" />
                {{ entrada.rotulo }}
                <Badge v-if="entrada.contador > 0" :variant="entrada.varianteContador ?? 'warning'" size="sm">{{ entrada.contador }}</Badge>
              </Link>
            </li>
          </template>
        </ul>
      </div>

      <!-- Desktop: cartao lateral com um titulo por grupo, como a pasta do protocolo PAE. -->
      <template v-else>
        <template v-for="(grupo, indice) in grupos" :key="grupo.titulo">
          <p :class="[tituloGrupoClasses, indice > 0 ? 'mt-3 border-t border-slate-200 pt-3 dark:border-slate-700' : 'pt-1']">
            {{ grupo.titulo }}
          </p>
          <ul class="space-y-0.5">
            <li v-for="entrada in grupo.entradas" :key="entrada.chave">
              <Link
                :href="entrada.href"
                class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-medium transition-colors"
                :class="classeEntrada(entrada.chave)"
                :aria-current="entrada.chave === ativo ? 'page' : undefined"
                :title="entrada.dica"
              >
                <component :is="entrada.icone" class="h-4 w-4 flex-shrink-0" />
                <span class="min-w-0 flex-1 truncate">{{ entrada.rotulo }}</span>
                <Badge v-if="entrada.contador > 0" :variant="entrada.varianteContador ?? 'warning'" size="sm">{{ entrada.contador }}</Badge>
              </Link>
            </li>
          </ul>
        </template>
      </template>

      <!-- Situacao do curso: estado e acao, fora da lista de telas. -->
      <div :class="isMobile ? 'flex flex-wrap items-center justify-between gap-2 px-1' : 'mt-3 border-t border-slate-200 pb-1 pt-3 dark:border-slate-700'">
        <p v-if="!isMobile" :class="tituloGrupoClasses">Situação do curso</p>
        <div :class="isMobile ? 'flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1' : 'space-y-1.5 px-3'">
          <Badge :variant="curso.publicado ? 'success' : 'warning'" size="sm">{{ curso.publicado ? 'Publicado' : 'Rascunho' }}</Badge>
          <p v-if="!curso.publicado" class="text-xs leading-snug text-slate-500 dark:text-slate-400">
            Os alunos só veem esta versão depois de publicada.
          </p>
          <p v-if="textoAcesso" class="text-xs leading-snug text-slate-500 dark:text-slate-400">{{ textoAcesso }}</p>
        </div>
        <div :class="isMobile ? 'flex flex-wrap gap-2' : 'mt-3 space-y-2'">
          <Button v-if="can('treinamento.cursos.view')" size="sm" variant="outline" :full-width="!isMobile" :href="route('treinamentos.show', curso.id)">
            Ver detalhes do curso
          </Button>
          <Button v-if="mostrarPublicar" size="sm" variant="success" :full-width="!isMobile" @click="publicar">Publicar curso</Button>
          <Button v-if="podeCancelar" size="sm" variant="danger" :full-width="!isMobile" @click="modalCancelar = true">Cancelar curso</Button>
        </div>
      </div>
    </div>

    <CancelarCursoModal
      v-if="podeCancelar"
      :show="modalCancelar"
      :treinamento-id="curso.id"
      :titulo-curso="curso.titulo"
      @fechar="modalCancelar = false"
    />
  </nav>
</template>
