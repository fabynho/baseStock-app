<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 40 40"
        :class="className"
        v-bind="$attrs"
    >
        <!-- Grupo principal com preenchimento padrão (pode ser controlado por Tailwind text-blue-600, etc.) -->
        <g fill="currentColor">
            <!-- Camada Superior: Placas de Piso Isométricas (Paginação/Cerâmica) -->
            <!-- Placa Superior Esquerda -->
            <path d="M 20,4.5 L 11,9.7 L 20,14.9 L 29,9.7 Z" opacity="0.95" />
            
            <!-- Placa Direita (Estoque / Pilha) -->
            <path d="M 20.5,16 L 29.5,10.8 L 29.5,14 L 20.5,19.2 Z" opacity="0.85" />
            <path d="M 20.5,19.2 L 29.5,14 L 33,16 L 24,21.2 Z" opacity="0.9" />
            
            <!-- Placa Esquerda (Estoque / Pilha) -->
            <path d="M 19.5,16 L 10.5,10.8 L 10.5,14 L 19.5,19.2 Z" opacity="0.75" />
            <path d="M 19.5,19.2 L 10.5,14 L 7,16 L 16,21.2 Z" opacity="0.8" />

            <!-- Camada Intermediária / Segundo Nível de Piso -->
            <path d="M 20,16.5 L 8.5,9.8 L 4,12.4 L 15.5,19.1 Z" opacity="0.6" />
            <path d="M 20,16.5 L 31.5,9.8 L 36,12.4 L 24.5,19.1 Z" opacity="0.65" />

            <!-- Camada de Base / Servidor / Armazenamento (Local On-Premise) -->
            <!-- Base Isométrica Estilo Servidor Rack com divisões de estoque -->
            <path d="M 20,23.5 L 5,14.8 L 5,23.5 L 20,32.2 Z" opacity="0.85" />
            <path d="M 20,23.5 L 35,14.8 L 35,23.5 L 20,32.2 Z" opacity="0.7" />
            
            <!-- Suportes / Base de Fixação de Dados / Rede Local -->
            <path d="M 5,25.5 L 20,34.2 L 35,25.5 L 35,28.5 L 20,37.2 L 5,28.5 Z" />
            
            <!-- Linhas/Conexões de Servidor / Slots de Estoque -->
            <path d="M 9,21 L 16,25 L 16,26 L 9,22 Z" opacity="0.5" fill="#FFF" />
            <path d="M 31,21 L 24,25 L 24,26 L 31,22 Z" opacity="0.5" fill="#FFF" />
        </g>
    </svg>
</template>