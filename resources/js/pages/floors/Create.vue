<script setup lang="ts">
import FloorForm from '@/components/floors/FloorForm.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/floors';
import { Head, Link } from '@inertiajs/vue3';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Pisos', href: index().url },
            { title: 'Novo piso', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Novo piso" />

    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
        <Heading title="Novo piso" description="Cadastre um novo piso. O estoque inicial entra por uma compra ou ajuste manual." />

        <div class="max-w-2xl">
            <FloorForm>
                <template #cancel>
                    <Button variant="secondary" as-child>
                        <Link :href="index()">Cancelar</Link>
                    </Button>
                </template>
            </FloorForm>
        </div>
    </div>
</template>