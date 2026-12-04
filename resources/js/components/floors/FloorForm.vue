<script setup lang="ts">
import FloorController from '@/actions/App/Http/Controllers/FloorController';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Floor } from '@/types/stock';
import { Form } from '@inertiajs/vue3';
import { LoaderCircle } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import type { Page } from '@inertiajs/core';

const props = withDefaults(
    defineProps<{
        /** Informado na edição; omitido ou null na criação. */
        floor?: Floor | null;
        /** Quando true, "Cancelar" emite o evento `cancel` em vez de renderizar um <Link> de navegação. */
        inModal?: boolean;
        /** Texto opcional do botão de envio. */
        submitLabel?: string;
    }>(),
    {
        floor: null,
        inModal: false,
        submitLabel: 'Salvar',
    },
);

const emit = defineEmits<{
    saved: [page: Page];
    cancel: [];
}>();

const isEdit = computed(() => Boolean(props.floor));

const formAction = computed(() =>
    props.floor
        ? FloorController.update.form.patch(props.floor.id)
        : FloorController.store.form(),
);

// Checkbox desmarcado não vai no POST/PATCH padrão, então espelhamos em um input hidden (1/0).
const active = ref(props.floor?.is_active ?? true);

watch(
    () => props.floor,
    (nextFloor) => {
        active.value = nextFloor?.is_active ?? true;
    },
);
</script>

<template>
    <Form
        :key="floor?.id ?? 'create'"
        v-bind="formAction"
        class="space-y-6"
        @success="(page) => emit('saved', page)"
        v-slot="{ errors, processing }"
    >
        <input v-if="inModal" type="hidden" name="from_modal" value="1" />
        <div class="grid gap-6 sm:grid-cols-2">
            <div class="grid gap-2">
                <Label for="code">Código</Label>
                <Input
                    id="code"
                    name="code"
                    :default-value="floor?.code ?? ''"
                    placeholder="Código interno"
                    autocomplete="off"
                />
                <InputError :message="errors.code" />
            </div>

            <div class="grid gap-2">
                <Label for="reference">Referência de fábrica</Label>
                <Input
                    id="reference"
                    name="reference"
                    :default-value="floor?.reference ?? ''"
                    autocomplete="off"
                />
                <InputError :message="errors.reference" />
            </div>
        </div>

        <div class="grid gap-2">
            <Label for="description">Descrição</Label>
            <Input
                id="description"
                name="description"
                :default-value="floor?.description ?? ''"
                placeholder="Nome / descrição completa do piso"
                autocomplete="off"
            />
            <InputError :message="errors.description" />
        </div>

        <div class="grid gap-6 sm:grid-cols-3">
            <div class="grid gap-2">
                <Label for="brand">Marca / fabricante</Label>
                <Input
                    id="brand"
                    name="brand"
                    :default-value="floor?.brand ?? ''"
                    autocomplete="off"
                />
                <InputError :message="errors.brand" />
            </div>

            <div class="grid gap-2">
                <Label for="m2_per_box">m² por caixa</Label>
                <Input
                    id="m2_per_box"
                    name="m2_per_box"
                    inputmode="decimal"
                    :default-value="floor?.m2_per_box ?? ''"
                    placeholder="Opcional"
                    autocomplete="off"
                />
                <InputError :message="errors.m2_per_box" />
            </div>

            <div class="grid gap-2">
                <Label for="min_stock_alert">Estoque mínimo (m²)</Label>
                <Input
                    id="min_stock_alert"
                    name="min_stock_alert"
                    inputmode="decimal"
                    :default-value="floor?.min_stock_alert ?? ''"
                    placeholder="Opcional"
                    autocomplete="off"
                />
                <InputError :message="errors.min_stock_alert" />
            </div>
        </div>

        <div class="flex items-center space-x-3">
            <input type="hidden" name="is_active" :value="active ? 1 : 0" />
            <Checkbox
                id="is_active"
                :model-value="active"
                @update:model-value="active = $event === true"
            />
            <Label for="is_active">Piso ativo</Label>
        </div>
        <InputError :message="errors.is_active" />

        <div class="flex items-center gap-3">
            <Button type="submit" :disabled="processing">
                <LoaderCircle v-if="processing" class="h-4 w-4 animate-spin" />
                {{ submitLabel }}
            </Button>

            <Button
                v-if="inModal"
                type="button"
                variant="secondary"
                :disabled="processing"
                @click="emit('cancel')"
            >
                Cancelar
            </Button>

            <slot v-else name="cancel" />
        </div>
    </Form>
</template>