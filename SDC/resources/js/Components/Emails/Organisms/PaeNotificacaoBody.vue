<script setup lang="ts">
import EmailHeading from '../Atoms/EmailHeading.vue';
import EmailParagraph from '../Atoms/EmailParagraph.vue';
import EmailStrong from '../Atoms/EmailStrong.vue';
import EmailCampos from '../Molecules/EmailCampos.vue';

interface Pendencia {
    codigo: string;
    pasta: string;
    texto: string;
    artigos: string | null;
    observacao: string | null;
}

interface Campo {
    rotulo: string;
    valor: string;
}

// Emissao basica do protocolo (EmissaoProtocolo::basica), ja sem os campos vazios.
interface Emissao {
    protocolo?: Campo[];
    informacoes?: Campo[];
}

interface Props {
    protocoloNumero: string;
    barragemNome: string;
    ciclo: number;
    numSei: string;
    dtNotificacao: string;
    prazoFinal: string;
    pendencias: Pendencia[];
    emissao?: Emissao;
}

withDefaults(defineProps<Props>(), {
    emissao: () => ({}),
});

// O analista escreve a descricao em varias linhas; no e-mail cada linha vira <br>, como o nl2br do Blade.
const linhas = (texto: string | null): string[] => (texto ?? '').split(/\r?\n/);
</script>

<template>
    <EmailHeading :text="`Notificação ${ciclo} do protocolo PAE`" />

    <EmailParagraph>Prezado(a) Coordenador(a) do PAE,</EmailParagraph>

    <EmailParagraph>
        A análise do protocolo <EmailStrong>{{ protocoloNumero }}</EmailStrong><template v-if="barragemNome">, da barragem
        <EmailStrong>{{ barragemNome }}</EmailStrong></template>, encontrou pontos a corrigir. A notificação foi emitida em
        {{ dtNotificacao }}, no processo SEI {{ numSei }}.
    </EmailParagraph>

    <EmailParagraph>
        Prazo para resposta: <EmailStrong>{{ prazoFinal }}</EmailStrong>.
    </EmailParagraph>

    <template v-if="emissao.protocolo?.length">
        <EmailParagraph :size="16" font-weight="bold" margin="0 0 8px">Dados do protocolo</EmailParagraph>
        <EmailCampos :campos="emissao.protocolo" />
    </template>

    <template v-if="emissao.informacoes?.length">
        <EmailParagraph :size="16" font-weight="bold" margin="0 0 8px">Informações básicas</EmailParagraph>
        <EmailCampos :campos="emissao.informacoes" />
    </template>

    <template v-if="pendencias.length">
        <EmailParagraph :size="16" font-weight="bold" margin="0 0 8px">O que precisa ser corrigido</EmailParagraph>
        <EmailParagraph v-for="item in pendencias" :key="item.codigo" :size="14" margin="0 0 12px">
            <EmailStrong>{{ item.pasta }}, item {{ item.codigo }}:</EmailStrong> {{ item.texto }}<br />
            <template v-for="(linha, i) in linhas(item.observacao)" :key="i"><br v-if="i" />{{ linha }}</template><template v-if="item.artigos"> ({{ item.artigos }} da Resolução GMG nº 83/2024)</template>
        </EmailParagraph>
    </template>

    <EmailParagraph>Responda pelo processo SEI indicado acima.</EmailParagraph>

    <EmailParagraph :size="12" color="#64748B" margin="0">
        Mensagem enviada pelo SDC - Defesa Civil de Minas Gerais.
    </EmailParagraph>
</template>
