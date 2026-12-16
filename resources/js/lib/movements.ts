import { formatM2 } from '@/lib/format';
import type { StockMovement } from '@/types/stock';

type Effect = 'in' | 'out' | 'commit' | 'release' | 'adjust';

const effectOf = (m: StockMovement): Effect => {
    switch (m.type.value) {
        case 'purchase_in':
        case 'customer_return_in':
            return 'in';
        case 'sale_delivery_out':
        case 'breakage_out':
            return 'out';
        case 'sale_reservation':
        case 'sale_update_reservation':
            return 'commit';
        case 'sale_cancel_release':
        case 'sale_update_release':
            return 'release';
        default:
            return 'adjust';
    }
};

const isPositive = (m: StockMovement) => {
    const effect = effectOf(m);
    if (effect === 'adjust') return Number(m.quantity_m2) > 0;
    return effect === 'in';
};

export const qtyLabel = (m: StockMovement) => {
    const abs = formatM2(String(m.quantity_m2).replace('-', ''));
    const effect = effectOf(m);

    if (effect === 'commit' || effect === 'release') return abs;
    if (effect === 'out') return `−${abs}`;

    return `${isPositive(m) ? '+' : '−'}${abs}`;
};

export const qtyClass = (m: StockMovement) => {
    switch (effectOf(m)) {
        case 'in':
        case 'release':
            return 'text-emerald-600 dark:text-emerald-400';
        case 'out':
            return 'text-red-600 dark:text-red-400';
        case 'commit':
            return 'text-amber-600 dark:text-amber-400';
        default:
            return isPositive(m) ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-600 dark:text-red-400';
    }
};