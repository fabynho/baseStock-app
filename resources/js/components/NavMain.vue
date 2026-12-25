<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuBadge,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import type { NavItem } from '@/types';

defineProps<{
    items: NavItem[];
}>();

const { isCurrentUrl } = useCurrentUrl();
</script>

<template>
    <SidebarGroup class="px-2 py-0">
        <SidebarGroupLabel>BaseStock</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="isCurrentUrl(item.href)"
                    :tooltip="item.badge ? `${item.title} (${item.badge})` : item.title"
                >
                    <Link :href="item.href">
                        <component :is="item.icon" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
                <template v-if="item.badge">
                    <!-- menu aberto: número -->
                    <SidebarMenuBadge
                        class="bg-amber-600 text-white peer-hover/menu-button:text-white peer-data-[active=true]/menu-button:text-white"
                    >
                        {{ item.badge }}
                    </SidebarMenuBadge>

                    <!-- menu recolhido: pontinho -->
                    <span
                        class="pointer-events-none absolute top-1 right-1 hidden size-2 rounded-full bg-amber-600 group-data-[collapsible=icon]:block"
                    />
                </template>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
