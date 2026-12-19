<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import DataPagination from '@/components/DataPagination.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDate, formatDateTime } from '@/lib/format';
import { create, index, show } from '@/routes/purchases';
import type { Paginated, Purchase } from '@/types/stock';
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus, Search, X } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';

const props = defineProps<{
    purchases: Paginated<Purchase>;
    filters: { search?: string | null; date_from?: string | null; date_to?: string | null };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Compras',
                href: index().url,
            },
        ],
    },
});

const filters = reactive({
    search: props.filters.search ?? '',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
});

const hasFilters = computed(() => {
    return filters.search || filters.date_from || filters.date_to;
});

function getFilterParams(extra: Record<string, string | number | undefined> = {}) {
    return {
        search: filters.search || undefined,
        date_from: filters.date_from || undefined,
        date_to: filters.date_to || undefined,
        ...extra,
    };
};

function visitPurchase(params: Record<string, string | number | undefined>) {
    router.get(index().url, params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

function goToPage(page: number) {
    if (page < 1 || page > props.purchases.meta.last_page || page === props.purchases.meta.current_page) {
        return;
    }

    visitPurchase(getFilterParams({ page }));
}

// Filtros recarregam só a lista; a busca por texto tem debounce.
let timer: ReturnType<typeof setTimeout>;

watch(filters, () => {
    clearTimeout(timer);
    timer = setTimeout(() => {
        visitPurchase(getFilterParams({ page: 1 }));
    }, 300);
});

function openPurchase(event: MouseEvent, purchase: Purchase) {
    // Clique no próprio link: deixa o <Link> cuidar
    if ((event.target as HTMLElement).closest('a')) return;

    // Usuário selecionando texto (ex.: copiar a referência): não navega
    if (window.getSelection()?.toString()) return;

    const url = show(purchase.id).url;

    // Ctrl/Cmd + clique abre em nova aba
    if (event.ctrlKey || event.metaKey) {
        window.open(url, '_blank');
        return;
    }

    router.visit(url);
}

const clearFilters = () => {
    filters.search = '';
    filters.date_from = '';
    filters.date_to = '';
};

</script>

<template>
    <Head title="Compras" />

    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading title="Compras" description="Entradas de estoque por compra de fornecedor" />

            <Button as-child>
                <Link :href="create()">
                    <Plus class="h-4 w-4" />
                    Nova compra
                </Link>
            </Button>
        </div>

        <div class="flex flex-wrap items-end gap-4">
            <div class="relative w-full max-w-sm">
                <Search class="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                <Input v-model="filters.search" class="pl-9" placeholder="Buscar por documento ou fornecedor" autocomplete="off" />
            </div>

            <div class="grid gap-1">
                <Label for="date_from" class="text-xs text-muted-foreground">Entrada de</Label>
                <Input id="date_from" v-model="filters.date_from" type="date" />
            </div>

            <div class="grid gap-1">
                <Label for="date_to" class="text-xs text-muted-foreground">Entrada até</Label>
                <Input id="date_to" v-model="filters.date_to" type="date" />
            </div>
            <Button v-if="hasFilters" variant="ghost" @click="clearFilters">
                <X class="h-4 w-4" />
                Limpar filtros
            </Button>
        </div>

        <div class="rounded-xl border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Documento</TableHead>
                        <TableHead>Fornecedor</TableHead>
                        <TableHead class="w-36">Data do documento</TableHead>
                        <TableHead class="w-40">Entrada em</TableHead>
                        <TableHead>Registrado por</TableHead>
                    </TableRow>
                </TableHeader>

                <TableBody>
                    <TableRow v-if="purchases.data.length === 0">
                        <TableCell colspan="5" class="h-24 text-center text-muted-foreground">Nenhuma compra encontrada.</TableCell>
                    </TableRow>

                    <TableRow 
                        v-for="purchase in purchases.data" 
                        :key="purchase.id"
                        class="cursor-pointer"
                        @click="openPurchase($event, purchase)"
                    >
                        <TableCell class="font-medium">
                            <Link :href="show(purchase.id)" class="underline-offset-4 hover:underline">{{ purchase.document_number }}</Link>
                        </TableCell>
                        <TableCell>{{ purchase.supplier_name }}</TableCell>
                        <TableCell>{{ formatDate(purchase.document_date) }}</TableCell>
                        <TableCell>{{ formatDateTime(purchase.received_at) }}</TableCell>
                        <TableCell>{{ purchase.creator?.name ?? '—' }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <DataPagination
            :meta="purchases.meta"
            @changePage="goToPage"
        />
    </div>
</template>
