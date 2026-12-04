<script setup lang="ts">
import FloorForm from '@/components/floors/FloorForm.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { Page } from '@inertiajs/core';

const open = defineModel<boolean>('open', { required: true });

const emit = defineEmits<{
    created: [page: Page];
}>();

const onSaved = (page: Page) => {
    open.value = false;
    emit('created', page);
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>Novo piso</DialogTitle>
                <DialogDescription>
                    Cadastre o piso para já adicioná-lo à entrada de compra.
                </DialogDescription>
            </DialogHeader>

            <FloorForm
                in-modal
                submit-label="Cadastrar piso"
                @saved="onSaved"
                @cancel="open = false"
            />
        </DialogContent>
    </Dialog>
</template>