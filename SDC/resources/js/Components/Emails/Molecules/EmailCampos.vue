<script setup lang="ts">
// Tabela rotulo/valor do corpo do e-mail (ex.: emissao do protocolo PAE). Tabela
// e estilo inline, como o resto do e-mail: o Outlook ignora flex e CSS externo.
interface Campo {
    rotulo: string;
    valor: string;
}

interface Props {
    campos: Campo[];
}

defineProps<Props>();

const celula = {
    padding: '6px 8px 6px 0',
    borderBottom: '1px solid #E5E9F0',
    fontFamily: 'Arial, Helvetica, sans-serif',
    verticalAlign: 'top',
    lineHeight: '1.4',
};
</script>

<template>
    <table
        width="100%"
        cellpadding="0"
        cellspacing="0"
        border="0"
        :style="{ margin: '0 0 16px', borderCollapse: 'collapse' }"
    >
        <tr v-for="campo in campos" :key="campo.rotulo">
            <td :style="{ ...celula, width: '40%', fontSize: '13px', color: '#64748B' }">{{ campo.rotulo }}</td>
            <td :style="{ ...celula, fontSize: '14px', color: '#0B1F3A' }">{{ campo.valor }}</td>
        </tr>
    </table>
</template>
