<script setup lang="ts">
import { Input } from '@/components/ui/input';
import { search as searchFloors } from '@/routes/floors';
import type { Floor } from '@/types/stock';
import { Loader2, Search, X } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

/**
 * Busca dinâmica de piso (combobox) via fetch no backend (/floors/search).
 * - v-model = id do piso como string ('' = nenhum).
 * - A lista é renderizada via Teleport (position: fixed) para não ser cortada
 *   pelo overflow da <Table>.
 */
const props = withDefaults(
    defineProps<{
        /** Opcional: ajuda a hidratar o piso selecionado na abertura da tela ou edição. */
        initialFloors?: Floor[];
        modelValue: string;
        placeholder?: string;
        invalid?: boolean;
        maxResults?: number;
        /** Piso não selecionável (ex.: já usado em outra linha ou sem estoque). */
        isDisabled?: (floor: Floor) => boolean;
        /** Texto exibido à direita de um piso desabilitado (ex.: "sem estoque"). */
        disabledLabel?: (floor: Floor) => string | undefined;
    }>(),
    {
        initialFloors: () => [],
        placeholder: 'Buscar por código, referência, descrição ou marca',
        invalid: false,
        maxResults: 30,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
    select: [floor: Floor | null];
}>();

defineSlots<{
    /** Informação extra à direita de cada opção habilitada (ex.: disponível em m²). */
    meta?(props: { floor: Floor }): unknown;
}>();

const root = ref<HTMLElement | null>(null);
const open = ref(false);
const query = ref('');
const activeIndex = ref(0);
const loading = ref(false);
const results = ref<Floor[]>([]);
const selectedFloor = ref<Floor | null>(null);
const listStyle = ref<Record<string, string>>({});

let debounceTimer: ReturnType<typeof setTimeout> | undefined;
let abortController: AbortController | null = null;

const label = (floor: Floor) => `${floor.code} — ${floor.description} - ${floor.reference || ''}`;

// Hidrata o piso selecionado caso já exista modelValue e ele esteja em initialFloors.
watch(
    [() => props.modelValue, () => props.initialFloors],
    ([id, initial]) => {
        if (!id) {
            selectedFloor.value = null;
            return;
        }
        if (selectedFloor.value && String(selectedFloor.value.id) === id) {
            return;
        }
        const found = initial.find((f) => String(f.id) === id) ?? results.value.find((f) => String(f.id) === id);
        if (found) {
            selectedFloor.value = found;
        }
    },
    { immediate: true },
);

// Fechado: mostra o piso escolhido. Aberto: mostra o que o operador está digitando.
const inputValue = computed(() => (open.value ? query.value : selectedFloor.value ? label(selectedFloor.value) : ''));

const disabled = (floor: Floor) => props.isDisabled?.(floor) ?? false;

const inputEl = () => root.value?.querySelector('input') ?? null;

async function fetchFloors(term: string) {
    abortController?.abort();
    const controller = new AbortController();
    abortController = controller;

    loading.value = true;

    try {
        const url = new URL(searchFloors().url, window.location.origin);
        if (term.trim()) {
            url.searchParams.set('search', term.trim());
        }
        url.searchParams.set('limit', String(props.maxResults));

        const response = await fetch(url.toString(), {
            signal: controller.signal,
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const data: Floor[] = await response.json();
        results.value = data.slice(0, props.maxResults);
        activeIndex.value = 0;
    } catch (error) {
        if ((error as Error).name !== 'AbortError') {
            results.value = [];
        }
    } finally {
        if (abortController === controller) {
            loading.value = false;
        }
    }
}

function scheduleFetch(term: string, immediate = false) {
    clearTimeout(debounceTimer);

    if (immediate) {
        void fetchFloors(term);
        return;
    }

    debounceTimer = setTimeout(() => {
        void fetchFloors(term);
    }, 250);
}

function reposition() {
    const rect = root.value?.getBoundingClientRect();
    if (!rect) return;

    const spaceBelow = window.innerHeight - rect.bottom;
    const placeAbove = spaceBelow < 280 && rect.top > spaceBelow;

    listStyle.value = {
        left: `${rect.left}px`,
        width: `${rect.width}px`,
        ...(placeAbove ? { bottom: `${window.innerHeight - rect.top + 4}px` } : { top: `${rect.bottom + 4}px` }),
    };
}

function openList() {
    query.value = '';
    activeIndex.value = 0;
    open.value = true;
    reposition();
    scheduleFetch('', true);
}

function close() {
    clearTimeout(debounceTimer);
    abortController?.abort();
    loading.value = false;
    open.value = false;
}

function onType(value: string | number) {
    query.value = String(value);
    activeIndex.value = 0;

    if (!open.value) {
        open.value = true;
        reposition();
    }

    scheduleFetch(query.value);
}

function choose(floor: Floor) {
    if (disabled(floor)) return;

    selectedFloor.value = floor;
    emit('update:modelValue', String(floor.id));
    emit('select', floor);
    close();
    inputEl()?.blur();
}

function clear() {
    selectedFloor.value = null;
    emit('update:modelValue', '');
    emit('select', null);
    inputEl()?.focus();
}

function move(delta: number) {
    const total = results.value.length;
    if (total === 0) return;

    activeIndex.value = (activeIndex.value + delta + total) % total;

    nextTick(() => document.querySelector('[data-floor-option][data-active="true"]')?.scrollIntoView({ block: 'nearest' }));
}

function onKeydown(event: KeyboardEvent) {
    switch (event.key) {
        case 'ArrowDown':
            event.preventDefault();
            open.value ? move(1) : openList();
            break;
        case 'ArrowUp':
            event.preventDefault();
            open.value ? move(-1) : openList();
            break;
        case 'Enter':
            // Nunca deixa o Enter enviar o formulário de dentro da busca.
            event.preventDefault();
            if (open.value && results.value[activeIndex.value]) {
                choose(results.value[activeIndex.value]);
            }
            break;
        case 'Escape':
            if (open.value) {
                event.preventDefault();
                event.stopPropagation();
                close();
                inputEl()?.blur();
            }
            break;
    }
}

// A lista é fixed: acompanha scroll e resize enquanto estiver aberta.
watch(open, (isOpen) => {
    if (isOpen) {
        window.addEventListener('scroll', reposition, true);
        window.addEventListener('resize', reposition);
    } else {
        window.removeEventListener('scroll', reposition, true);
        window.removeEventListener('resize', reposition);
    }
});

onBeforeUnmount(() => {
    clearTimeout(debounceTimer);
    abortController?.abort();
    window.removeEventListener('scroll', reposition, true);
    window.removeEventListener('resize', reposition);
});
</script>

<template>
    <div ref="root" class="relative">
        <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />

        <Input
            :model-value="inputValue"
            :placeholder="open && selectedFloor ? label(selectedFloor) : placeholder"
            :aria-invalid="invalid || undefined"
            :aria-expanded="open"
            role="combobox"
            aria-autocomplete="list"
            autocomplete="off"
            class="pr-9 pl-9"
            @update:model-value="onType"
            @focus="openList"
            @blur="close"
            @keydown="onKeydown"
        />

        <Loader2
            v-if="open && loading"
            class="pointer-events-none absolute top-1/2 right-2.5 h-4 w-4 -translate-y-1/2 animate-spin text-muted-foreground"
        />

        <button
            v-else-if="selectedFloor"
            type="button"
            tabindex="-1"
            aria-label="Limpar piso"
            class="absolute top-1/2 right-2 flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded-sm text-muted-foreground hover:text-foreground"
            @mousedown.prevent
            @click="clear"
        >
            <X class="h-4 w-4" />
        </button>

        <Teleport to="body">
            <!-- mousedown.prevent: clicar na lista (ou arrastar a barra de rolagem) não tira o foco do input -->
            <ul
                v-if="open"
                role="listbox"
                :style="listStyle"
                class="fixed z-50 max-h-64 overflow-auto rounded-md border bg-popover p-1 text-popover-foreground shadow-md"
                @mousedown.prevent
            >
                <li v-if="loading && results.length === 0" class="px-3 py-6 text-center text-sm text-muted-foreground">
                    Buscando pisos...
                </li>

                <li v-else-if="results.length === 0" class="px-3 py-6 text-center text-sm text-muted-foreground">
                    Nenhum piso encontrado.
                </li>

                <li
                    v-for="(item, i) in results"
                    :key="item.id"
                    data-floor-option
                    role="option"
                    :data-active="i === activeIndex"
                    :aria-selected="String(item.id) === modelValue"
                    :aria-disabled="disabled(item)"
                    class="flex items-center justify-between gap-3 rounded-sm px-2 py-1.5 text-sm"
                    :class="[
                        disabled(item) ? 'cursor-not-allowed opacity-50' : 'cursor-pointer',
                        i === activeIndex && !disabled(item) ? 'bg-accent text-accent-foreground' : '',
                    ]"
                    @mousemove="activeIndex = i"
                    @click="choose(item)"
                >
                    <div class="min-w-0">
                        <p class="truncate">
                            <span class="font-medium">{{ item.code }}</span> — {{ item.description }}
                        </p>
                        <p v-if="item.reference || item.brand" class="truncate text-xs text-muted-foreground">
                            <template v-if="item.reference">Ref.: {{ item.reference }}</template>
                            <template v-if="item.reference && item.brand"> · </template>
                            <template v-if="item.brand">{{ item.brand }}</template>
                        </p>
                    </div>

                    <span v-if="disabled(item)" class="shrink-0 text-xs text-muted-foreground">
                        {{ disabledLabel?.(item) }}
                    </span>
                    <span v-else class="shrink-0 text-xs text-muted-foreground">
                        <slot name="meta" :floor="item" />
                    </span>
                </li>
            </ul>
        </Teleport>
    </div>
</template>