<script setup lang="ts">
import Heading from '@/components/Heading.vue';
import DataPagination from '@/components/DataPagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { create, edit, index } from '@/routes/users';
import type { ManagedUser, Paginated } from '@/types/stock';
import { Head, Link } from '@inertiajs/vue3';
import { Pencil, Plus } from '@lucide/vue';

const props = defineProps<{
    users: Paginated<ManagedUser>;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Usuários',
                href: index().url,
            },
        ],
    },
});

function goToPage(page: number) {
    if (page < 1 || page > props.users.meta.last_page || page === props.users.meta.current_page) {
        return;
    }

    const params = new URLSearchParams(window.location.search);
    params.set('page', String(page));

    const url = `${index().url}?${params.toString()}`;
    window.location.href = url;
}
</script>

<template>
    <Head title="Usuários" />

    <div class="flex h-full flex-1 flex-col gap-6 rounded-xl p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading title="Usuários" description="Gerencie quem acessa o sistema, o perfil de cada um e o status da conta" />

            <Button as-child>
                <Link :href="create()">
                    <Plus class="h-4 w-4" />
                    Novo usuário
                </Link>
            </Button>
        </div>

        <div class="rounded-xl border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Nome</TableHead>
                        <TableHead>E-mail</TableHead>
                        <TableHead class="w-40">Perfil</TableHead>
                        <TableHead class="w-28">Status</TableHead>
                        <TableHead class="w-20 text-right">Ações</TableHead>
                    </TableRow>
                </TableHeader>

                <TableBody>
                    <TableRow v-if="users.data.length === 0">
                        <TableCell colspan="5" class="h-24 text-center text-muted-foreground">Nenhum usuário encontrado.</TableCell>
                    </TableRow>

                    <TableRow v-for="user in users.data" :key="user.id" :class="{ 'text-muted-foreground': !user.is_active }">
                        <TableCell class="font-medium">
                            {{ user.name }}
                            <Badge v-if="user.is_self" variant="outline" class="ml-2">Você</Badge>
                        </TableCell>
                        <TableCell>{{ user.email }}</TableCell>
                        <TableCell>
                            <Badge :variant="user.role.value === 'admin' ? 'default' : 'secondary'">
                                {{ user.role.label }}
                            </Badge>
                        </TableCell>
                        <TableCell>
                            <Badge :variant="user.is_active ? 'default' : 'secondary'">
                                {{ user.is_active ? 'Ativo' : 'Inativo' }}
                            </Badge>
                        </TableCell>
                        <TableCell class="text-right">
                            <Button variant="ghost" size="icon" as-child :aria-label="`Editar ${user.name}`">
                                <Link :href="edit(user.id)">
                                    <Pencil class="h-4 w-4" />
                                </Link>
                            </Button>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <DataPagination
            :meta="users.meta"
            @change-page="goToPage"
        />
    </div>
</template>