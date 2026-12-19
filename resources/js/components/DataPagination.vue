<script setup lang="ts">
import { Button } from '@/components/ui/button';
import {
    Pagination,
    PaginationContent,
    PaginationEllipsis,
    PaginationItem,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import type { Paginated } from '@/types/stock';
import { ChevronLeft, ChevronRight } from '@lucide/vue';

defineProps<{
    meta: Paginated<unknown>['meta'];
    showSummary?: boolean;
}>();

const emit = defineEmits<{
    (e: 'changePage', page: number): void;
}>();
</script>

<template>
    <div v-if="meta.total > 0" class="flex flex-wrap items-center justify-between gap-4 text-sm text-muted-foreground">
        <span v-if="showSummary !== false">
            Mostrando {{ meta.from }}–{{ meta.to }} de {{ meta.total }}
        </span>

        <Pagination
            :page="meta.current_page"
            :total="meta.total"
            :items-per-page="meta.per_page"
            :sibling-count="1"
            show-edges
            @update:page="(page) => emit('changePage', page)"
        >
            <PaginationContent v-slot="{ items }">
                <PaginationPrevious as-child>
                    <Button
                        variant="outline"
                        size="sm"
                        :disabled="meta.current_page <= 1"
                        class="cursor-pointer"
                        @click="emit('changePage', meta.current_page - 1)"
                    >
                        <ChevronLeft class="h-4 w-4" />
                        Anterior
                    </Button>
                </PaginationPrevious>

                <template v-for="(item, idx) in items" :key="idx">
                    <PaginationItem v-if="item.type === 'page'" :value="item.value" as-child>
                        <Button
                            :variant="item.value === meta.current_page ? 'default' : 'outline'"
                            size="icon-sm"
                            class="cursor-pointer"
                            :class="
                                item.value === meta.current_page
                                    ? 'bg-primary text-primary-foreground border-primary hover:bg-primary/90 hover:text-primary-foreground dark:bg-white dark:text-black dark:border-white dark:hover:bg-white/90 dark:hover:text-black'
                                    : ''
                            "
                            @click="emit('changePage', item.value)"
                        >
                            {{ item.value }}
                        </Button>
                    </PaginationItem>

                    <PaginationEllipsis v-else :index="idx" />
                </template>

                <PaginationNext as-child>
                    <Button
                        variant="outline"
                        size="sm"
                        class="cursor-pointer"
                        :disabled="meta.current_page >= meta.last_page"
                        @click="emit('changePage', meta.current_page + 1)"
                    >
                        Próxima
                        <ChevronRight class="h-4 w-4" />
                    </Button>
                </PaginationNext>
            </PaginationContent>
        </Pagination>
    </div>
</template>