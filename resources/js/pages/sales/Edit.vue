<script setup lang="ts">
import SaleForm from '@/components/sales/SaleForm.vue';
import { index, show, update } from '@/routes/sales';
import type { EnumOption, OverAvailableItem, Sale, Seller } from '@/types/stock';
import { Head } from '@inertiajs/vue3';

const props = defineProps<{
    sale: Sale;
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
                title: 'Editar',
                href: '#',
            },
        ],
    },
});
</script>

<template>
    <Head :title="`Editar venda ${props.sale.document_number}`" />

    <SaleForm
        :sale="props.sale"
        :sellers="props.sellers"
        :delivery-types="props.deliveryTypes"
        :over-available="props.overAvailable"
        :action="update.url(props.sale.id)"
        :cancel-url="show(props.sale.id).url"
        description="Atualize os dados e os itens da venda pendente."
    />
</template>
