<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import UserForm from '@/components/users/UserForm.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/users';
import type { EnumOption } from '@/types/stock';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    roles: EnumOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Usuários', href: index().url },
            { title: 'Novo usuário', href: '#' },
        ],
    },
});
</script>

<template>
    <Head title="Novo usuário" />

    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
        <Heading title="Novo usuário" description="Crie uma conta de acesso ao sistema" />

        <UserForm :roles="roles">
            <template #cancel>
                <Button variant="secondary" as-child>
                    <Link :href="index()">Cancelar</Link>
                </Button>
            </template>
        </UserForm>
    </div>
</template>
