<script setup lang="ts">
import FloorSearchInput from '@/components/floors/FloorSearchInput.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatM2, parseDecimal, toDecimalInput } from '@/lib/format';
import { store } from '@/routes/adjustments';
import { index } from '@/routes/movements';
import type { Floor } from '@/types/stock';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle, Minus, Plus } from '@lucide/vue';
import { computed } from 'vue';

const props = defineProps<{
    floors: Floor[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Kardex', href: index().url },
            { title: 'Ajuste manual', href: '#' },
        ],
    },
});

// Direção e quantidade ficam separadas; o sinal é montado no envio (delta_m2).
const form = useForm({
    floor_id: '',
    direction: 'in' as 'in' | 'out',
    quantity: '',
    reason: '',
});

const floor = computed(() => props.floors.find((f) => String(f.id) === form.floor_id));

const quantity = computed(() => parseDecimal(form.quantity));
const delta = computed(() => (form.direction === 'out' ? -quantity.value : quantity.value));

// Prévia de UX apenas: a validação real (com lock) é do StockService.
const physicalAfter = computed(() => (floor.value ? parseDecimal(floor.value.physical_stock) + delta.value : null));

// Bloqueia: o físico nunca pode ficar negativo (o StockService também recusa).
const blocked = computed(() => {
    if (!floor.value || physicalAfter.value === null || quantity.value === 0) return null;

    return physicalAfter.value < 0 ? 'O ajuste deixaria o estoque físico negativo.' : null;
});

// Apenas informa: físico abaixo do comprometido é permitido.
const warning = computed(() => {
    if (!floor.value || physicalAfter.value === null || quantity.value === 0) return null;
    if (physicalAfter.value < 0) return null; // já coberto pelo bloqueio

    if (physicalAfter.value < parseDecimal(floor.value.committed_stock)) {
        return 'O ajuste deixará o físico menor que o comprometido. As entregas pendentes só serão liberadas até o físico acabar.';
    }

    return null;
});

// Erros do Laravel chegam por campo (delta_m2 não existe no useForm).
const error = (key: string): string | undefined => (form.errors as Record<string, string | undefined>)[key];

const submit = () => {
    form.transform((data) => ({
        floor_id: data.floor_id ? Number(data.floor_id) : null,
        delta_m2: data.quantity === '' ? '' : `${data.direction === 'out' ? '-' : ''}${toDecimalInput(parseDecimal(data.quantity))}`,
        reason: data.reason,
    })).post(store.url(), { preserveScroll: true });
};
</script>

<template>
    <Head title="Ajuste manual" />

    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
        <Heading
            title="Ajuste manual de inventário"
            description="Corrige o estoque físico de um piso (contagem, divergência). Fica registrado no Kardex com o motivo."
        />

        <form class="max-w-2xl space-y-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label>Piso</Label>
                <FloorSearchInput v-model="form.floor_id" :floors="floors" :invalid="Boolean(form.errors.floor_id)">
                    <template #meta="{ floor: f }">físico {{ formatM2(f.physical_stock) }} m²</template>
                </FloorSearchInput>
                <InputError :message="form.errors.floor_id" />
            </div>

            <div v-if="floor" class="grid gap-4 sm:grid-cols-3">
                <div class="rounded-xl border p-4">
                    <p class="text-sm text-muted-foreground">Físico atual (m²)</p>
                    <p class="text-xl font-semibold tabular-nums">{{ formatM2(floor.physical_stock) }}</p>
                </div>
                <div class="rounded-xl border p-4">
                    <p class="text-sm text-muted-foreground">Comprometido (m²)</p>
                    <p class="text-xl font-semibold tabular-nums">{{ formatM2(floor.committed_stock) }}</p>
                </div>
                <div class="rounded-xl border p-4">
                    <p class="text-sm text-muted-foreground">Físico após o ajuste (m²)</p>
                    <p
                        class="text-xl font-semibold tabular-nums"
                        :class="{
                            'text-red-600 dark:text-red-400': blocked,
                            'text-amber-600 dark:text-amber-400': !blocked && warning,
                            'text-muted-foreground': quantity === 0,
                        }"
                    >
                        {{ quantity === 0 ? '—' : formatM2(physicalAfter) }}
                    </p>
                </div>
            </div>

            <div class="grid gap-6 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label>Tipo de ajuste</Label>
                    <div class="flex gap-2">
                        <Button
                            type="button"
                            class="flex-1"
                            :variant="form.direction === 'in' ? 'default' : 'outline'"
                            @click="form.direction = 'in'"
                        >
                            <Plus class="h-4 w-4" />
                            Entrada (+)
                        </Button>
                        <Button
                            type="button"
                            class="flex-1"
                            :variant="form.direction === 'out' ? 'destructive' : 'outline'"
                            @click="form.direction = 'out'"
                        >
                            <Minus class="h-4 w-4" />
                            Saída (−)
                        </Button>
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="quantity">Quantidade (m²)</Label>
                    <Input id="quantity" v-model="form.quantity" inputmode="decimal" placeholder="0,00" autocomplete="off" />
                    <InputError :message="error('delta_m2')" />
                </div>
            </div>

            <p v-if="blocked" class="text-sm text-red-600 dark:text-red-400">{{ blocked }}</p>
            <p v-else-if="warning" class="text-sm text-amber-600 dark:text-amber-400">{{ warning }}</p>

            <div class="grid gap-2">
                <Label for="reason">Motivo do ajuste</Label>
                <textarea
                    id="reason"
                    v-model="form.reason"
                    rows="3"
                    placeholder="Ex.: contagem de inventário de 29/11 — diferença de 2 caixas"
                    class="flex min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
                <InputError :message="form.errors.reason" />
            </div>

            <!-- Regras de estoque vindas do StockService -->
            <InputError :message="error('stock')" />

            <div class="flex items-center gap-3">
                <Button type="submit" :disabled="form.processing || !!blocked">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    Registrar ajuste
                </Button>

                <Button variant="secondary" as-child>
                    <Link :href="index()">Cancelar</Link>
                </Button>
            </div>
        </form>
    </div>
</template>