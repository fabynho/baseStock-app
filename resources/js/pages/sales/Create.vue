<script setup lang="ts">
import SaleForm from '@/components/sales/SaleForm.vue';
import { index, store } from '@/routes/sales';
import type { EnumOption, OverAvailableItem, Seller } from '@/types/stock';
import { Head } from '@inertiajs/vue3';

const props = defineProps<{
    sellers: Seller[];
    deliveryTypes: EnumOption[];
    overAvailable?: OverAvailableItem[] | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Vendas',
                href: index().url,
            },
            {
                title: 'Nova venda',
                href: '#',
            },
        ],
    },
});
</script>

<template>
    <Head title="Nova venda" />

    <SaleForm
        :sellers="props.sellers"
        :delivery-types="props.deliveryTypes"
        :over-available="props.overAvailable"
        :action="store.url()"
        :cancel-url="index().url"
    />
</template>
