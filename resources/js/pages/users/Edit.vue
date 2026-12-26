<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import UserForm from '@/components/users/UserForm.vue';
import { Button } from '@/components/ui/button';
import { index } from '@/routes/users';
import type { EnumOption, ManagedUser } from '@/types/stock';
import { Head, Link } from '@inertiajs/vue3';

defineProps<{
    user: ManagedUser;
    roles: EnumOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Usuários', href: index().url },
            { title: 'Editar usuário', href: '#' },
        ],
    },
});
</script>

<template>
    <Head :title="`Editar ${user.name}`" />

    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
        <Heading
            :title="`Editar ${user.name}`"
            description="Atualize os dados, o perfil e o status da conta"
        />

        <UserForm :user="user" :roles="roles">
            <template #cancel>
                <Button variant="secondary" as-child>
                    <Link :href="index()">Cancelar</Link>
                </Button>
            </template>
        </UserForm>
    </div>
</template>
