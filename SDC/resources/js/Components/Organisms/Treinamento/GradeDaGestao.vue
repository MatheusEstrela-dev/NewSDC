<script setup>
/**
 * Grade de capacitacoes da lista unificada: o cartao de curso com capa (envio da
 * capa nos EAD), selos, "#id · criado em" e os botoes de cada caso (Visualizar,
 * Conteudo, Abrir, Inscritos, Gestao, ciclo e certificado de instrutor).
 * Os cartoes vem prontos do backend (Support/CartoesDaGestao).
 */
import Badge from '@/Components/Atoms/Badge/Badge.vue';
import Button from '@/Components/Atoms/Button/Button.vue';
import ListEmptyState from '@/Components/Molecules/ListEmptyState.vue';
import CursoEadCard from '@/Components/Molecules/Treinamento/CursoEadCard.vue';
import CapaCursoUpload from '@/Components/Molecules/Treinamento/CapaCursoUpload.vue';
import IdentificacaoDoCurso from '@/Components/Molecules/Treinamento/IdentificacaoDoCurso.vue';
import AcoesCicloCurso from '@/Components/Organisms/Treinamento/Professor/AcoesCicloCurso.vue';

defineProps({
  cartoes: { type: Array, default: () => [] },
  // Gestao (cronograma, vagas, periodo): o destino vem no cartao (da area do curso, ou a avulsa).
  podeGestao: { type: Boolean, default: false },
});

// Periodo do curso presencial/evento (datas YYYY-MM-DD, sem fuso: formata sem passar por Date).
const dataBr = (iso) => (iso ? iso.split('-').reverse().join('/') : '');

function periodoDe(curso) {
  const inicio = dataBr(curso.data_inicio);
  const fim = dataBr(curso.data_fim);
  if (inicio && fim && inicio !== fim) return `${inicio} a ${fim}`;
  return inicio || fim;
}

// A impressao e uma pagina Blade, fora do Inertia: abre em aba propria.
function abrirCertificado(url) {
  window.open(url, '_blank', 'noopener');
}
</script>

<template>
  <div>
    <ListEmptyState
      v-if="cartoes.length === 0"
      title="Nenhuma capacitação encontrada"
      helper="Tente ajustar os filtros ou crie uma nova capacitação"
    />

    <div v-else class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
      <CursoEadCard v-for="curso in cartoes" :key="curso.id" :curso="curso" modo="professor">
        <template v-if="curso.gerencia && curso.eh_ead" #capa-acoes>
          <CapaCursoUpload :curso="curso" />
        </template>

        <template #sob-titulo>
          <IdentificacaoDoCurso :numero="curso.numero" :criado-em="curso.criado_em" class="mt-0.5" />
        </template>

        <template #corpo>
          <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
            <Badge v-if="!curso.eh_ead" variant="info">{{ curso.modalidade_label }}</Badge>
            <span>Público: {{ curso.publico_alvo_label }}</span>
            <span v-if="!curso.eh_ead && periodoDe(curso)">{{ periodoDe(curso) }}</span>
            <span v-if="!curso.eh_ead && curso.local" class="min-w-0 break-words">{{ curso.local }}</span>
            <span>{{ curso.alunos }} {{ curso.eh_ead ? 'aluno(s)' : 'inscrito(s)' }}</span>
            <Badge v-if="curso.eh_ead && curso.designado === false" variant="warning">Sem professor designado</Badge>
          </div>
        </template>

        <template #rodape>
          <div v-if="!curso.eh_ead" class="flex flex-wrap gap-2">
            <!-- Quem abre a area do curso monta as aulas (pastas) da chamada no Conteudo. -->
            <Button v-if="curso.url_conteudo" size="sm" :href="curso.url_conteudo">Conteúdo</Button>
            <Button v-else size="sm" :href="curso.url_abrir">Abrir</Button>
            <Button size="sm" variant="outline" :href="curso.url_visualizar">Visualizar</Button>
            <Button size="sm" variant="outline" :href="curso.url_inscritos">Inscritos</Button>
            <Button v-if="podeGestao && curso.url_gestao" size="sm" variant="outline" :href="curso.url_gestao">Gestão</Button>
          </div>
          <div v-else class="flex flex-wrap gap-2">
            <!-- Sem "Previa" aqui: ela ja fica no menu do curso (Estrutura da turma). -->
            <Button v-if="curso.url_conteudo" size="sm" :href="curso.url_conteudo">Conteúdo</Button>
            <Button size="sm" variant="outline" :href="curso.url_visualizar">Visualizar</Button>
            <Button v-if="podeGestao && curso.url_gestao" size="sm" variant="outline" :href="curso.url_gestao">Gestão</Button>
            <AcoesCicloCurso :curso="curso" />
            <Button v-if="curso.certificado_instrutor_url" size="sm" variant="secondary" @click="abrirCertificado(curso.certificado_instrutor_url)">
              Certificado de instrutor
            </Button>
          </div>
        </template>
      </CursoEadCard>
    </div>
  </div>
</template>
