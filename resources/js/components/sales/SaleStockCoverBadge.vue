<script setup lang="ts">
import { Badge } from '@/components/ui/badge';
import { formatM2 } from '@/lib/format';
import type { StockCover } from '@/types/stock';
import { computed } from 'vue';

const props = defineProps<{
    cover?: StockCover | null;
}>();

const title = computed(() => {
    if (!props.cover) return undefined;
    if (props.cover.ready) return 'O estoque físico cobre todos os itens desta venda.';

    return props.cover.shortages
        .map((s) => `${s.code}: faltam ${formatM2(s.missing)} m² (físico ${formatM2(s.physical)} m², venda ${formatM2(s.requested)} m²)`)
        .join('\n');
});
</script>

<template>
    <Badge
        v-if="cover"
        variant="outline"
        :title="title"
        :class="cover.ready ? 'border-emerald-500 text-emerald-600 dark:text-emerald-400' : 'border-amber-500 text-amber-600 dark:text-amber-400'"
    >
        {{ cover.ready ? 'Pronta' : 'Aguardando estoque' }}
    </Badge>
</template>