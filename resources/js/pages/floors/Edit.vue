<script setup lang="ts">
import FloorForm from '@/components/floors/FloorForm.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { formatM2 } from '@/lib/format';
import { index } from '@/routes/floors';
import type { Floor } from '@/types/stock';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{ floor: Floor }>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Pisos', href: index().url },
            { title: 'Editar', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Editar piso" />

    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
        <Heading :title="`Editar piso ${floor.code}`" description="Atualize os dados cadastrais do piso" />

        <div class="grid max-w-2xl gap-4 sm:grid-cols-3">
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Físico (m²)</p>
                <p class="text-xl font-semibold tabular-nums">{{ formatM2(floor.physical_stock) }}</p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Comprometido (m²)</p>
                <p class="text-xl font-semibold tabular-nums">{{ formatM2(floor.committed_stock) }}</p>
            </div>
            <div class="rounded-xl border p-4">
                <p class="text-sm text-muted-foreground">Disponível (m²)</p>
                <p class="text-xl font-semibold tabular-nums" :class="{ 'text-red-600 dark:text-red-400': floor.below_minimum }">
                    {{ formatM2(floor.available_stock) }}
                </p>
            </div>
        </div>

        <div class="max-w-2xl">
            <FloorForm :floor="floor">
                <template #cancel>
                    <Button variant="secondary" as-child>
                        <Link :href="index()">Cancelar</Link>
                    </Button>
                </template>
            </FloorForm>
        </div>
    </div>
</template>