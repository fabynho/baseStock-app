<script setup lang="ts">
import FloorSearchInput from '@/components/floors/FloorSearchInput.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableFooter, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatM2, parseDecimal, toDecimalInput } from '@/lib/format';
import { index, store } from '@/routes/sales';
import type { EnumOption, Floor, OverAvailableItem, Seller } from '@/types/stock';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { AlertTriangle, LoaderCircle, Plus, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';

const props = defineProps<{
    sellers: Seller[];
    deliveryTypes: EnumOption[];
    overAvailable?: OverAvailableItem[] | null; // aviso devolvido pelo backend (flash)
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

// Cabeçalho da venda. `sold_at` vazio = agora (o backend usa now()).
const form = useForm({
    document_number: '',
    customer_name: '',
    seller_id: '',
    delivery_type: '',
    sold_at: '',
    notes: '',
});

// O tipo de entrega define o efeito no estoque — por isso não há valor pré-selecionado.
const deliveryHint = computed(() => {
    if (form.delivery_type === 'immediate') {
        return 'Retirada imediata: baixa direta do estoque físico agora.';
    }
    if (form.delivery_type === 'scheduled_delivery' || form.delivery_type === 'customer_pickup') {
        return 'Reserva o estoque (comprometido) até a entrega/retirada ser confirmada.';
    }
    return null;
});

// Itens ficam fora do useForm para permitir campos auxiliares (caixas) sem enviá-los.
interface Row {
    key: number;
    floor_id: string;
    floor: Floor | null;
    boxes: string;
    quantity: string;
}

let nextKey = 1;
const newRow = (): Row => ({ key: nextKey++, floor_id: '', floor: null, boxes: '', quantity: '' });
const rows = ref<Row[]>([newRow()]);

const floorOf = (row: Row): Floor | undefined => row.floor ?? undefined;

// Evita o mesmo piso em duas linhas (o backend também rejeita).
const isTaken = (floorId: number, row: Row) => rows.value.some((r) => r.key !== row.key && r.floor_id === String(floorId));

// Só o estoque físico impede a seleção: o disponível pode estar zerado/negativo (vira aviso).
const hasStock = (floor: Floor) => parseDecimal(floor.physical_stock) > 0;

// Níveis (apenas UX; a validação real, com lock, é do backend):
//  ok      → dentro do disponível
//  warning → acima do disponível, mas dentro do físico (exige confirmação)
//  blocked → acima do físico (não pode vender)
type Level = 'ok' | 'warning' | 'blocked';

const levelOf = (row: Row): Level => {
    const floor = floorOf(row);
    const qty = parseDecimal(row.quantity);

    if (!floor || qty <= 0) return 'ok';
    if (qty > parseDecimal(floor.physical_stock)) return 'blocked';
    if (qty > parseDecimal(floor.available_stock)) return 'warning';

    return 'ok';
};

const hasBlocked = computed(() => rows.value.some((row) => levelOf(row) === 'blocked'));

const localWarnings = computed<OverAvailableItem[]>(() =>
    rows.value.flatMap((row) => {
        const floor = floorOf(row);
        if (!floor || levelOf(row) !== 'warning') return [];

        return [
            {
                floor_id: floor.id,
                code: floor.code,
                description: floor.description,
                requested: String(parseDecimal(row.quantity)),
                available: floor.available_stock,
                physical: floor.physical_stock,
            },
        ];
    }),
);

const addRow = () => rows.value.push(newRow());
const removeRow = (row: Row) => {
    rows.value = rows.value.filter((r) => r.key !== row.key);
};

// Calculadora auxiliar: caixas × m² por caixa → m².
const onBoxesInput = (row: Row) => {
    const perBox = parseDecimal(floorOf(row)?.m2_per_box);
    row.quantity = row.boxes === '' ? '' : toDecimalInput(parseDecimal(row.boxes) * perBox);
};

// Trata tanto a troca de piso quanto o clique no botão limpar (X) do FloorSearchInput.
const onFloorSelect = (row: Row, floor: Floor | null) => {
    row.floor = floor;

    if (!floor) {
        row.boxes = '';
        row.quantity = '';
        return;
    }

    if (!floor.m2_per_box) {
        row.boxes = '';
        return;
    }

    if (row.boxes !== '') {
        onBoxesInput(row);
    }
};

const onQuantityInput = (row: Row) => {
    row.boxes = '';
};

const total = computed(() => rows.value.reduce((sum, row) => sum + parseDecimal(row.quantity), 0));

// Erros do Laravel chegam como "items.0.floor_id".
const error = (key: string): string | undefined => (form.errors as Record<string, string | undefined>)[key];

// ---- Confirmação de venda acima do disponível ----
const confirmOpen = ref(false);
const serverItems = ref<OverAvailableItem[] | null>(null);

// Se o backend recusou por aviso (saldo mudou desde que o piso foi buscado), reabre o diálogo.
watch(
    () => props.overAvailable,
    (items) => {
        if (items?.length) {
            serverItems.value = items;
            confirmOpen.value = true;
        }
    },
);

// Prefere os dados locais; cai nos do servidor quando o aviso veio do backend.
const dialogItems = computed(() => (localWarnings.value.length ? localWarnings.value : (serverItems.value ?? [])));

const send = (confirmOverAvailable: boolean) => {
    form.transform((data) => ({
        ...data,
        seller_id: data.seller_id ? Number(data.seller_id) : null,
        confirm_over_available: confirmOverAvailable,
        items: rows.value.map((row) => ({
            floor_id: row.floor_id ? Number(row.floor_id) : null,
            quantity_m2: row.quantity,
        })),
    })).post(store.url(), { preserveScroll: true });
};

const submit = () => {
    if (hasBlocked.value) return;

    if (localWarnings.value.length > 0) {
        serverItems.value = null;
        confirmOpen.value = true;
        return;
    }

    send(false);
};

const confirmSale = () => {
    confirmOpen.value = false;
    send(true);
};
</script>

<template>
    <Head title="Nova venda" />

    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
        <Heading title="Nova venda" description="Registre a saída de pisos vinculada ao documento do sistema principal." />

        <form class="max-w-4xl space-y-8" @submit.prevent="submit">
            <div class="grid gap-6 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label for="document_number">Número do documento</Label>
                    <Input id="document_number" v-model="form.document_number" autocomplete="off" />
                    <InputError :message="form.errors.document_number" />
                </div>

                <div class="grid gap-2">
                    <Label for="customer_name">Cliente</Label>
                    <Input id="customer_name" v-model="form.customer_name" autocomplete="off" />
                    <InputError :message="form.errors.customer_name" />
                </div>

                <div class="grid gap-2">
                    <Label>Vendedor</Label>
                    <Select v-model="form.seller_id">
                        <SelectTrigger class="w-full">
                            <SelectValue placeholder="Selecione o vendedor" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="seller in sellers" :key="seller.id" :value="String(seller.id)">{{ seller.name }}</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError :message="form.errors.seller_id" />
                </div>

                <div class="grid gap-2">
                    <Label>Tipo de entrega</Label>
                    <Select v-model="form.delivery_type">
                        <SelectTrigger class="w-full">
                            <SelectValue placeholder="Selecione o tipo" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="type in deliveryTypes" :key="type.value" :value="type.value">{{ type.label }}</SelectItem>
                        </SelectContent>
                    </Select>
                    <p v-if="deliveryHint" class="text-xs text-muted-foreground">{{ deliveryHint }}</p>
                    <InputError :message="form.errors.delivery_type" />
                </div>

                <div class="grid gap-2">
                    <Label for="sold_at">Data da venda (opcional)</Label>
                    <Input id="sold_at" v-model="form.sold_at" type="datetime-local" />
                    <p class="text-xs text-muted-foreground">Em branco = data e hora do registro.</p>
                    <InputError :message="form.errors.sold_at" />
                </div>
            </div>

            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-medium">Itens</h2>
                    <Button type="button" variant="outline" size="sm" @click="addRow">
                        <Plus class="h-4 w-4" />
                        Adicionar piso
                    </Button>
                </div>

                <div class="rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Piso</TableHead>
                                <TableHead class="w-32">Caixas</TableHead>
                                <TableHead class="w-40">Quantidade (m²)</TableHead>
                                <TableHead class="w-12" />
                            </TableRow>
                        </TableHeader>

                        <TableBody>
                            <TableRow v-for="(row, i) in rows" :key="row.key" class="align-top">
                                <TableCell>
                                    <FloorSearchInput
                                        v-model="row.floor_id"
                                        :invalid="Boolean(error(`items.${i}.floor_id`))"
                                        :is-disabled="(floor) => isTaken(floor.id, row) || !hasStock(floor)"
                                        :disabled-label="(floor) => (isTaken(floor.id, row) ? 'já adicionado' : 'sem estoque físico')"
                                        @select="(floor) => onFloorSelect(row, floor)"
                                    >
                                        <template #meta="{ floor }">
                                            disp. {{ formatM2(floor.available_stock) }} · fís. {{ formatM2(floor.physical_stock) }} m²
                                        </template>
                                    </FloorSearchInput>
                                    <p v-if="floorOf(row)" class="mt-1 text-xs text-muted-foreground">
                                        Disponível: {{ formatM2(floorOf(row)?.available_stock) }} m² · Físico: {{ formatM2(floorOf(row)?.physical_stock) }} m² · Comprometido:
                                        {{ formatM2(floorOf(row)?.committed_stock) }} m²
                                    </p>
                                    <InputError :message="error(`items.${i}.floor_id`)" />
                                </TableCell>

                                <TableCell>
                                    <Input
                                        v-model="row.boxes"
                                        inputmode="decimal"
                                        placeholder="—"
                                        :disabled="!floorOf(row)?.m2_per_box"
                                        :title="floorOf(row) && !floorOf(row)?.m2_per_box ? 'Piso sem m² por caixa cadastrado' : undefined"
                                        autocomplete="off"
                                        @input="onBoxesInput(row)"
                                    />
                                </TableCell>

                                <TableCell>
                                    <Input
                                        v-model="row.quantity"
                                        inputmode="decimal"
                                        placeholder="0,00"
                                        autocomplete="off"
                                        :class="{
                                            'border-red-500': levelOf(row) === 'blocked',
                                            'border-amber-500': levelOf(row) === 'warning',
                                        }"
                                        @input="onQuantityInput(row)"
                                    />
                                    <p v-if="levelOf(row) === 'blocked'" class="mt-1 text-xs text-red-600 dark:text-red-400">
                                        Maior que o estoque físico: não é possível vender.
                                    </p>
                                    <p v-else-if="levelOf(row) === 'warning'" class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                                        Acima do disponível: exige confirmação.
                                    </p>
                                    <InputError :message="error(`items.${i}.quantity_m2`)" />
                                </TableCell>

                                <TableCell>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        :disabled="rows.length === 1"
                                        aria-label="Remover item"
                                        @click="removeRow(row)"
                                    >
                                        <Trash2 class="h-4 w-4" />
                                    </Button>
                                </TableCell>
                            </TableRow>
                        </TableBody>

                        <TableFooter>
                            <TableRow>
                                <TableCell colspan="2" class="text-right font-medium">Total</TableCell>
                                <TableCell class="font-semibold tabular-nums">{{ formatM2(total) }} m²</TableCell>
                                <TableCell />
                            </TableRow>
                        </TableFooter>
                    </Table>
                </div>

                <InputError :message="error('items')" />
                <!-- Regras de estoque (ex.: físico insuficiente) vindas do StockService -->
                <InputError :message="error('stock')" />
            </div>

            <div class="grid gap-2">
                <Label for="notes">Observações</Label>
                <textarea
                    id="notes"
                    v-model="form.notes"
                    rows="3"
                    class="flex min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
                <InputError :message="form.errors.notes" />
            </div>

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing || hasBlocked">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    Registrar venda
                </Button>

                <Button variant="secondary" as-child>
                    <Link :href="index()">Cancelar</Link>
                </Button>
            </div>
        </form>

        <!-- Confirmação: venda acima do disponível (já prometido a outros clientes) -->
        <Dialog v-model:open="confirmOpen">
            <DialogContent class="sm:max-w-xl">
                <DialogHeader class="space-y-3">
                    <DialogTitle class="flex items-center gap-2">
                        <AlertTriangle class="h-5 w-5 text-amber-500" />
                        Vender acima do disponível?
                    </DialogTitle>
                    <DialogDescription>
                        Os pisos abaixo têm estoque físico, mas parte dele já está comprometida com outras vendas. Ao confirmar, o comprometido passa do físico
                        e a confirmação é registrada no kardex.
                    </DialogDescription>
                </DialogHeader>

                <ul class="space-y-3">
                    <li v-for="item in dialogItems" :key="item.floor_id" class="rounded-lg border p-3 text-sm">
                        <p class="font-medium">{{ item.code }} — {{ item.description }}</p>
                        <p class="mt-1 text-muted-foreground tabular-nums">
                            Vendendo {{ formatM2(item.requested) }} m² · Disponível {{ formatM2(item.available) }} m² · Físico {{ formatM2(item.physical) }} m²
                        </p>
                    </li>
                </ul>

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary">Voltar</Button>
                    </DialogClose>

                    <Button type="button" :disabled="form.processing" @click="confirmSale">
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                        Confirmar venda
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>