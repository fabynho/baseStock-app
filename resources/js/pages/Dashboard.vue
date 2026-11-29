<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDateTime, formatM2 } from '@/lib/format';
import { qtyClass, qtyLabel } from '@/lib/movements';
import { create as breakageCreate } from '@/routes/breakages';
import { create as returnCreate } from '@/routes/customer-returns';
import { dashboard } from '@/routes';
import { index as deliveriesIndex } from '@/routes/deliveres';
import { show as floorShow } from '@/routes/floors';
import { index as movementsIndex } from '@/routes/movements';
import { create as purchaseCreate } from '@/routes/purchases';
import { create as saleCreate, show as saleShow } from '@/routes/sales';
import { index as stockIndex } from '@/routes/stock';
import type { EnumOption, Floor, StockMovement } from '@/types/stock';
import { Head, Link } from '@inertiajs/vue3';
import { AlertTriangle, ArrowDownToLine, Boxes, PackageMinus, RotateCcw, ShoppingBag, Truck } from '@lucide/vue';

interface PendingSale {
    id: number;
    document_number: string;
    customer_name: string;
    seller: string | null;
    delivery_type: EnumOption;
    sold_at: string;
    total_m2: string;
}

defineProps<{
    stats: {
        physical: string;
        committed: string;
        available: string;
        pending_deliveries: number;
        below_minimum: number;
        out_today: string;
    };
    pending: PendingSale[];
    lowStock: Floor[];
    recentMovements: StockMovement[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
    },
});
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading title="Dashboard" description="Visão geral do estoque e pendências do dia" />

            <div class="flex flex-wrap items-center gap-2">
                <Button as-child>
                    <Link :href="saleCreate()"><ShoppingBag class="h-4 w-4" />Nova venda</Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="purchaseCreate()"><ArrowDownToLine class="h-4 w-4" />Nova compra</Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="returnCreate()"><RotateCcw class="h-4 w-4" />Devolução</Link>
                </Button>
                <Button variant="outline" as-child>
                    <Link :href="breakageCreate()"><PackageMinus class="h-4 w-4" />Avaria</Link>
                </Button>
            </div>
        </div>

        <!-- Indicadores -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Estoque físico (m²)</p>
                <p class="text-2xl font-semibold tabular-nums">{{ formatM2(stats.physical) }}</p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Comprometido (m²)</p>
                <p class="text-2xl font-semibold tabular-nums">{{ formatM2(stats.committed) }}</p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Disponível para venda (m²)</p>
                <p class="text-2xl font-semibold tabular-nums">{{ formatM2(stats.available) }}</p>
            </div>

            <Link :href="deliveriesIndex()" class="flex items-center justify-between rounded-xl border p-4 transition-colors hover:bg-muted/40">
                <div>
                    <p class="text-sm text-muted-foreground">Entregas / retiradas pendentes</p>
                    <p class="text-2xl font-semibold tabular-nums">{{ stats.pending_deliveries }}</p>
                </div>
                <Truck class="h-5 w-5 text-muted-foreground" />
            </Link>

            <Link
                :href="stockIndex({ query: { below_minimum: 1 } })"
                class="flex items-center justify-between rounded-xl border p-4 transition-colors hover:bg-muted/40"
                :class="{ 'border-amber-500/60': stats.below_minimum > 0 }"
            >
                <div>
                    <p class="text-sm text-muted-foreground">Pisos abaixo do mínimo</p>
                    <p class="text-2xl font-semibold tabular-nums" :class="{ 'text-amber-600 dark:text-amber-400': stats.below_minimum > 0 }">
                        {{ stats.below_minimum }}
                    </p>
                </div>
                <AlertTriangle class="h-5 w-5" :class="stats.below_minimum > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-muted-foreground'" />
            </Link>

            <div class="flex items-center justify-between rounded-xl border p-4">
                <div>
                    <p class="text-sm text-muted-foreground">Saídas de hoje (m²)</p>
                    <p class="text-2xl font-semibold tabular-nums">{{ formatM2(stats.out_today) }}</p>
                </div>
                <Boxes class="h-5 w-5 text-muted-foreground" />
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-5">
            <!-- Entregas pendentes -->
            <div class="space-y-3 xl:col-span-3">
                <div class="flex items-center justify-between">
                    <h2 class="font-medium">Entregas pendentes mais antigas</h2>
                    <Button variant="link" size="sm" as-child>
                        <Link :href="deliveriesIndex()">Ver fila completa</Link>
                    </Button>
                </div>

                <div class="rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Documento</TableHead>
                                <TableHead>Cliente</TableHead>
                                <TableHead>Tipo</TableHead>
                                <TableHead class="text-right">m²</TableHead>
                                <TableHead>Venda</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="pending.length === 0">
                                <TableCell colspan="5" class="h-20 text-center text-muted-foreground">Nenhuma entrega pendente.</TableCell>
                            </TableRow>
                            <TableRow v-for="sale in pending" :key="sale.id">
                                <TableCell class="font-medium">
                                    <Link :href="saleShow(sale.id)" class="underline-offset-4 hover:underline">{{ sale.document_number }}</Link>
                                </TableCell>
                                <TableCell>{{ sale.customer_name }}</TableCell>
                                <TableCell><Badge variant="outline">{{ sale.delivery_type.label }}</Badge></TableCell>
                                <TableCell class="text-right tabular-nums">{{ formatM2(sale.total_m2) }}</TableCell>
                                <TableCell>{{ formatDateTime(sale.sold_at) }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </div>

            <!-- Estoque baixo -->
            <div class="space-y-3 xl:col-span-2">
                <div class="flex items-center justify-between">
                    <h2 class="font-medium">Abaixo do estoque mínimo</h2>
                    <Button variant="link" size="sm" as-child>
                        <Link :href="stockIndex({ query: { below_minimum: 1 } })">Ver todos</Link>
                    </Button>
                </div>

                <div class="rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Piso</TableHead>
                                <TableHead class="text-right">Disponível</TableHead>
                                <TableHead class="text-right">Mínimo</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="lowStock.length === 0">
                                <TableCell colspan="3" class="h-20 text-center text-muted-foreground">Tudo acima do mínimo.</TableCell>
                            </TableRow>
                            <TableRow v-for="floor in lowStock" :key="floor.id">
                                <TableCell>
                                    <Link :href="floorShow(floor.id)" class="font-medium underline-offset-4 hover:underline">{{ floor.code }}</Link>
                                    <span class="block max-w-[14rem] truncate text-xs text-muted-foreground" :title="floor.description">{{ floor.description }}</span>
                                </TableCell>
                                <TableCell class="text-right font-medium text-amber-600 tabular-nums dark:text-amber-400">{{ formatM2(floor.available_stock) }}</TableCell>
                                <TableCell class="text-right text-muted-foreground tabular-nums">{{ formatM2(floor.min_stock_alert) }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </div>
        </div>

        <!-- Últimas movimentações -->
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="font-medium">Últimas movimentações</h2>
                <Button variant="link" size="sm" as-child>
                    <Link :href="movementsIndex()">Abrir Kardex</Link>
                </Button>
            </div>

            <div class="rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead class="w-40">Data</TableHead>
                            <TableHead>Piso</TableHead>
                            <TableHead>Tipo</TableHead>
                            <TableHead>Documento</TableHead>
                            <TableHead class="text-right">Quantidade (m²)</TableHead>
                            <TableHead>Usuário</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="recentMovements.length === 0">
                            <TableCell colspan="6" class="h-20 text-center text-muted-foreground">Nenhuma movimentação ainda.</TableCell>
                        </TableRow>
                        <TableRow v-for="m in recentMovements" :key="m.id">
                            <TableCell>{{ formatDateTime(m.created_at) }}</TableCell>
                            <TableCell>
                                <Link v-if="m.floor" :href="floorShow(m.floor.id)" class="font-medium underline-offset-4 hover:underline">{{ m.floor.code }}</Link>
                                <span v-else>—</span>
                            </TableCell>
                            <TableCell>{{ m.type.label }}</TableCell>
                            <TableCell>{{ m.document_number || '—' }}</TableCell>
                            <TableCell class="text-right font-medium tabular-nums" :class="qtyClass(m)">{{ qtyLabel(m) }}</TableCell>
                            <TableCell>{{ m.user?.name ?? '—' }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </div>
    </div>
</template>